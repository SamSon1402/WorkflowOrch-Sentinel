<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PortalStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

/**
 * @property string  $id
 * @property int     $tenant_id
 * @property string  $slug
 * @property string  $name
 * @property string  $base_url
 * @property string|null $template_workflow_id
 * @property PortalStatus $status
 * @property int|null $max_concurrent
 * @property int|null $max_retries
 * @property int|null $rate_limit_per_minute
 * @property array<string,mixed>|null $credentials_encrypted
 * @property int     $current_drift_score
 * @property int     $consecutive_failures
 * @property \Carbon\Carbon|null $circuit_opened_at
 * @property \Carbon\Carbon|null $last_success_at
 */
final class Portal extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status'                => PortalStatus::class,
            'credentials_encrypted' => 'array',
            'circuit_opened_at'     => 'datetime',
            'last_success_at'       => 'datetime',
        ];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(Run::class);
    }

    /**
     * Queue name for jobs targeting this portal. The orchestrator
     * dispatches with `->onQueue($portal->queueName())` so each portal
     * has its own worker pool.
     */
    public function queueName(): string
    {
        return config('orchestrator.queue_prefix') . $this->slug;
    }

    public function maxConcurrent(): int
    {
        return $this->max_concurrent ?? (int) config('orchestrator.default_concurrent');
    }

    /**
     * Decrypt the credentials envelope. Stored encrypted at rest;
     * callers receive the plaintext shape (still a hash, not the raw
     * password — the portal layer salts on use).
     *
     * @return array<string, mixed>
     */
    public function decryptedCredentials(): array
    {
        if (empty($this->credentials_encrypted)) return [];
        return array_map(
            static fn (string $cipher) => Crypt::decryptString($cipher),
            $this->credentials_encrypted,
        );
    }
}
