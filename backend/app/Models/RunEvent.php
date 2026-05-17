<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only log of everything that happened in a Run. High cardinality
 * (typically 10-50 rows per run, 8 portals * thousands of runs/month).
 *
 * @property string $id
 * @property string $run_id
 * @property string $portal_id
 * @property string $level         info|warn|error|success
 * @property string $event_type
 * @property int|null $step_ordinal
 * @property string $message
 * @property array<string,mixed>|null $context
 * @property \Carbon\Carbon $created_at
 */
final class RunEvent extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;        // append-only

    protected $guarded = [];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }
}
