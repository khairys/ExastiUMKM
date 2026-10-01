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
        Schema::create('opinions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('sources')->cascadeOnDelete();
            $table->string('source_type', 30);
            $table->string('external_id', 255);
            $table->string('source_parent_id', 255)->nullable();
            $table->string('author_name', 255)->nullable();
            $table->text('content');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('collected_at');
            $table->string('sentiment', 20)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['source_type', 'external_id']);
            $table->index('source_id');
            $table->index('source_type');
            $table->index('published_at');
            $table->index('sentiment');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('opinions');
    }
};
