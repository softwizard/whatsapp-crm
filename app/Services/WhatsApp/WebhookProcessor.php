<?php

namespace App\Services\WhatsApp;

use App\Jobs\DownloadInboundMediaJob;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\Workspace;
use App\Support\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * One webhook URL serves every workspace. Message events are routed by the
 * phone number id in their metadata; account events by the WABA id.
 */
class WebhookProcessor
{
    public const RESUBSCRIBE_KEYWORDS = ['START', 'SUBSCRIBE'];

    public function process(array $payload): void
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                match ($change['field'] ?? null) {
                    'messages' => $this->handleMessages($value),
                    'message_template_status_update' => $this->handleTemplateStatus((string) ($entry['id'] ?? ''), $value),
                    'phone_number_quality_update' => $this->handleQuality((string) ($entry['id'] ?? ''), $value),
                    default => null,
                };
            }
        }
    }

    private function handleMessages(array $value): void
    {
        $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;
        $workspace = $phoneNumberId ? Workspace::where('phone_number_id', $phoneNumberId)->first() : null;
        if (! $workspace) {
            Log::warning('WhatsApp webhook for unknown phone number id', ['phone_number_id' => $phoneNumberId]);

            return;
        }

        $profiles = collect($value['contacts'] ?? [])->mapWithKeys(fn ($c) => [$c['wa_id'] => $c['profile']['name'] ?? null]);

        foreach ($value['messages'] ?? [] as $incoming) {
            $this->storeInbound($workspace, $incoming, $profiles[$incoming['from']] ?? null);
        }
        foreach ($value['statuses'] ?? [] as $status) {
            $this->applyStatus($workspace, $status);
        }
    }

    private function storeInbound(Workspace $workspace, array $in, ?string $profileName): void
    {
        if (Message::where('workspace_id', $workspace->id)->where('meta_message_id', $in['id'])->exists()) {
            return; // Meta retries webhooks; ignore duplicates.
        }

        $phone = Phone::parse($in['from']);
        $e164 = $phone['e164'] ?? '+'.$in['from'];
        $at = Carbon::createFromTimestamp((int) ($in['timestamp'] ?? time()));

        $contact = Contact::firstOrCreate(
            ['workspace_id' => $workspace->id, 'phone' => $e164],
            [
                'name' => $profileName ?: $e164,
                'country_code' => $phone['region'] ?? null,
                'status' => $workspace->statuses()[0] ?? null,
                // Messaging the business first is consent to be messaged back.
                'opted_in_at' => $at,
                'opt_in_source' => 'inbound',
            ],
        );

        $type = $in['type'] ?? 'unknown';
        $media = in_array($type, ['document', 'image', 'video', 'audio', 'sticker'], true) ? ($in[$type] ?? []) : [];
        $body = match ($type) {
            'text' => $in['text']['body'] ?? '',
            'button' => $in['button']['text'] ?? '',
            'interactive' => $in['interactive']['button_reply']['title'] ?? $in['interactive']['list_reply']['title'] ?? '',
            'location' => trim(($in['location']['name'] ?? '').' '.($in['location']['latitude'] ?? '').','.($in['location']['longitude'] ?? '')),
            default => $media['caption'] ?? null,
        };

        $message = Message::create([
            'workspace_id' => $workspace->id,
            'contact_id' => $contact->id,
            'direction' => 'in',
            'type' => $media ? $type : (in_array($type, ['text', 'button', 'interactive'], true) ? 'text' : 'other'),
            'body' => $body,
            'meta_message_id' => $in['id'],
            'meta_media_id' => $media['id'] ?? null,
            'media_mime' => $media['mime_type'] ?? null,
            'media_filename' => $media['filename'] ?? null,
            'status' => 'received',
        ]);

        $updates = ['last_inbound_at' => $at, 'unread_count' => $contact->unread_count + 1];

        $keyword = strtoupper(trim((string) $body));
        if ($keyword !== '' && in_array($keyword, $workspace->optOutKeywords(), true)) {
            $updates['opted_out_at'] = $at;
        } elseif ($contact->hasOptedOut() && in_array($keyword, self::RESUBSCRIBE_KEYWORDS, true)) {
            $updates['opted_out_at'] = null;
            $updates['opted_in_at'] = $at;
            $updates['opt_in_source'] = 'inbound';
        }
        $contact->forceFill($updates)->save();

        if ($message->meta_media_id) {
            DownloadInboundMediaJob::dispatch($message->id);
        }
    }

    private function applyStatus(Workspace $workspace, array $status): void
    {
        $message = Message::where('workspace_id', $workspace->id)->where('meta_message_id', $status['id'] ?? '')->first();
        $new = $status['status'] ?? null;
        if (! $message || ! isset(Message::STATUS_RANK[$new])) {
            return;
        }
        if (Message::STATUS_RANK[$new] <= (Message::STATUS_RANK[$message->status] ?? -1)) {
            return;
        }

        $at = Carbon::createFromTimestamp((int) ($status['timestamp'] ?? time()));
        $updates = ['status' => $new];
        if ($new === 'delivered') {
            $updates['delivered_at'] = $at;
        } elseif ($new === 'read') {
            $updates['read_at'] = $at;
            $updates['delivered_at'] = $message->delivered_at ?? $at;
        } elseif ($new === 'failed') {
            $error = $status['errors'][0] ?? [];
            $updates['error_code'] = isset($error['code']) ? (string) $error['code'] : null;
            $updates['error_message'] = $error['error_data']['details'] ?? $error['message'] ?? $error['title'] ?? 'Failed';
        }
        $message->update($updates);
    }

    private function handleTemplateStatus(string $wabaId, array $value): void
    {
        $query = MessageTemplate::whereHas('workspace', fn ($q) => $q->where('waba_id', $wabaId));
        $template = (clone $query)->where('meta_template_id', (string) ($value['message_template_id'] ?? ''))->first()
            ?? $query->where('name', $value['message_template_name'] ?? '')
                ->where('language', $value['message_template_language'] ?? '')->first();
        if (! $template) {
            return;
        }

        $reason = $value['reason'] ?? null;
        $template->update([
            'status' => strtoupper((string) ($value['event'] ?? $template->status)),
            'rejection_reason' => ($reason && $reason !== 'NONE') ? $reason : null,
        ]);
    }

    private function handleQuality(string $wabaId, array $value): void
    {
        $display = preg_replace('/\D/', '', (string) ($value['display_phone_number'] ?? ''));
        $workspace = Workspace::where('waba_id', $wabaId)->get()
            ->first(fn ($w) => preg_replace('/\D/', '', (string) $w->display_phone_number) === $display)
            ?? Workspace::where('waba_id', $wabaId)->first();
        if (! $workspace) {
            return;
        }

        $event = strtoupper((string) ($value['event'] ?? ''));
        $workspace->update([
            'messaging_limit_tier' => $value['current_limit'] ?? $workspace->messaging_limit_tier,
            'quality_rating' => match ($event) {
                'FLAGGED', 'DOWNGRADE' => 'RED',
                'UNFLAGGED', 'UPGRADE' => 'GREEN',
                default => $workspace->quality_rating,
            },
        ]);

        // Protect the number: stop bulk sends while quality is low.
        if (in_array($event, ['FLAGGED', 'DOWNGRADE'], true)) {
            Campaign::where('workspace_id', $workspace->id)->whereIn('status', ['running', 'scheduled'])
                ->update(['status' => 'paused', 'pause_reason' => 'Meta flagged the number\'s quality. Review before resuming.']);
        }
    }
}
