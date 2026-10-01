<?php

namespace Tests\Feature;

use App\Models\CollectionRun;
use App\Models\CollectionTarget;
use App\Models\Opinion;
use App\Models\Source;
use App\Services\IndicatorService;
use App\Services\SentimentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_successfully(): void
    {
        $response = $this->get(route('dashboard'));
        $response->assertStatus(200);
        $response->assertSee('Pemantau Sentimen UMKM');
        $response->assertSee('Mulai Koleksi Opini');
    }

    public function test_sentiment_service_classifies_correctly(): void
    {
        $service = app(SentimentService::class);

        // Positive review with high rating
        $this->assertEquals('positive', $service->analyze('Kopi sangat enak dan tempatnya nyaman sekali', 5));

        // Negative review with low rating
        $this->assertEquals('negative', $service->analyze('Pelayanannya buruk, kopinya kemahalan dan kotor', 1));

        // Neutral text
        $this->assertEquals('neutral', $service->analyze('Kedai kopi buka jam 9 pagi', 3));

        // YouTube without rating (positive word count)
        $this->assertEquals('positive', $service->analyze('Bagus banget videonya, sangat rekomendasi!'));

        // YouTube without rating (negative word count)
        $this->assertEquals('negative', $service->analyze('Videonya jelek dan penjelasannya membingungkan'));
    }

    public function test_indicator_service_returns_accurate_counts(): void
    {
        $indicatorService = app(IndicatorService::class);
        $sentimentService = app(SentimentService::class);

        $sourceGmaps = Source::create([
            'source_type' => 'google_maps',
            'external_id' => 'g1',
            'name' => 'Kedai A',
        ]);

        $sourceYt = Source::create([
            'source_type' => 'youtube',
            'external_id' => 'y1',
            'name' => 'Video B',
        ]);

        Opinion::create([
            'source_id' => $sourceGmaps->id,
            'source_type' => 'google_maps',
            'external_id' => 'rev_g1',
            'content' => 'Kopi mantap dan tempat asik',
            'rating' => 5,
            'collected_at' => now(),
            'sentiment' => 'positive',
        ]);

        Opinion::create([
            'source_id' => $sourceYt->id,
            'source_type' => 'youtube',
            'external_id' => 'com_y1',
            'content' => 'Harga kopi agak mahal dan tempat kotor',
            'rating' => null,
            'collected_at' => now(),
            'sentiment' => 'negative',
            'relevance_status' => 'relevant',
        ]);

        $indicators = $indicatorService->getIndicators();

        $this->assertEquals(2, $indicators['total_opinions']);
        $this->assertEquals(1, $indicators['google_maps_opinions']);
        $this->assertEquals(1, $indicators['youtube_opinions']);
        $this->assertEquals(1, $indicators['positive_opinions']);
        $this->assertEquals(1, $indicators['negative_opinions']);
        $this->assertEquals(0, $indicators['neutral_opinions']);
        $this->assertNotEmpty($indicators['top_keywords']);
    }

    public function test_opinion_feed_filtering_by_source(): void
    {
        $sourceGmaps = Source::create([
            'source_type' => 'google_maps',
            'external_id' => 'g2',
            'name' => 'Cafe Semarang',
        ]);

        $sourceYt = Source::create([
            'source_type' => 'youtube',
            'external_id' => 'y2',
            'name' => 'Vlog Kuliner',
        ]);

        Opinion::create([
            'source_id' => $sourceGmaps->id,
            'source_type' => 'google_maps',
            'external_id' => 'op_g2',
            'content' => 'Opini dari Google Maps khusus',
            'collected_at' => now(),
            'relevance_status' => 'relevant',
        ]);

        Opinion::create([
            'source_id' => $sourceYt->id,
            'source_type' => 'youtube',
            'external_id' => 'op_y2',
            'content' => 'Opini dari YouTube khusus',
            'collected_at' => now(),
            'relevance_status' => 'relevant',
        ]);

        // Filter Google Maps
        $responseGmaps = $this->get(route('dashboard', ['source' => 'google_maps']));
        $responseGmaps->assertStatus(200);
        $responseGmaps->assertSee('Opini dari Google Maps khusus');
        $responseGmaps->assertDontSee('Opini dari YouTube khusus');

        // Filter YouTube
        $responseYt = $this->get(route('dashboard', ['source' => 'youtube']));
        $responseYt->assertStatus(200);
        $responseYt->assertSee('Opini dari YouTube khusus');
        $responseYt->assertDontSee('Opini dari Google Maps khusus');
    }

    public function test_reprocess_sentiment_endpoint(): void
    {
        $source = Source::create([
            'source_type' => 'google_maps',
            'external_id' => 'g3',
            'name' => 'Kopi Enak',
        ]);

        $opinion = Opinion::create([
            'source_id' => $source->id,
            'source_type' => 'google_maps',
            'external_id' => 'op_unproc',
            'content' => 'Kopinya sangat nikmat dan terbaik',
            'rating' => 5,
            'collected_at' => now(),
            'sentiment' => null, // initially null
        ]);

        $this->assertNull($opinion->sentiment);

        $response = $this->post(route('sentiment.reprocess'));
        $response->assertRedirect(route('dashboard'));

        $this->assertEquals('positive', $opinion->fresh()->sentiment);
    }

    public function test_dashboard_form_inputs_have_no_default_values(): void
    {
        $response = $this->get(route('dashboard'));
        $response->assertStatus(200);

        // Verify inputs start with empty values, not hardcoded defaults
        $response->assertSee('name="keyword" id="keyword" required placeholder="Contoh: Kopi, Martabak, Batik, Burger..." value=""', false);
        $response->assertSee('name="location" id="location" placeholder="Contoh: Semarang, Solo, Yogyakarta (opsional)..." value=""', false);
    }

    public function test_dashboard_scopes_to_latest_target_and_hides_past_targets(): void
    {
        $target1 = CollectionTarget::create([
            'keyword' => 'kopi',
            'location' => 'Semarang',
        ]);

        $target2 = CollectionTarget::create([
            'keyword' => 'burger',
            'location' => 'Semarang',
        ]);

        $source = Source::create([
            'source_type' => 'google_maps',
            'external_id' => 'src_test',
            'name' => 'Resto Test',
        ]);

        Opinion::create([
            'collection_target_id' => $target1->id,
            'source_id' => $source->id,
            'source_type' => 'google_maps',
            'external_id' => 'op_kopi_1',
            'content' => 'Review tentang Kopi Target 1',
            'collected_at' => now(),
            'relevance_status' => 'relevant',
        ]);

        Opinion::create([
            'collection_target_id' => $target2->id,
            'source_id' => $source->id,
            'source_type' => 'google_maps',
            'external_id' => 'op_burger_1',
            'content' => 'Review tentang Burger Target 2',
            'collected_at' => now(),
            'relevance_status' => 'relevant',
        ]);

        // 1. By default, only latest target (target2 - burger) is shown; target1 is hidden
        $responseDefault = $this->get(route('dashboard'));
        $responseDefault->assertStatus(200);
        $responseDefault->assertSee('Review tentang Burger Target 2');
        $responseDefault->assertDontSee('Review tentang Kopi Target 1');

        // 2. Can switch to target1 explicitly
        $responseTarget1 = $this->get(route('dashboard', ['target_id' => $target1->id]));
        $responseTarget1->assertStatus(200);
        $responseTarget1->assertSee('Review tentang Kopi Target 1');
        $responseTarget1->assertDontSee('Review tentang Burger Target 2');

        // 3. Can view all targets with target_id=all
        $responseAll = $this->get(route('dashboard', ['target_id' => 'all']));
        $responseAll->assertStatus(200);
        $responseAll->assertSee('Review tentang Kopi Target 1');
        $responseAll->assertSee('Review tentang Burger Target 2');
    }

    public function test_dashboard_displays_explored_sources_with_links_and_metrics(): void
    {
        $target = CollectionTarget::create([
            'keyword' => 'latte art',
            'location' => 'Semarang',
        ]);

        $run = CollectionRun::create([
            'collection_target_id' => $target->id,
            'source_type' => 'youtube',
            'status' => 'success',
            'phase' => 'completed',
            'items_found' => 20,
            'items_saved' => 20,
            'items_relevant' => 1,
            'metadata' => [
                'sources' => [
                    [
                        'source_type' => 'youtube',
                        'name' => 'Tutorial Belajar Latte Art Semarang',
                        'url' => 'https://www.youtube.com/watch?v=test_latte_123',
                        'external_id' => 'test_latte_123',
                        'channel_name' => 'Barista Semarang',
                        'items_found' => 20,
                        'items_saved' => 20,
                        'items_relevant' => 1,
                    ],
                    [
                        'source_type' => 'youtube',
                        'name' => 'Video Latte Art Sepi',
                        'url' => 'https://www.youtube.com/watch?v=test_latte_empty',
                        'external_id' => 'test_latte_empty',
                        'channel_name' => 'Vlogger Baru',
                        'items_found' => 0,
                        'items_saved' => 0,
                        'items_relevant' => 0,
                    ],
                ],
            ],
        ]);

        $source = Source::create([
            'source_type' => 'youtube',
            'external_id' => 'test_latte_123',
            'name' => 'Tutorial Belajar Latte Art Semarang',
            'url' => 'https://www.youtube.com/watch?v=test_latte_123',
            'metadata' => ['channel_name' => 'Barista Semarang'],
        ]);

        Opinion::create([
            'collection_target_id' => $target->id,
            'source_id' => $source->id,
            'source_type' => 'youtube',
            'external_id' => 'c1',
            'content' => 'Latte art di kafe ini sangat bagus dan recommended!',
            'author_name' => 'KopiLover',
            'collected_at' => now(),
            'sentiment' => 'positive',
            'relevance_status' => 'relevant',
        ]);

        $response = $this->get(route('dashboard'));
        $response->assertStatus(200);

        // Explored Sources Section
        $response->assertSee('Sumber & Konten Terpantau', false);
        $response->assertSee('Tutorial Belajar Latte Art Semarang');
        $response->assertSee('https://www.youtube.com/watch?v=test_latte_123');
        $response->assertSee('Barista Semarang');
        $response->assertSee('Video Latte Art Sepi');
        $response->assertSee('0 komentar (konten tanpa ulasan/sepi)');

        // Opinion Card Origin Attribution
        $response->assertSee('Video:');
        $response->assertSee('Latte art di kafe ini sangat bagus dan recommended!');

        // Status endpoint verification
        $statusResponse = $this->get(route('collection-runs.status', ['ids' => [$run->id]]));
        $statusResponse->assertStatus(200);
        $statusData = $statusResponse->json();
        $this->assertNotEmpty($statusData['runs'][0]['sources']);
        $this->assertEquals('Tutorial Belajar Latte Art Semarang', $statusData['runs'][0]['sources'][0]['name']);
    }
}
