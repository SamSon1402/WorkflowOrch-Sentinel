<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExceptionType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $run_id
 * @property string $portal_id
 * @property ExceptionType $type
 * @property int    $step_ordinal
 * @property string $detail
 * @property array<string,mixed>|null $classifier_evidence
 * @property bool   $auto_recovered
 * @property int    $attempts_made
 * @property string|null $recovery_plan
 * @property \Carbon\Carbon|null $resolved_at
 */
final class RunException extends Model
{
    use HasUlids;

    protected $table   = 'run_exceptions';
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type'                => ExceptionType::class,
            'classifier_evidence' => 'array',
            'auto_recovered'      => 'boolean',
            'resolved_at'         => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }
}
