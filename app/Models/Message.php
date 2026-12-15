<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use BelongsToWorkspace;

    /** Status rank, so an out-of-order webhook (delivered after read) never moves a message backwards. */
    public const STATUS_RANK = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];

    protected $fillable = [
        'workspace_id', 'contact_id', 'user_id', 'campaign_id', 'direction', 'type', 'body',
        'template_name', 'template_language', 'template_params',
        'media_path', 'media_mime', 'media_filename', 'meta_media_id', 'meta_message_id',
        'status', 'error_code', 'error_message', 'dispatched_at', 'sent_at', 'delivered_at', 'read_at',
    ];

    protected function casts(): array
    {
        return [
            'template_params' => 'array',
            'dispatched_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function isMedia(): bool
    {
        return in_array($this->type, ['document', 'image', 'video', 'audio', 'sticker'], true);
    }
}
