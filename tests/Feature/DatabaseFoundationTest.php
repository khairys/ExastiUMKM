<?php

namespace Tests\Feature;

use App\Models\CollectionRun;
use App\Models\CollectionTarget;
use App\Models\Opinion;
use App\Models\Source;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_collection_target_and_collection_run_relationship(): void
    {
        $target = CollectionTarget::create([
            'keyword' => 'kopi',
            'location' => 'Semarang',
        ]);

        $this->assertDatabaseHas('collection_targets', [
            'id' => $target->id,
            'keyword' => 'kopi',
            'location' => 'Semarang',
        ]);

        $run = $target->runs()->create([
            'source_type' => 'google_maps',
            'status' => 'pending',
            'items_found' => 10,
            'items_saved' => 8,
            'items_duplicate' => 2,
        ]);

        $this->assertDatabaseHas('collection_runs', [
            'id' => $run->id,
            'collection_target_id' => $target->id,
            'source_type' => 'google_maps',
            'status' => 'pending',
        ]);

        $this->assertInstanceOf(CollectionTarget::class, $run->target);
        $this->assertEquals($target->id, $run->target->id);
        $this->assertCount(1, $target->runs);
    }

    public function test_can_create_source_and_opinion_relationship(): void
    {
        $source = Source::create([
            'source_type' => 'google_maps',
            'external_id' => 'place_abc123',
            'name' => 'Kedai Kopi Lawang',
            'url' => 'https://maps.google.com/?cid=123',
            'metadata' => ['rating' => 4.8, 'address' => 'Semarang'],
        ]);

        $this->assertDatabaseHas('sources', [
            'id' => $source->id,
            'external_id' => 'place_abc123',
        ]);

        $opinion = $source->opinions()->create([
            'source_type' => 'google_maps',
            'external_id' => 'review_xyz999',
            'source_parent_id' => 'place_abc123',
            'author_name' => 'Budi Santoso',
            'content' => 'Kopinya sangat nikmat dan suasananya tenang.',
            'rating' => 5,
            'published_at' => now()->subDays(2),
            'collected_at' => now(),
            'sentiment' => 'positive',
            'metadata' => ['likes' => 3],
        ]);

        $this->assertDatabaseHas('opinions', [
            'id' => $opinion->id,
            'source_id' => $source->id,
            'external_id' => 'review_xyz999',
            'rating' => 5,
        ]);

        $this->assertInstanceOf(Source::class, $opinion->source);
        $this->assertEquals($source->id, $opinion->source->id);
        $this->assertCount(1, $source->opinions);
    }

    public function test_duplicate_source_is_rejected_by_unique_constraint(): void
    {
        Source::create([
            'source_type' => 'youtube',
            'external_id' => 'video_12345',
            'name' => 'Review Kopi Semarang',
        ]);

        $this->expectException(QueryException::class);

        Source::create([
            'source_type' => 'youtube',
            'external_id' => 'video_12345',
            'name' => 'Duplicate Video',
        ]);
    }

    public function test_duplicate_opinion_is_rejected_by_unique_constraint(): void
    {
        $source = Source::create([
            'source_type' => 'youtube',
            'external_id' => 'video_12345',
            'name' => 'Review Kopi Semarang',
        ]);

        Opinion::create([
            'source_id' => $source->id,
            'source_type' => 'youtube',
            'external_id' => 'comment_888',
            'source_parent_id' => 'video_12345',
            'author_name' => 'Siti',
            'content' => 'Bagus sekali informasinya!',
            'rating' => null,
            'published_at' => now()->subDay(),
            'collected_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        Opinion::create([
            'source_id' => $source->id,
            'source_type' => 'youtube',
            'external_id' => 'comment_888',
            'source_parent_id' => 'video_12345',
            'author_name' => 'Siti',
            'content' => 'Bagus sekali informasinya (duplicate)!',
            'rating' => null,
            'published_at' => now()->subDay(),
            'collected_at' => now(),
        ]);
    }
}
