<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_plans', function (Blueprint $table): void {
            $table->timestamp('cancelled_at')->nullable()->after('completed_at');
            $table->string('cancellation_reason', 500)->nullable()->after('cancelled_at');
            // Money handed back to the customer so far; what is still owed is paid minus this.
            $table->unsignedInteger('refunded_kobo')->default(0)->after('cancellation_reason');
            $table->timestamp('refunded_at')->nullable()->after('refunded_kobo');
            $table->string('refund_note', 500)->nullable()->after('refunded_at');
            // Set once staff have been warned the pack may not be there when the plan is paid up.
            $table->timestamp('stock_alerted_at')->nullable()->after('refund_note');
        });
    }

    public function down(): void
    {
        Schema::table('contribution_plans', function (Blueprint $table): void {
            $table->dropColumn(['cancelled_at', 'cancellation_reason', 'refunded_kobo', 'refunded_at', 'refund_note', 'stock_alerted_at']);
        });
    }
};
