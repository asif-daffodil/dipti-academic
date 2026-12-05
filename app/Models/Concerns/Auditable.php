<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use App\Support\AuditContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

trait Auditable
{
    protected ?string $pendingAuditReason = null;

    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            /** @var self $model */
            $model->recordAuditEvent('created', null, $model->filterAuditableAttributes($model->getAttributes()));
        });

        static::updated(function (Model $model): void {
            /** @var self $model */
            $dirty = $model->filterAuditableAttributes($model->getDirty());
            if ($dirty === []) {
                return;
            }

            $old = [];
            foreach (array_keys($dirty) as $key) {
                $old[$key] = $model->getRawOriginal($key);
            }

            $model->recordAuditEvent('updated', $old, $dirty);
        });

        static::deleted(function (Model $model): void {
            /** @var self $model */
            $model->recordAuditEvent('deleted', $model->filterAuditableAttributes($model->getRawOriginal()), null);
        });

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::registerModelEvent('restored', function (Model $model): void {
                /** @var self $model */
                $model->recordAuditEvent('restored', null, $model->filterAuditableAttributes($model->getAttributes()));
            });
        }
    }

    /**
     * @return MorphMany<AuditLog, $this>
     */
    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }

    public function withAuditReason(?string $reason): static
    {
        $this->pendingAuditReason = $reason;

        return $this;
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function recordAuditEvent(
        string $event,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
    ): void {
        $resolvedReason = $reason ?? $this->pendingAuditReason ?? AuditContext::reason();
        $this->pendingAuditReason = null;

        $request = app()->runningInConsole() ? null : request();

        AuditLog::query()->create([
            'user_id' => Auth::id(),
            'auditable_type' => $this->getMorphClass(),
            'auditable_id' => $this->getKey(),
            'event' => $event,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'reason' => $resolvedReason,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function filterAuditableAttributes(array $attributes): array
    {
        $excluded = $this->auditExcludeAttributes();

        return array_diff_key($attributes, array_flip($excluded));
    }

    /**
     * @return list<string>
     */
    protected function auditExcludeAttributes(): array
    {
        return [
            'password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'created_at',
            'updated_at',
        ];
    }
}
