<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Frozen meat and fish now sit in Protein beside the fresh cuts (customers filter by
 * Fresh or Frozen), and every weight-sold protein can be cut. Sold-by-weight products
 * in Frozen Foods are the proteins; fixed packs (vegetables, yam chips) stay there.
 * Deployed stores do not re-run seeders, so the catalogue is brought in line here.
 */
return new class extends Migration
{
    public function up(): void
    {
        $proteinId = DB::table('categories')->where('slug', 'protein')->value('id');

        if ($proteinId === null) {
            return;
        }

        $frozenFoodsId = DB::table('categories')->where('slug', 'frozen-foods')->value('id');

        if ($frozenFoodsId !== null) {
            DB::table('products')
                ->where('category_id', $frozenFoodsId)
                ->where('sold_by', 'weight')
                ->update(['category_id' => $proteinId]);
        }

        DB::table('products')
            ->where('category_id', $proteinId)
            ->where('sold_by', 'weight')
            ->update(['offers_cutting' => true]);
    }

    /**
     * Not reversible: which products sat in Frozen Foods, and which already offered
     * cutting, is no longer known once they are moved.
     */
    public function down(): void {}
};
