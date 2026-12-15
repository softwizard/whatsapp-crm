<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Workspace extends Model
{
    use HasFactory;

    public const DEFAULT_OPT_OUT_KEYWORDS = ['STOP', 'UNSUBSCRIBE'];

    public const DEFAULT_STATUSES = ['Lead', 'Active', 'Inactive'];

    protected $fillable = [
        'name', 'timezone', 'currency', 'locale', 'status',
        'waba_id', 'phone_number_id', 'display_phone_number', 'access_token',
        'quality_rating', 'messaging_limit_tier', 'whatsapp_connected_at',
        'opt_out_keywords', 'contact_statuses', 'custom_fields',
        'daily_cold_send_cap', 'max_seats', 'max_contacts', 'max_bulk_sends_per_month',
    ];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'opt_out_keywords' => 'array',
            'contact_statuses' => 'array',
            'custom_fields' => 'array',
            'whatsapp_connected_at' => 'datetime',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function isConnected(): bool
    {
        return $this->phone_number_id && $this->access_token;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function optOutKeywords(): array
    {
        return array_map('strtoupper', $this->opt_out_keywords ?: self::DEFAULT_OPT_OUT_KEYWORDS);
    }

    public function statuses(): array
    {
        return $this->contact_statuses ?: self::DEFAULT_STATUSES;
    }

    public function customFields(): array
    {
        return $this->custom_fields ?: [];
    }
}
