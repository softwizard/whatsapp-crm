<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\WhatsApp\CloudApiClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\MimeTypes;

/** Incoming media ids expire, so files are copied to our own storage straight away. */
class DownloadInboundMediaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public int $messageId) {}

    public function handle(): void
    {
        $message = Message::with('workspace')->find($this->messageId);
        if (! $message || ! $message->meta_media_id || $message->media_path) {
            return;
        }

        [$binary, $mime] = CloudApiClient::for($message->workspace)->downloadMedia($message->meta_media_id);

        $ext = pathinfo((string) $message->media_filename, PATHINFO_EXTENSION)
            ?: (new MimeTypes)->getExtensions($mime)[0] ?? 'bin';
        $path = "workspaces/{$message->workspace_id}/inbound/".Str::uuid().'.'.$ext;
        Storage::put($path, $binary);

        $message->update(['media_path' => $path, 'media_mime' => $mime]);
    }
}
