<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('opinions', function (Blueprint $table) {
            $table->foreignId('collection_target_id')
                ->nullable()
                ->after('id')
                ->constrained('collection_targets')
                ->nullOnDelete();

            $table->index('collection_target_id');
        });

        // Backfill existing opinions to their nearest/latest collection target if exists
        $latestTarget = DB::table('collection_targets')->latest('id')->first();
        if ($latestTarget) {
            DB::table('opinions')
                ->whereNull('collection_target_id')
                ->update(['collection_target_id' => $latestTarget->id]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('opinions', function (Blueprint $table) {
            $table->dropForeign(['collection_target_id']);
            $table->dropIndex(['collection_target_id']);
            $table->dropColumn('collection_target_id');
        });
    }
};
