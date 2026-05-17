<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Run;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class RunCompleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly Run $run) {}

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
            'run_id'          => $this->run->id,
            'status'          => $this->run->status->value,
            'duration_ms'     => $this->run->duration_ms,
            'cost_usd'        => $this->run->cost_usd,
            'model_usage'     => $this->run->model_usage ?? [],
            'failure_reason'  => $this->run->failure_reason,
            'finished_at'     => $this->run->finished_at?->toIso8601String(),
        ];
    }

    public function broadcastAs(): string { return 'run.completed'; }
}
