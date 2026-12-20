<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contribution_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            // Snapshot, so the plan still reads right if the pack is renamed or repriced.
            $table->string('product_name');
            $table->string('product_image_url')->nullable();
            $table->unsignedSmallInteger('months');
            $table->unsignedInteger('pack_price_kobo');
            $table->unsignedInteger('delivery_fee_kobo')->default(0);
            // What the customer pays in total: the pack plus delivery, split across the installments.
            $table->unsignedInteger('total_kobo');
            $table->string('status')->default('active');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            // Money handed back to the customer so far; what is still owed is paid minus this.
            $table->unsignedInteger('refunded_kobo')->default(0);
            $table->timestamp('refunded_at')->nullable();
            $table->string('refund_note', 500)->nullable();
            // Set once staff have been warned the pack may not be there when the plan is paid up.
            $table->timestamp('stock_alerted_at')->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_plans');
    }
};
