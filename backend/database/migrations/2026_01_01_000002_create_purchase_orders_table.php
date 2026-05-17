<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('portal_id')->constrained()->cascadeOnDelete();

            /*
             * The tenant's own ID for this PO (from their ERP). Combined
             * with tenant_id this uniquely identifies a PO from the
             * customer's perspective — we use it for idempotency on the
             * intake endpoint.
             */
            $table->string('external_id', 96);

            $table->json('payload');                          // line items, header, etc.
            $table->decimal('amount_gbp', 10, 2)->default(0);
            $table->date('required_by')->nullable();
            $table->string('priority', 8)->default('normal'); // low | normal | high | urgent
            $table->timestamps();

            $table->unique(['tenant_id', 'external_id']);     // ← idempotency
            $table->index(['portal_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
