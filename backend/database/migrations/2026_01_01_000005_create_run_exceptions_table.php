<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('run_exceptions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('run_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('portal_id')->constrained()->cascadeOnDelete();

            $table->string('type', 24);                       // ExceptionType enum
            $table->unsignedSmallInteger('step_ordinal');
            $table->text('detail');
            $table->json('classifier_evidence')->nullable();  // what the model saw

            $table->boolean('auto_recovered')->default(false);
            $table->unsignedTinyInteger('attempts_made')->default(0);
            $table->text('recovery_plan')->nullable();        // human-readable description

            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['portal_id', 'type']);
            $table->index(['run_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('run_exceptions');
    }
};
