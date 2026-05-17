<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Portal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Portal
 */
final class PortalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'slug'      => $this->slug,
            'name'      => $this->name,
            'base_url'  => $this->base_url,
            'status'    => $this->status->value,
            'status_label' => $this->status->label(),
            'accepts_dispatch' => $this->status->acceptsDispatch(),
            'queue_name' => $this->queueName(),
            'limits'    => [
                'max_concurrent'        => $this->maxConcurrent(),
                'max_retries'           => $this->max_retries,
                'rate_limit_per_minute' => $this->rate_limit_per_minute,
            ],
            'health'    => [
                'current_drift_score' => $this->current_drift_score,
                'consecutive_failures' => $this->consecutive_failures,
                'circuit_opened_at'   => $this->circuit_opened_at?->toIso8601String(),
                'last_success_at'     => $this->last_success_at?->toIso8601String(),
            ],
            // We never serialise the encrypted credentials, even decrypted.
            // Credentials access lives behind a separate audited endpoint.
        ];
    }
}
