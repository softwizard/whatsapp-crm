<?php

namespace App\Models\Concerns;

use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Tenant isolation: when a workspace user is logged in, every query on the
 * model is limited to that user's workspace and new rows are stamped with it.
 * Webhooks and queued jobs run without a user and must set workspace_id
 * explicitly.
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope('workspace', function (Builder $builder) {
            $user = Auth::user();
            if ($user && $user->workspace_id) {
                $builder->where($builder->getModel()->getTable().'.workspace_id', $user->workspace_id);
            }
        });

        static::creating(function ($model) {
            $user = Auth::user();
            if (! $model->workspace_id && $user && $user->workspace_id) {
                $model->workspace_id = $user->workspace_id;
            }
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
