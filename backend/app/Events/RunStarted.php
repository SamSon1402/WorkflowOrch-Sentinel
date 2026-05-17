<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Run;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class RunStarted implements ShouldBroadcast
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
            'run_id'      => $this->run->id,
            'portal_id'   => $this->run->portal_id,
            'attempt'     => $this->run->attempt,
            'total_steps' => $this->run->total_steps,
            'started_at'  => now()->toIso8601String(),
        ];
    }

    public function broadcastAs(): string { return 'run.started'; }
}
