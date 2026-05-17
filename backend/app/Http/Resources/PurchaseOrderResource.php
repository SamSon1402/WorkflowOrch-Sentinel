<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PurchaseOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PurchaseOrder */
final class PurchaseOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latest = $this->latestRun();

        return [
            'id'           => $this->id,
            'external_id'  => $this->external_id,
            'portal_id'    => $this->portal_id,
            'amount_gbp'   => $this->amount_gbp,
            'priority'     => $this->priority,
            'required_by'  => $this->required_by?->toDateString(),
            'latest_run'   => $latest === null ? null : [
                'id'     => $latest->id,
                'status' => $latest->status->value,
            ],
            'created_at'   => $this->created_at?->toIso8601String(),
        ];
    }
}
