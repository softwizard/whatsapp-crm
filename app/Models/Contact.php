<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    use BelongsToWorkspace, HasFactory;

    /** Customer service window: free-form messages allowed this long after the contact's last message. */
    public const SERVICE_WINDOW_HOURS = 24;

    protected $fillable = [
        'workspace_id', 'name', 'phone', 'country_code', 'company', 'email', 'status',
        'tags', 'custom_fields', 'owner_id', 'notes',
        'opted_in_at', 'opt_in_source', 'opted_out_at',
        'last_inbound_at', 'last_contacted_at', 'unread_count',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'custom_fields' => 'array',
            'opted_in_at' => 'datetime',
            'opted_out_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'last_contacted_at' => 'datetime',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function hasOptedIn(): bool
    {
        return $this->opted_in_at !== null;
    }

    public function hasOptedOut(): bool
    {
        return $this->opted_out_at !== null;
    }

    public function serviceWindowOpen(): bool
    {
        return $this->last_inbound_at !== null
            && $this->last_inbound_at->gt(now()->subHours(self::SERVICE_WINDOW_HOURS));
    }

    public function serviceWindowClosesAt(): ?CarbonInterface
    {
        return $this->serviceWindowOpen()
            ? $this->last_inbound_at->copy()->addHours(self::SERVICE_WINDOW_HOURS)
            : null;
    }

    /** Value used to fill a template placeholder: name, company, email, phone, or custom:<key>. */
    public function fieldValue(string $field): string
    {
        if (str_starts_with($field, 'custom:')) {
            return (string) data_get($this->custom_fields, substr($field, 7), '');
        }

        return (string) match ($field) {
            'name', 'company', 'email', 'phone', 'status' => $this->{$field} ?? '',
            'first_name' => strtok((string) $this->name, ' ') ?: '',
            default => '',
        };
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        if ($search = $filters['q'] ?? null) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('company', 'like', "%{$search}%"));
        }
        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }
        foreach (array_filter((array) ($filters['tags'] ?? [])) as $tag) {
            $query->whereJsonContains('tags', $tag);
        }
        if (! empty($filters['owner_id'])) {
            $query->where('owner_id', $filters['owner_id']);
        }

        return $query;
    }
}
