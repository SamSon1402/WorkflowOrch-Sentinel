<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int    $tenant_id
 * @property string $portal_id
 * @property string $external_id
 * @property array<string,mixed> $payload
 * @property float  $amount_gbp
 * @property string|null $required_by
 * @property string $priority
 */
final class PurchaseOrder extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'payload'     => 'array',
            'amount_gbp'  => 'float',
            'required_by' => 'date',
        ];
    }

    public function portal(): BelongsTo
    {
        return $this->belongsTo(Portal::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(Run::class);
    }

    public function latestRun(): ?Run
    {
        return $this->runs()->latest()->first();
    }
}
