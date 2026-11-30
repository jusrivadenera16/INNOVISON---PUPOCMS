<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('items') && Schema::hasIndex('items', 'items_stock_number_unique')) {
            Schema::table('items', function (Blueprint $table): void {
                $table->dropUnique('items_stock_number_unique');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('items') || !Schema::hasColumn('items', 'stock_number') || Schema::hasIndex('items', 'items_stock_number_unique')) {
            return;
        }

        $hasDuplicates = DB::table('items')->whereNotNull('stock_number')
            ->selectRaw('LOWER(stock_number) AS normalized_stock_number')
            ->groupByRaw('LOWER(stock_number)')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        if ($hasDuplicates) {
            throw new RuntimeException('Cannot restore unique stock numbers while items share a stock number.');
        }

        Schema::table('items', function (Blueprint $table): void {
            $table->unique('stock_number', 'items_stock_number_unique');
        });
    }
};
