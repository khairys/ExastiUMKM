<?php

namespace Tests\Feature;

use App\Models\CollectionRun;
use App\Models\CollectionTarget;
use App\Models\Opinion;
use App\Models\Source;
use App\Services\CollectionService;
use App\Services\GoogleMapsService;
use App\Services\YouTubeService;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class CollectionIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_maps_collection_normalizes_and_saves_opinions(): void
    {
        $mockGmaps = Mockery::mock(GoogleMapsService::class);
        $mockGmaps->shouldReceive('collect')
            ->once()
            ->andReturn([
                'external_run_id' => 'apify_run_test_123',
                'items' => [
                    [
                        'external_id' => 'place_gmap_1',
                        'name' => 'Kedai Kopi Lawang',
                        'url' => 'https://maps.google.com/?cid=111',
                        'metadata' => ['address' => 'Semarang', 'category' => 'Cafe'],
                        'reviews' => [
                            [
                                'external_id' => 'rev_1',
                                'source_parent_id' => 'place_gmap_1',
                                'author_name' => 'Budi',
                                'content' => 'Kopinya mantap sekali.',
                                'rating' => 5,
                                'published_at' => '2026-09-20T10:00:00Z',
                                'metadata' => ['review_url' => 'https://...'],
                            ],
                            [
                                'external_id' => 'rev_2',
                                'source_parent_id' => 'place_gmap_1',
                                'author_name' => 'Dewi',
                                'content' => 'Tempatnya cozy tapi agak ramai.',
                                'rating' => 4,
                                'published_at' => '2026-09-21T11:00:00Z',
                                'metadata' => null,
                            ],
                        ],
                    ],
                ],
            ]);

        $service = new CollectionService(googleMapsService: $mockGmaps);

        $target = CollectionTarget::create([
            'keyword' => 'kopi',
            'location' => 'Semarang',
        ]);

        $run = $service->execute($target, 'google_maps');

        $this->assertEquals('success', $run->status);
        $this->assertEquals('apify_run_test_123', $run->external_run_id);
        $this->assertEquals(2, $run->items_found);
        $this->assertEquals(2, $run->items_saved);
        $this->assertEquals(0, $run->items_duplicate);

        $this->assertDatabaseHas('sources', [
            'source_type' => 'google_maps',
            'external_id' => 'place_gmap_1',
            'name' => 'Kedai Kopi Lawang',
        ]);

        $this->assertDatabaseHas('opinions', [
            'source_type' => 'google_maps',
            'external_id' => 'rev_1',
            'content' => 'Kopinya mantap sekali.',
            'rating' => 5,
        ]);
        $this->assertDatabaseHas('opinions', [
            'source_type' => 'google_maps',
            'external_id' => 'rev_2',
            'content' => 'Tempatnya cozy tapi agak ramai.',
            'rating' => 4,
        ]);
    }

    public function test_youtube_collection_normalizes_and_saves_opinions(): void
    {
        $mockYt = Mockery::mock(YouTubeService::class);
        $mockYt->shouldReceive('collect')
            ->once()
            ->andReturn([
                'external_run_id' => null,
                'items' => [
                    [
                        'external_id' => 'video_yt_1',
                        'name' => 'Review Kopi Semarang',
                        'url' => 'https://youtube.com/watch?v=video_yt_1',
                        'metadata' => ['channel_name' => 'FoodVlogger'],
                        'comments' => [
                            [
                                'external_id' => 'comm_1',
                                'source_parent_id' => 'video_yt_1',
                                'author_name' => 'Andi',
                                'content' => 'Wajib dicoba ini kalau ke Semarang.',
                                'rating' => null,
                                'published_at' => '2026-09-22T08:00:00Z',
                                'metadata' => ['like_count' => 4],
                            ],
                        ],
                    ],
                ],
            ]);

        $service = new CollectionService(youtubeService: $mockYt);

        $target = CollectionTarget::create([
            'keyword' => 'kopi',
            'location' => 'Semarang',
        ]);

        $run = $service->execute($target, 'youtube');

        $this->assertEquals('success', $run->status);
        $this->assertEquals(1, $run->items_found);
        $this->assertEquals(1, $run->items_saved);
        $this->assertEquals(0, $run->items_duplicate);

        $this->assertDatabaseHas('sources', [
            'source_type' => 'youtube',
            'external_id' => 'video_yt_1',
            'name' => 'Review Kopi Semarang',
        ]);

        $this->assertDatabaseHas('opinions', [
            'source_type' => 'youtube',
            'external_id' => 'comm_1',
            'content' => 'Wajib dicoba ini kalau ke Semarang.',
            'rating' => null,
        ]);
    }

    public function test_deduplication_prevents_duplicate_opinions_and_updates_counters(): void
    {
        $payload = [
            'external_run_id' => 'run_dedup',
            'items' => [
                [
                    'external_id' => 'place_repeat',
                    'name' => 'Kedai Kopi Unik',
                    'url' => null,
                    'reviews' => [
                        [
                            'external_id' => 'rev_repeat_1',
                            'source_parent_id' => 'place_repeat',
                            'author_name' => 'Rina',
                            'content' => 'Tempat asik untuk nugas.',
                            'rating' => 5,
                            'published_at' => '2026-09-20T10:00:00Z',
                        ],
                        [
                            'external_id' => 'rev_repeat_2',
                            'source_parent_id' => 'place_repeat',
                            'author_name' => 'Joko',
                            'content' => 'Pelayanan ramah.',
                            'rating' => 4,
                            'published_at' => '2026-09-21T10:00:00Z',
                        ],
                    ],
                ],
            ],
        ];

        $mockGmaps = Mockery::mock(GoogleMapsService::class);
        $mockGmaps->shouldReceive('collect')
            ->twice()
            ->andReturn($payload);

        $service = new CollectionService(googleMapsService: $mockGmaps);

        $target = CollectionTarget::create([
            'keyword' => 'kopi nugas',
            'location' => 'Semarang',
        ]);

        // First run
        $run1 = $service->execute($target, 'google_maps');
        $this->assertEquals('success', $run1->status);
        $this->assertEquals(2, $run1->items_found);
        $this->assertEquals(2, $run1->items_saved);
        $this->assertEquals(0, $run1->items_duplicate);
        $this->assertEquals(2, Opinion::count());

        // Second run with same items
        $run2 = $service->execute($target, 'google_maps');
        $this->assertEquals('success', $run2->status);
        $this->assertEquals(2, $run2->items_found);
        $this->assertEquals(0, $run2->items_saved);
        $this->assertEquals(2, $run2->items_duplicate);

        // Database remains 2 opinions (no duplicates created)
        $this->assertEquals(2, Opinion::count());
    }

    public function test_collection_handles_failure_and_records_error(): void
    {
        $mockGmaps = Mockery::mock(GoogleMapsService::class);
        $mockGmaps->shouldReceive('collect')
            ->once()
            ->andThrow(new Exception('Apify rate limit exceeded or Actor timeout'));

        $service = new CollectionService(googleMapsService: $mockGmaps);

        $target = CollectionTarget::create([
            'keyword' => 'kopi',
            'location' => 'Semarang',
        ]);

        $run = $service->execute($target, 'google_maps');

        $this->assertEquals('failed', $run->status);
        $this->assertStringContainsString('Apify rate limit exceeded', $run->error_message);
        $this->assertNotNull($run->finished_at);
        $this->assertEquals(0, $run->items_saved);
    }

    public function test_empty_collection_result_is_marked_success_not_failed(): void
    {
        $mockYt = Mockery::mock(YouTubeService::class);
        $mockYt->shouldReceive('collect')
            ->once()
            ->andReturn([
                'external_run_id' => null,
                'items' => [],
            ]);

        $service = new CollectionService(youtubeService: $mockYt);

        $target = CollectionTarget::create([
            'keyword' => 'keyword_tidak_ada_hasil_xyz123',
            'location' => 'Semarang',
        ]);

        $run = $service->execute($target, 'youtube');

        $this->assertEquals('success', $run->status);
        $this->assertEquals(0, $run->items_found);
        $this->assertEquals(0, $run->items_saved);
        $this->assertEquals(0, $run->items_duplicate);
        $this->assertNull($run->error_message);
    }
}
