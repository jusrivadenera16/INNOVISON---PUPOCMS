<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep an owner index for the foreign key before removing the single-draft limit.
        Schema::table('inventory_import_drafts', function (Blueprint $table) {
            $table->index('user_id', 'inventory_import_drafts_owner_index');
        });
        Schema::table('inventory_import_drafts', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('inventory_import_drafts')->select('user_id')->groupBy('user_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot restore the single-draft limit while an owner has multiple pending files. No drafts were removed.');
        }
        Schema::table('inventory_import_drafts', function (Blueprint $table) {
            $table->unique('user_id');
            $table->dropIndex('inventory_import_drafts_owner_index');
        });
    }
};
