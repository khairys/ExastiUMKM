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
}
