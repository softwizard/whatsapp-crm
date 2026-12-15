<?php

namespace App\Services\WhatsApp;

use App\Models\Workspace;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper over Meta's WhatsApp Cloud API for one workspace.
 * Every call uses that workspace's own phone number ID and access token.
 */
class CloudApiClient
{
    public function __construct(private readonly Workspace $workspace)
    {
        if (! $workspace->isConnected()) {
            throw new WhatsAppException('This workspace has not connected a WhatsApp number yet.');
        }
    }

    public static function for(Workspace $workspace): self
    {
        return new self($workspace);
    }

    public static function baseUrl(): string
    {
        return 'https://graph.facebook.com/'.config('whatsapp.graph_version');
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->workspace->access_token)
            ->baseUrl(self::baseUrl())
            ->acceptJson()
            ->timeout(30);
    }

    private function check(Response $response): array
    {
        if ($response->failed()) {
            $error = $response->json('error', []);
            throw new WhatsAppException(
                $error['error_data']['details'] ?? $error['message'] ?? 'WhatsApp API error (HTTP '.$response->status().')',
                isset($error['code']) ? (string) $error['code'] : null,
                $response->json() ?? [],
            );
        }

        return $response->json() ?? [];
    }

    /** Returns Meta's message id (wamid...). */
    private function send(string $to, array $payload): string
    {
        $body = array_merge([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => ltrim($to, '+'),
        ], $payload);

        $json = $this->check($this->http()->post("{$this->workspace->phone_number_id}/messages", $body));

        return $json['messages'][0]['id'] ?? throw new WhatsAppException('No message id in response.');
    }

    public function sendText(string $to, string $text): string
    {
        return $this->send($to, ['type' => 'text', 'text' => ['body' => $text, 'preview_url' => true]]);
    }

    /** $type: document | image | video | audio */
    public function sendMedia(string $to, string $type, string $mediaId, ?string $caption = null, ?string $filename = null): string
    {
        $media = ['id' => $mediaId];
        if ($caption !== null && $caption !== '' && $type !== 'audio') {
            $media['caption'] = $caption;
        }
        if ($type === 'document' && $filename) {
            $media['filename'] = $filename;
        }

        return $this->send($to, ['type' => $type, $type => $media]);
    }

    /**
     * @param  array  $bodyParams  ordered values for {{1}}, {{2}}...
     * @param  array|null  $header  ['type' => 'document', 'id' => mediaId, 'filename' => ...]
     */
    public function sendTemplate(string $to, string $name, string $language, array $bodyParams = [], ?array $header = null): string
    {
        $components = [];
        if ($header) {
            $type = strtolower($header['type']);
            $media = ['id' => $header['id']];
            if ($type === 'document' && ! empty($header['filename'])) {
                $media['filename'] = $header['filename'];
            }
            $components[] = ['type' => 'header', 'parameters' => [['type' => $type, $type => $media]]];
        }
        if ($bodyParams) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) $v], array_values($bodyParams)),
            ];
        }

        $template = ['name' => $name, 'language' => ['code' => $language]];
        if ($components) {
            $template['components'] = $components;
        }

        return $this->send($to, ['type' => 'template', 'template' => $template]);
    }

    /** Upload a local file to Meta; returns a media id usable for 30 days. */
    public function uploadMedia(string $absolutePath, string $mime, string $filename): string
    {
        $response = $this->http()
            ->attach('file', fopen($absolutePath, 'r'), $filename, ['Content-Type' => $mime])
            ->post("{$this->workspace->phone_number_id}/media", [
                'messaging_product' => 'whatsapp',
                'type' => $mime,
            ]);

        return $this->check($response)['id'] ?? throw new WhatsAppException('No media id in upload response.');
    }

    /** Download an incoming media file. Returns [binary, mime]. */
    public function downloadMedia(string $mediaId): array
    {
        $meta = $this->check($this->http()->get($mediaId));
        $file = Http::withToken($this->workspace->access_token)->timeout(120)->get($meta['url']);
        if ($file->failed()) {
            throw new WhatsAppException('Could not download media '.$mediaId);
        }

        return [$file->body(), $meta['mime_type'] ?? 'application/octet-stream'];
    }

    public function listTemplates(): array
    {
        $templates = [];
        $url = "{$this->workspace->waba_id}/message_templates";
        $query = ['fields' => 'id,name,language,category,status,components,rejected_reason', 'limit' => 100];

        do {
            $json = $this->check($this->http()->get($url, $query));
            $templates = array_merge($templates, $json['data'] ?? []);
            $url = $json['paging']['next'] ?? null;
            $query = [];
        } while ($url);

        return $templates;
    }

    /** Returns ['id' => ..., 'status' => ..., 'category' => ...] */
    public function createTemplate(array $payload): array
    {
        return $this->check($this->http()->post("{$this->workspace->waba_id}/message_templates", $payload));
    }

    /**
     * Upload a sample file for a media-header template via the Resumable Upload API.
     * Returns the file handle Meta expects in example.header_handle.
     */
    public function uploadTemplateSample(string $absolutePath, string $mime): string
    {
        $session = $this->check($this->http()->post(config('whatsapp.app_id').'/uploads', [
            'file_length' => filesize($absolutePath),
            'file_type' => $mime,
        ]));

        $response = Http::withHeaders([
            'Authorization' => 'OAuth '.$this->workspace->access_token,
            'file_offset' => '0',
        ])->withBody(file_get_contents($absolutePath), 'application/octet-stream')
            ->post(self::baseUrl().'/'.$session['id']);

        return $this->check($response)['h'] ?? throw new WhatsAppException('No handle in upload response.');
    }

    public function phoneNumberInfo(): array
    {
        return $this->check($this->http()->get($this->workspace->phone_number_id, [
            'fields' => 'display_phone_number,verified_name,quality_rating,messaging_limit_tier',
        ]));
    }
}
