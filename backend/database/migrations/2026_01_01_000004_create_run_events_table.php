<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('run_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('run_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('portal_id')->constrained()->cascadeOnDelete();

            $table->string('level', 8);                       // info | warn | error | success
            $table->string('event_type', 32);                 // step_started | step_done | exception | retry | recovered | ...
            $table->unsignedSmallInteger('step_ordinal')->nullable();
            $table->text('message');
            $table->json('context')->nullable();              // structured fields

            // High-cardinality table — index only what the UI queries.
            $table->timestamp('created_at')->index();
            $table->index(['run_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('run_events');
    }
};
