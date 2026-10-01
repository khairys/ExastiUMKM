<?php

namespace Tests\Unit;

use App\Models\Opinion;
use App\Models\Source;
use App\Services\RelevanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelevanceServiceTest extends TestCase
{
    use RefreshDatabase;

    protected RelevanceService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(RelevanceService::class);
    }

    public function test_direct_product_keyword_match_is_classified_as_relevant(): void
    {
        $result = $this->service->classify(
            content: 'Martabak ABC enak banget, toppingnya melimpah!',
            keyword: 'martabak',
            location: 'Semarang',
            videoTitle: 'Review Kuliner Semarang'
        );

        $this->assertEquals('relevant', $result['status']);
        $this->assertEquals('keyword_match', $result['reason']);
        $this->assertGreaterThanOrEqual(3, $result['score']);
        $this->assertEquals('rule_based', $result['method']);
    }

    public function test_creator_discussion_is_classified_as_irrelevant(): void
    {
        $result = $this->service->classify(
            content: 'Bang kameranya pakai apa? Gambarnya jernih banget.',
            keyword: 'martabak',
            location: 'Semarang',
            videoTitle: 'Review Kuliner Semarang'
        );

        $this->assertEquals('irrelevant', $result['status']);
        $this->assertEquals('creator_only', $result['reason']);
        $this->assertLessThanOrEqual(0, $result['score']);
    }

    public function test_video_editing_discussion_is_classified_as_irrelevant(): void
    {
        $result = $this->service->classify(
            content: 'Bang editingnya bagus dan rapi.',
            keyword: 'martabak',
            location: 'Semarang',
            videoTitle: 'Review Kuliner Semarang'
        );

        $this->assertEquals('irrelevant', $result['status']);
        $this->assertContains($result['reason'], ['video_only', 'creator_only']);
        $this->assertLessThanOrEqual(0, $result['score']);
    }

    public function test_generic_internet_chatter_is_classified_as_irrelevant(): void
    {
        $result = $this->service->classify(
            content: 'Wkwkwk bagian belakang lucu banget hadir bang.',
            keyword: 'martabak',
            location: 'Semarang',
            videoTitle: 'Review Kuliner Semarang'
        );

        $this->assertEquals('irrelevant', $result['status']);
        $this->assertContains($result['reason'], ['generic_comment', 'video_only']);
        $this->assertLessThanOrEqual(0, $result['score']);
    }

    public function test_ambiguous_attribute_without_keyword_is_classified_as_uncertain(): void
    {
        $result = $this->service->classify(
            content: 'Harganya mahal sekarang.',
            keyword: 'martabak',
            location: 'Semarang',
            videoTitle: 'Review Kuliner Semarang'
        );

        $this->assertEquals('uncertain', $result['status']);
        $this->assertContains($result['reason'], ['attribute_match', 'ambiguous']);
        $this->assertGreaterThanOrEqual(1, $result['score']);
        $this->assertLessThan(3, $result['score']);
    }

    public function test_negative_product_comment_with_keyword_is_classified_as_relevant(): void
    {
        $result = $this->service->classify(
            content: 'Martabak ABC mahal banget dan pelayanannya kotor kecewa.',
            keyword: 'martabak',
            location: 'Semarang',
            videoTitle: 'Review Kuliner Semarang'
        );

        $this->assertEquals('relevant', $result['status']);
        $this->assertEquals('keyword_match', $result['reason']);
        $this->assertGreaterThanOrEqual(3, $result['score']);
    }

    public function test_reprocessing_relevance_for_opinions(): void
    {
        $source = Source::create([
            'source_type' => 'youtube',
            'external_id' => 'v_test_1',
            'name' => 'Kuliner Martabak',
        ]);

        $op1 = Opinion::create([
            'source_id' => $source->id,
            'source_type' => 'youtube',
            'external_id' => 'c_test_1',
            'content' => 'Martabak manis ini paling lezat!',
            'relevance_status' => 'pending',
            'collected_at' => now(),
            'metadata' => ['target_keyword' => 'martabak'],
        ]);

        $op2 = Opinion::create([
            'source_id' => $source->id,
            'source_type' => 'youtube',
            'external_id' => 'c_test_2',
            'content' => 'Bang kameranya beli dimana?',
            'relevance_status' => 'pending',
            'collected_at' => now(),
            'metadata' => ['target_keyword' => 'martabak'],
        ]);

        $processed = $this->service->reprocessOpinions();

        $this->assertEquals(2, $processed);
        $this->assertEquals('relevant', $op1->fresh()->relevance_status);
        $this->assertEquals('irrelevant', $op2->fresh()->relevance_status);
    }
}
