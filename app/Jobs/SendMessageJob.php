<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\Messaging\Outbox;
use App\Services\WhatsApp\CloudApiClient;
use App\Services\WhatsApp\WhatsAppException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class SendMessageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $messageId) {}

    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(): void
    {
        $message = Message::with('contact.workspace')->find($this->messageId);
        if (! $message || $message->status !== 'queued') {
            return;
        }
        $contact = $message->contact;
        $workspace = $contact->workspace;

        // Re-check at send time: the contact may have replied STOP while queued.
        if ($contact->hasOptedOut()) {
            $message->update(['status' => 'failed', 'error_message' => 'Contact opted out before sending.']);

            return;
        }
        if (! $workspace->isActive()) {
            $message->update(['status' => 'failed', 'error_message' => 'Workspace suspended.']);

            return;
        }

        try {
            $client = CloudApiClient::for($workspace);
            $mediaId = $message->meta_media_id;
            if ($message->media_path && ! $mediaId) {
                $mediaId = $client->uploadMedia(
                    Storage::path($message->media_path),
                    $message->media_mime,
                    $message->media_filename ?? basename($message->media_path),
                );
                $message->update(['meta_media_id' => $mediaId]);
            }

            $metaId = match ($message->type) {
                'text' => $client->sendText($contact->phone, $message->body),
                'template' => $client->sendTemplate(
                    $contact->phone,
                    $message->template_name,
                    $message->template_language,
                    $message->template_params ?? [],
                    $mediaId ? [
                        'type' => Outbox::mediaTypeFor($message->media_mime) ?? 'document',
                        'id' => $mediaId,
                        'filename' => $message->media_filename,
                    ] : null,
                ),
                default => $client->sendMedia($contact->phone, $message->type, $mediaId, $message->body, $message->media_filename),
            };
        } catch (WhatsAppException $e) {
            if ($e->isRetryable() && $this->attempts() < $this->tries) {
                $this->release($this->backoff()[$this->attempts() - 1] ?? 900);

                return;
            }
            $message->update(['status' => 'failed', 'error_code' => $e->metaCode, 'error_message' => $e->getMessage()]);

            return;
        }

        $message->update(['status' => 'sent', 'meta_message_id' => $metaId, 'sent_at' => now()]);
        $contact->forceFill(['last_contacted_at' => now()])->save();
    }
}
