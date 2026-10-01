<?php

namespace Tests\Feature;

use App\Jobs\CollectGoogleMapsJob;
use App\Jobs\CollectYouTubeJob;
use App\Models\CollectionRun;
use App\Models\CollectionTarget;
use App\Models\Opinion;
use App\Models\Source;
use App\Services\CollectionService;
use App\Services\GoogleMapsService;
use App\Services\YouTubeService;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class AsyncCollectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_collect_endpoint_dispatches_jobs_and_returns_accepted(): void
    {
        Queue::fake();

        $response = $this->postJson(route('collect'), [
            'keyword' => 'martabak',
            'location' => 'Semarang',
            'sources' => ['google_maps', 'youtube'],
            'max_items' => 2,
            'max_opinions' => 5,
        ]);

        $response->assertStatus(202);
        $response->assertJsonStructure([
            'message',
            'runs' => [
                '*' => ['id', 'source_type', 'status', 'phase'],
            ],
        ]);

        $this->assertEquals(2, CollectionRun::count());

        $mapsRun = CollectionRun::where('source_type', 'google_maps')->first();
        $this->assertNotNull($mapsRun);
        $this->assertEquals('pending', $mapsRun->status);
        $this->assertEquals('queued', $mapsRun->phase);
        $this->assertNull($mapsRun->started_at);

        $ytRun = CollectionRun::where('source_type', 'youtube')->first();
        $this->assertNotNull($ytRun);
        $this->assertEquals('pending', $ytRun->status);
        $this->assertEquals('queued', $ytRun->phase);

        Queue::assertPushed(CollectGoogleMapsJob::class, function ($job) use ($mapsRun) {
            return $job->run->id === $mapsRun->id;
        });

        Queue::assertPushed(CollectYouTubeJob::class, function ($job) use ($ytRun) {
            return $job->run->id === $ytRun->id;
        });
    }

    public function test_active_run_protection_prevents_duplicate_runs(): void
    {
        Queue::fake();

        // First submit
        $resp1 = $this->postJson(route('collect'), [
            'keyword' => 'martabak',
            'location' => 'Semarang',
            'sources' => ['google_maps'],
        ]);
        $resp1->assertStatus(202);
        $runId1 = $resp1->json('runs.0.id');

        // Second identical submit while run is still pending
        $resp2 = $this->postJson(route('collect'), [
            'keyword' => 'martabak',
            'location' => 'Semarang',
            'sources' => ['google_maps'],
        ]);
        $resp2->assertStatus(202);
        $runId2 = $resp2->json('runs.0.id');

        // Should return the exact same run and NOT create a duplicate
        $this->assertEquals($runId1, $runId2);
        $this->assertEquals(1, CollectionRun::where('source_type', 'google_maps')->count());
    }

    public function test_collection_runs_status_endpoint_returns_data_without_external_api(): void
    {
        $target = CollectionTarget::create([
            'keyword' => 'martabak',
            'location' => 'Semarang',
        ]);

        $run = CollectionRun::create([
            'collection_target_id' => $target->id,
            'source_type' => 'youtube',
            'status' => 'running',
            'phase' => 'collecting',
            'progress_current' => 2,
            'progress_total' => 5,
            'items_found' => 20,
            'items_saved' => 18,
            'items_duplicate' => 2,
            'items_relevant' => 8,
            'items_irrelevant' => 7,
            'items_uncertain' => 3,
        ]);

        $response = $this->getJson(route('collection-runs.status', ['ids' => [$run->id]]));

        $response->assertStatus(200);
        $response->assertJson([
            'runs' => [
                [
                    'id' => $run->id,
                    'source_type' => 'youtube',
                    'status' => 'running',
                    'phase' => 'collecting',
                    'progress_current' => 2,
                    'progress_total' => 5,
                    'items_found' => 20,
                    'items_saved' => 18,
                    'items_duplicate' => 2,
                    'items_relevant' => 8,
                    'items_irrelevant' => 7,
                    'items_uncertain' => 3,
                ],
            ],
        ]);
    }

    public function test_youtube_job_executes_progressive_persistence_and_relevance(): void
    {
        $mockYt = Mockery::mock(YouTubeService::class);
        $mockYt->shouldReceive('collect')
            ->once()
            ->andReturnUsing(function ($keyword, $location, $maxVideos, $maxComments, $onVideoCollected) {
                // Simulate progressive collection callback
                $videoData = [
                    'external_id' => 'v_prog_1',
                    'name' => 'Review Martabak Telor Enak',
                    'url' => 'https://youtube.com/watch?v=v_prog_1',
                    'metadata' => ['description' => 'Mencoba martabak enak di Semarang'],
                    'comments' => [
                        [
                            'external_id' => 'c_rel_1',
                            'source_parent_id' => 'v_prog_1',
                            'author_name' => 'Budi',
                            'content' => 'Martabak ini gurih dan lezat sekali!',
                            'published_at' => '2026-09-25T10:00:00Z',
                            'metadata' => ['like_count' => 5],
                        ],
                        [
                            'external_id' => 'c_irrel_1',
                            'source_parent_id' => 'v_prog_1',
                            'author_name' => 'Siti',
                            'content' => 'Bang kameranya jernih banget, pake mic apa?',
                            'published_at' => '2026-09-25T10:05:00Z',
                            'metadata' => ['like_count' => 0],
                        ],
                    ],
                ];

                if ($onVideoCollected) {
                    $onVideoCollected($videoData, 1, 1);
                }

                return [
                    'external_run_id' => null,
                    'items' => [$videoData],
                ];
            });

        $service = new CollectionService(youtubeService: $mockYt);
        $target = CollectionTarget::create(['keyword' => 'martabak', 'location' => 'Semarang']);
        $run = $service->createRun($target, 'youtube');

        $job = new CollectYouTubeJob($run);
        $job->handle($service);

        $freshRun = $run->fresh();
        $this->assertEquals('success', $freshRun->status);
        $this->assertEquals('completed', $freshRun->phase);
        $this->assertEquals(2, $freshRun->items_found);
        $this->assertEquals(2, $freshRun->items_saved);
        $this->assertEquals(1, $freshRun->items_relevant);
        $this->assertEquals(1, $freshRun->items_irrelevant);

        // Check relevant comment has sentiment
        $relevantOp = Opinion::where('external_id', 'c_rel_1')->first();
        $this->assertNotNull($relevantOp);
        $this->assertEquals('relevant', $relevantOp->relevance_status);
        $this->assertNotNull($relevantOp->sentiment);

        // Check irrelevant comment does NOT have sentiment
        $irrelevantOp = Opinion::where('external_id', 'c_irrel_1')->first();
        $this->assertNotNull($irrelevantOp);
        $this->assertEquals('irrelevant', $irrelevantOp->relevance_status);
        $this->assertNull($irrelevantOp->sentiment);
    }

    public function test_job_failure_updates_run_to_failed(): void
    {
        $target = CollectionTarget::create(['keyword' => 'martabak', 'location' => 'Semarang']);
        $service = app(CollectionService::class);
        $run = $service->createRun($target, 'google_maps');

        $job = new CollectGoogleMapsJob($run);
        $job->failed(new Exception('Apify network connection timed out'));

        $freshRun = $run->fresh();
        $this->assertEquals('failed', $freshRun->status);
        $this->assertEquals('failed', $freshRun->phase);
        $this->assertStringContainsString('Apify network connection timed out', $freshRun->error_message);
        $this->assertNotNull($freshRun->finished_at);
    }

    public function test_feed_and_indicators_only_count_relevant_opinions(): void
    {
        $source = Source::create([
            'source_type' => 'youtube',
            'external_id' => 'v_feed_test',
            'name' => 'Video Martabak',
        ]);

        // 1 relevant
        Opinion::create([
            'source_id' => $source->id,
            'source_type' => 'youtube',
            'external_id' => 'c_feed_rel',
            'content' => 'Martabaknya luar biasa mantap',
            'sentiment' => 'positive',
            'relevance_status' => 'relevant',
            'collected_at' => now(),
        ]);

        // 1 irrelevant
        Opinion::create([
            'source_id' => $source->id,
            'source_type' => 'youtube',
            'external_id' => 'c_feed_irrel',
            'content' => 'Bang kameranya beli di mana bang?',
            'sentiment' => null,
            'relevance_status' => 'irrelevant',
            'collected_at' => now(),
        ]);

        // 1 uncertain
        Opinion::create([
            'source_id' => $source->id,
            'source_type' => 'youtube',
            'external_id' => 'c_feed_uncert',
            'content' => 'Harganya mahal sekarang',
            'sentiment' => null,
            'relevance_status' => 'uncertain',
            'collected_at' => now(),
        ]);

        // Total saved in DB is 3
        $this->assertEquals(3, Opinion::count());

        // Check Dashboard GET: Only relevant opinion is visible
        $response = $this->get(route('dashboard'));
        $response->assertStatus(200);
        $response->assertSee('Martabaknya luar biasa mantap');
        $response->assertDontSee('Bang kameranya beli di mana bang?');
        $response->assertDontSee('Harganya mahal sekarang');

        // Check indicators: Only 1 total opinion counted
        $indicators = app(\App\Services\IndicatorService::class)->getIndicators();
        $this->assertEquals(1, $indicators['total_opinions']);
        $this->assertEquals(1, $indicators['youtube_opinions']);
        $this->assertEquals(1, $indicators['positive_opinions']);
    }
}
