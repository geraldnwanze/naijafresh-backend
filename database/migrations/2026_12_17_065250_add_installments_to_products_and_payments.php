<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            // Food packs only: month counts a customer can pay the pack off over, e.g. [3, 6, 12].
            $table->json('installment_months')->nullable()->after('cut_piece_options');
        });

        Schema::table('payments', function (Blueprint $table): void {
            // An installment payment belongs to a savings plan rather than to an order.
            $table->foreignId('order_id')->nullable()->change();
            $table->foreignId('contribution_installment_id')->nullable()->after('order_id')
                ->constrained('contribution_installments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('contribution_installment_id');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('installment_months');
        });
    }
};
