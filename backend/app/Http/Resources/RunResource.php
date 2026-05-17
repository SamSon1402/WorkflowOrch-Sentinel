<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Run;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Run
 */
final class RunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'status'    => $this->status->value,
            'is_terminal' => $this->status->isTerminal(),
            'needs_attention' => $this->status->needsHumanAttention(),
            'attempt'   => $this->attempt,
            'progress'  => [
                'current_step' => $this->current_step_ordinal,
                'total_steps'  => $this->total_steps,
                'percent'      => $this->total_steps > 0
                    ? (int) round(($this->current_step_ordinal / $this->total_steps) * 100)
                    : 0,
            ],
            'portal'    => $this->whenLoaded('portal', fn () => [
                'id'   => $this->portal->id,
                'slug' => $this->portal->slug,
                'name' => $this->portal->name,
            ]),
            'purchase_order' => $this->whenLoaded('purchaseOrder', fn () => [
                'id'          => $this->purchaseOrder->id,
                'external_id' => $this->purchaseOrder->external_id,
                'amount_gbp'  => $this->purchaseOrder->amount_gbp,
            ]),
            'cost'      => [
                'usd'         => $this->cost_usd,
                'model_usage' => $this->model_usage ?? [],
            ],
            'timing'    => [
                'started_at'  => $this->started_at?->toIso8601String(),
                'finished_at' => $this->finished_at?->toIso8601String(),
                'duration_ms' => $this->duration_ms,
            ],
            'failure_reason' => $this->failure_reason,
            'events'    => RunEventResource::collection($this->whenLoaded('events')),
            'exceptions' => $this->whenLoaded('exceptions', fn () => $this->exceptions->map(fn ($e) => [
                'id'             => $e->id,
                'type'           => $e->type->value,
                'type_label'     => $e->type->label(),
                'step_ordinal'   => $e->step_ordinal,
                'detail'         => $e->detail,
                'auto_recovered' => $e->auto_recovered,
                'resolved_at'    => $e->resolved_at?->toIso8601String(),
            ])),
        ];
    }
}
