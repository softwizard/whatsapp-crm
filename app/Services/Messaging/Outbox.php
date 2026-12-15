<?php

namespace App\Services\Messaging;

use App\Jobs\SendMessageJob;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/** Creates outgoing message rows after the SendGuard checks and queues them for sending. */
class Outbox
{
    public function __construct(private readonly SendGuard $guard) {}

    public function text(Contact $contact, ?User $user, string $text): Message
    {
        $this->guard->assertCanSendFreeForm($contact);

        return $this->queue($contact, $user, ['type' => 'text', 'body' => $text]);
    }

    public function file(Contact $contact, ?User $user, UploadedFile $file, ?string $caption = null): Message
    {
        $this->guard->assertCanSendFreeForm($contact);
        $type = self::mediaTypeFor($file->getMimeType());
        if (! $type) {
            throw new SendNotAllowed('WhatsApp does not accept this file type.');
        }
        $maxKb = config("whatsapp.media.{$type}.max_kb");
        if ($file->getSize() > $maxKb * 1024) {
            throw new SendNotAllowed(ucfirst($type).' files must be under '.round($maxKb / 1024).' MB.');
        }

        $path = $file->store("workspaces/{$contact->workspace_id}/outbound");

        return $this->queue($contact, $user, [
            'type' => $type,
            'body' => $caption,
            'media_path' => $path,
            'media_mime' => $file->getMimeType(),
            'media_filename' => $file->getClientOriginalName(),
        ]);
    }

    /**
     * @param  array  $params  values for {{1}}, {{2}}...
     * @param  array|null  $headerMedia  ['path' => storage path, 'filename' => ..., 'mime' => ...]
     */
    public function template(
        Contact $contact,
        ?User $user,
        MessageTemplate $template,
        array $params = [],
        ?array $headerMedia = null,
        ?Campaign $campaign = null,
        bool $allowWithoutOptIn = false,
        bool $dispatch = true,
    ): Message {
        $this->guard->assertCanSendTemplate($contact, $template, $allowWithoutOptIn);
        if ($template->hasMediaHeader() && ! $headerMedia) {
            throw new SendNotAllowed('This template needs a '.strtolower($template->header_type).' attached.');
        }

        return $this->queue($contact, $user, [
            'type' => 'template',
            'body' => $template->render($params),
            'template_name' => $template->name,
            'template_language' => $template->language,
            'template_params' => $params,
            'media_path' => $headerMedia['path'] ?? null,
            'media_filename' => $headerMedia['filename'] ?? null,
            'media_mime' => $headerMedia['mime'] ?? null,
            'campaign_id' => $campaign?->id,
        ], $dispatch);
    }

    private function queue(Contact $contact, ?User $user, array $attributes, bool $dispatch = true): Message
    {
        $message = Message::create(array_merge([
            'workspace_id' => $contact->workspace_id,
            'contact_id' => $contact->id,
            'user_id' => $user?->id,
            'direction' => 'out',
            'status' => 'queued',
        ], $attributes));

        if ($dispatch) {
            SendMessageJob::dispatch($message->id);
        }

        return $message;
    }

    public static function mediaTypeFor(?string $mime): ?string
    {
        foreach (config('whatsapp.media') as $type => $rules) {
            if (in_array($mime, $rules['mimes'], true)) {
                return $type;
            }
        }

        return null;
    }
}
