<?php

declare(strict_types=1);

use App\Enums\RunStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('runs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('portal_id')->constrained()->cascadeOnDelete();

            $table->string('status', 16)->default(RunStatus::Queued->value);
            $table->unsignedTinyInteger('attempt')->default(1);
            $table->unsignedSmallInteger('current_step_ordinal')->default(0);
            $table->unsignedSmallInteger('total_steps')->default(0);

            // The workflow snapshot used for this run. Stored as JSON
            // (not a foreign key to workflows) because the workflow may
            // be edited after the run starts and we need a stable view
            // of what was actually executed.
            $table->json('workflow_snapshot');

            $table->decimal('cost_usd', 8, 4)->default(0);
            $table->json('model_usage')->nullable();          // {tier => calls}

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();

            $table->text('failure_reason')->nullable();

            // For optimistic concurrency on the state transitions —
            // RunExecutor uses this to detect a concurrent escalation.
            $table->unsignedInteger('lock_version')->default(0);

            $table->timestamps();

            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['portal_id', 'status']);
            $table->index('purchase_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('runs');
    }
};
