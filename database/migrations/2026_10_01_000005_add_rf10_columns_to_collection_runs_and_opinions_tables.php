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
        Schema::table('collection_runs', function (Blueprint $table) {
            $table->string('phase', 30)->default('queued')->after('status');
            $table->unsignedInteger('progress_current')->default(0)->after('items_duplicate');
            $table->unsignedInteger('progress_total')->nullable()->after('progress_current');
            $table->unsignedInteger('items_relevant')->default(0)->after('progress_total');
            $table->unsignedInteger('items_irrelevant')->default(0)->after('items_relevant');
            $table->unsignedInteger('items_uncertain')->default(0)->after('items_irrelevant');

            $table->index('phase');
        });

        Schema::table('opinions', function (Blueprint $table) {
            $table->string('relevance_status', 20)->default('pending')->after('sentiment');
            $table->smallInteger('relevance_score')->nullable()->after('relevance_status');
            $table->string('relevance_method', 30)->nullable()->after('relevance_score');
            $table->string('relevance_reason', 50)->nullable()->after('relevance_method');

            $table->index('relevance_status');
        });

        // Backfill existing data as specified in REVISI.md Section 40
        DB::table('opinions')
            ->where('source_type', 'google_maps')
            ->update([
                'relevance_status' => 'relevant',
                'relevance_method' => 'source_native',
                'relevance_reason' => 'google_maps_review',
            ]);

        DB::table('opinions')
            ->where('source_type', 'youtube')
            ->update([
                'relevance_status' => 'pending',
                'relevance_method' => null,
                'relevance_reason' => null,
            ]);

        // Backfill existing completed runs phase
        DB::table('collection_runs')
            ->where('status', 'success')
            ->update(['phase' => 'completed']);

        DB::table('collection_runs')
            ->where('status', 'failed')
            ->update(['phase' => 'failed']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('opinions', function (Blueprint $table) {
            $table->dropIndex(['relevance_status']);
            $table->dropColumn([
                'relevance_status',
                'relevance_score',
                'relevance_method',
                'relevance_reason',
            ]);
        });

        Schema::table('collection_runs', function (Blueprint $table) {
            $table->dropIndex(['phase']);
            $table->dropColumn([
                'phase',
                'progress_current',
                'progress_total',
                'items_relevant',
                'items_irrelevant',
                'items_uncertain',
            ]);
        });
    }
};
