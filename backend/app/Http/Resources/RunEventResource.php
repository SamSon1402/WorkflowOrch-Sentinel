<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\RunEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RunEvent */
final class RunEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'level'        => $this->level,
            'event_type'   => $this->event_type,
            'step_ordinal' => $this->step_ordinal,
            'message'      => $this->message,
            'context'      => $this->context,
            'at'           => $this->created_at->toIso8601String(),
        ];
    }
}
