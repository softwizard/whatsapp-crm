<?php

namespace App\Services\Messaging;

use App\Jobs\SendMessageJob;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Bulk sends: one approved template to a filtered list of contacts.
 * Recipients are frozen as queued messages when the campaign starts, then
 * released in batches that respect Meta's daily limit for the number and the
 * workspace's own daily cap on contacts without opt-in.
 */
class CampaignRunner
{
    /** Business-initiated conversations a number may open per rolling 24h, by Meta tier. */
    public const TIER_LIMITS = [
        'TIER_250' => 250, 'TIER_1K' => 1000, 'TIER_2K' => 2000, 'TIER_10K' => 10000,
        'TIER_100K' => 100000, 'TIER_UNLIMITED' => PHP_INT_MAX,
    ];

    public function __construct(private readonly Outbox $outbox) {}

    /** Contacts the campaign would target, split into sendable and skipped (with reasons). */
    public function audience(Workspace $workspace, array $filters, bool $includeWithoutOptIn): array
    {
        $all = Contact::where('workspace_id', $workspace->id)->filter($filters)->get();

        $optedOut = $all->filter->hasOptedOut();
        $noOptIn = $all->reject->hasOptedOut()->reject(fn (Contact $c) => $c->hasOptedIn() || $c->serviceWindowOpen());
        $sendable = $all->reject->hasOptedOut();
        if (! $includeWithoutOptIn) {
            $sendable = $sendable->diff($noOptIn);
        }

        return [
            'sendable' => $sendable->values(),
            'opted_out' => $optedOut->count(),
            'without_opt_in' => $noOptIn->count(),
        ];
    }

    public function start(Campaign $campaign): void
    {
        $campaign->loadMissing('template', 'workspace');
        $audience = $this->audience($campaign->workspace, $campaign->filters ?? [], (bool) $campaign->include_without_opt_in);

        DB::transaction(function () use ($campaign, $audience) {
            $created = 0;
            foreach ($audience['sendable'] as $contact) {
                try {
                    $this->outbox->template(
                        $contact,
                        null,
                        $campaign->template,
                        $this->resolveParams($campaign, $contact),
                        $campaign->media_path ? [
                            'path' => $campaign->media_path,
                            'filename' => $campaign->media_filename,
                            'mime' => Storage::mimeType($campaign->media_path),
                        ] : null,
                        $campaign,
                        (bool) $campaign->include_without_opt_in,
                        dispatch: false,
                    )->update(['user_id' => $campaign->created_by]);
                    $created++;
                } catch (SendNotAllowed) {
                    // skipped
                }
            }

            $campaign->update([
                'status' => 'running',
                'started_at' => now(),
                'recipients_count' => $created,
                'skipped_count' => $audience['opted_out'] + ($campaign->include_without_opt_in ? 0 : $audience['without_opt_in']),
            ]);
        });

        $this->dispatchBatch($campaign->fresh());
    }

    /** Releases as many queued recipients as today's limits allow. Called on start and by the scheduler. */
    public function dispatchBatch(Campaign $campaign): int
    {
        if ($campaign->status !== 'running') {
            return 0;
        }
        $workspace = $campaign->workspace;
        if ($workspace->quality_rating === 'RED') {
            $campaign->update(['status' => 'paused', 'pause_reason' => 'The number\'s quality rating is low.']);

            return 0;
        }

        $capacity = $this->remainingDailyCapacity($workspace);
        $coldCapacity = max(0, $workspace->daily_cold_send_cap - $this->coldSentToday($workspace));

        $pending = Message::with('contact')->where('campaign_id', $campaign->id)
            ->where('status', 'queued')->whereNull('dispatched_at')->orderBy('id')->get();

        if ($pending->isEmpty()) {
            if (! Message::where('campaign_id', $campaign->id)->where('status', 'queued')->exists()) {
                $campaign->update(['status' => 'completed', 'completed_at' => now()]);
            }

            return 0;
        }

        $released = 0;
        foreach ($pending as $message) {
            if ($capacity <= 0) {
                break;
            }
            $cold = ! $message->contact->hasOptedIn() && ! $message->contact->serviceWindowOpen();
            if ($cold) {
                if ($coldCapacity <= 0) {
                    continue;
                }
                $coldCapacity--;
            }
            $message->update(['dispatched_at' => now()]);
            // Spread sends out a little rather than firing them all in the same second.
            SendMessageJob::dispatch($message->id)->delay(now()->addMilliseconds($released * 250));
            $capacity--;
            $released++;
        }

        return $released;
    }

    public function remainingDailyCapacity(Workspace $workspace): int
    {
        $limit = self::TIER_LIMITS[$workspace->messaging_limit_tier] ?? 250;
        if ($limit === PHP_INT_MAX) {
            return PHP_INT_MAX;
        }
        $used = Message::where('workspace_id', $workspace->id)->where('direction', 'out')->where('type', 'template')
            ->whereNotNull('dispatched_at')->where('dispatched_at', '>=', now()->subDay())
            ->distinct()->count('contact_id');

        return max(0, $limit - $used);
    }

    private function coldSentToday(Workspace $workspace): int
    {
        return Message::where('messages.workspace_id', $workspace->id)->whereNotNull('campaign_id')
            ->where('dispatched_at', '>=', now()->subDay())
            ->join('contacts', 'contacts.id', '=', 'messages.contact_id')
            ->whereNull('contacts.opted_in_at')->count();
    }

    /** param_mapping entries: "field:name", "field:custom:plot_no" or "text:literal". */
    public function resolveParams(Campaign $campaign, Contact $contact): array
    {
        return collect($campaign->param_mapping ?? [])->map(function (string $map) use ($contact) {
            [$kind, $value] = array_pad(explode(':', $map, 2), 2, '');

            return $kind === 'field' ? ($contact->fieldValue($value) ?: '-') : $value;
        })->all();
    }

    public function tick(): void
    {
        Campaign::where('status', 'scheduled')->where('scheduled_at', '<=', now())->get()
            ->each(fn (Campaign $c) => $this->start($c));
        Campaign::where('status', 'running')->get()->each(fn (Campaign $c) => $this->dispatchBatch($c));
    }
}
