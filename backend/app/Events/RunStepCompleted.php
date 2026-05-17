<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\RunStepOutcome;
use App\Models\Run;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class RunStepCompleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Run $run,
        public readonly int $stepOrdinal,
        public readonly RunStepOutcome $outcome,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("run.{$this->run->id}"),
            new PrivateChannel("portal.{$this->run->portal_id}"),
        ];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'run_id'        => $this->run->id,
            'step_ordinal'  => $this->stepOrdinal,
            'total_steps'   => $this->run->total_steps,
            'outcome'       => $this->outcome->value,
            'percent'       => $this->run->total_steps > 0
                ? (int) round(($this->stepOrdinal / $this->run->total_steps) * 100)
                : 0,
        ];
    }

    public function broadcastAs(): string { return 'run.step.completed'; }
}
