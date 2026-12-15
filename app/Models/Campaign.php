<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id', 'message_template_id', 'created_by', 'name', 'filters', 'param_mapping',
        'media_path', 'media_filename', 'include_without_opt_in', 'status', 'pause_reason',
        'scheduled_at', 'started_at', 'completed_at', 'recipients_count', 'skipped_count',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'param_mapping' => 'array',
            'include_without_opt_in' => 'boolean',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function statusCounts(): array
    {
        $counts = $this->messages()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->all();

        return array_merge(['queued' => 0, 'sent' => 0, 'delivered' => 0, 'read' => 0, 'failed' => 0], $counts);
    }
}
