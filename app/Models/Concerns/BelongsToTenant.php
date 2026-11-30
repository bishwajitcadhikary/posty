<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $tenantId = TenantContext::id() ?? Auth::id();

            if ($tenantId !== null) {
                $builder->where($builder->qualifyColumn('user_id'), $tenantId);
            }
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('user_id') === null) {
                $tenantId = TenantContext::id() ?? Auth::id();

                if ($tenantId !== null) {
                    $model->setAttribute('user_id', $tenantId);
                }
            }
        });
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithoutTenantScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('tenant');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
