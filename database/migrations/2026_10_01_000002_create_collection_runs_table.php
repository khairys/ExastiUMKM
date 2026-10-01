<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('collection_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_target_id')->constrained('collection_targets')->cascadeOnDelete();
            $table->string('source_type', 30);
            $table->string('status', 20)->default('pending');
            $table->string('external_run_id', 255)->nullable();
            $table->unsignedInteger('items_found')->default(0);
            $table->unsignedInteger('items_saved')->default(0);
            $table->unsignedInteger('items_duplicate')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index('collection_target_id');
            $table->index('source_type');
            $table->index('status');
            $table->index('started_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('collection_runs');
    }
};
