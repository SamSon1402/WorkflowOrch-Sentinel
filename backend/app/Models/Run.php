<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RunStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int    $tenant_id
 * @property string $purchase_order_id
 * @property string $portal_id
 * @property RunStatus $status
 * @property int    $attempt
 * @property int    $current_step_ordinal
 * @property int    $total_steps
 * @property array<string,mixed> $workflow_snapshot
 * @property float  $cost_usd
 * @property array<string,int>|null $model_usage
 * @property \Carbon\Carbon|null $started_at
 * @property \Carbon\Carbon|null $finished_at
 * @property int|null $duration_ms
 * @property string|null $failure_reason
 * @property int    $lock_version
 */
final class Run extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status'            => RunStatus::class,
            'workflow_snapshot' => 'array',
            'model_usage'       => 'array',
            'cost_usd'          => 'float',
            'started_at'        => 'datetime',
            'finished_at'       => 'datetime',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function portal(): BelongsTo
    {
        return $this->belongsTo(Portal::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(RunEvent::class)->latest();
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(RunException::class)->latest();
    }

    /**
     * Optimistic concurrency transition. If `lock_version` has moved
     * since we loaded this row (another worker escalated, a human
     * cancelled), the update affects zero rows and we raise. The caller
     * decides whether to re-fetch and retry, or abandon.
     */
    public function transitionTo(RunStatus $target): void
    {
        if (!$this->status->canTransitionTo($target)) {
            throw new \DomainException(
                "Run {$this->id} cannot move from {$this->status->value} to {$target->value}"
            );
        }

        $affected = static::query()
            ->where('id', $this->id)
            ->where('lock_version', $this->lock_version)
            ->update([
                'status'       => $target->value,
                'lock_version' => $this->lock_version + 1,
                'updated_at'   => now(),
            ]);

        if ($affected === 0) {
            throw new \RuntimeException(
                "Run {$this->id} was modified by another worker — refusing to transition."
            );
        }

        $this->status       = $target;
        $this->lock_version++;
    }
}
