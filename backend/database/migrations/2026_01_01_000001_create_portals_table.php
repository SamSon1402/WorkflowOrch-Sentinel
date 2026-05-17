<?php

declare(strict_types=1);

use App\Enums\PortalStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portals', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();

            $table->string('slug', 64);                       // e.g. "brammer", used in queue name
            $table->string('name');
            $table->string('base_url');

            // Each portal references a parsed workflow template (typically
            // produced by ScreenFlow-Replay). Nullable so portals can be
            // pre-registered before a workflow has been parsed.
            $table->ulid('template_workflow_id')->nullable();

            $table->string('status', 24)->default(PortalStatus::Healthy->value);

            // Overrides for the global defaults in config/orchestrator.php.
            // Nullable = "use config default". A portal that's particularly
            // sensitive can set max_concurrent=1.
            $table->unsignedTinyInteger('max_concurrent')->nullable();
            $table->unsignedTinyInteger('max_retries')->nullable();
            $table->unsignedSmallInteger('rate_limit_per_minute')->nullable();

            // Encrypted credentials envelope. Schema-less because each
            // portal's auth shape is different (basic / oauth / session
            // cookie / API key). Decryption is via Laravel's encrypter.
            $table->json('credentials_encrypted')->nullable();

            // Live health, recomputed by PortalHealthService:
            $table->unsignedTinyInteger('current_drift_score')->default(0);   // 0..100
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            $table->timestamp('circuit_opened_at')->nullable();
            $table->timestamp('last_success_at')->nullable();

            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portals');
    }
};
