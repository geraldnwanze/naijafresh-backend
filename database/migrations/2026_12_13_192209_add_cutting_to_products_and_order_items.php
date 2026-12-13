<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            // Weight-sold proteins can be cut on request; the customer picks a
            // piece count from this list (null = the model's default list).
            $table->boolean('offers_cutting')->default(false)->after('max_weight_grams');
            $table->json('cut_piece_options')->nullable()->after('offers_cutting');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            // Null = supplied whole (not cut).
            $table->unsignedSmallInteger('cut_pieces')->nullable()->after('variant_name');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('cut_pieces');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['offers_cutting', 'cut_piece_options']);
        });
    }
};
