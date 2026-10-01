<?php

namespace Tests\Unit;

use App\Services\YouTubeService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class YouTubeCandidateSelectionTest extends TestCase
{
    protected YouTubeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new YouTubeService('test_api_key');
    }

    public function test_duration_parsing_to_seconds(): void
    {
        $this->assertEquals(253, $this->service->parseDurationToSeconds('PT4M13S'));
        $this->assertEquals(45, $this->service->parseDurationToSeconds('PT45S'));
        $this->assertEquals(3730, $this->service->parseDurationToSeconds('PT1H2M10S'));
        $this->assertEquals(0, $this->service->parseDurationToSeconds(null));
        $this->assertEquals(0, $this->service->parseDurationToSeconds('invalid'));
    }

    public function test_score_video_candidate_applies_positive_and_negative_rules(): void
    {
        // 1. Ideal long video with keyword, location, high comments & views
        $idealVideo = [
            'name' => 'Kuliner Latte Art Terbaik di Semarang',
            'metadata' => [
                'description' => 'Mencoba kopi latte enak di Kota Semarang',
                'comment_count' => 60,
                'view_count' => 15000,
                'duration_seconds' => 300, // 5 mins >= 4 mins
                'is_shorts' => false,
            ],
        ];

        // Calculation:
        // +5 (keyword "latte" in title)
        // +3 (location "Semarang" in title/desc)
        // +5 (commentCount > 0)
        // +3 (commentCount >= 10)
        // +2 (commentCount >= 50)
        // +2 (viewCount >= 1000)
        // +1 (duration >= 240s)
        // = 21
        $scoreIdeal = $this->service->scoreVideoCandidate($idealVideo, 'latte', 'Semarang');
        $this->assertEquals(21, $scoreIdeal);

        // 2. Video with 0 comments and no keyword in title
        $poorVideo = [
            'name' => 'Vlog Jalan-Jalan Pagi Hari',
            'metadata' => [
                'description' => 'Keliling kota',
                'comment_count' => 0,
                'view_count' => 50,
                'duration_seconds' => 120,
                'is_shorts' => false,
            ],
        ];

        // Calculation:
        // -2 (keyword not in title)
        // 0 (no location)
        // -2 (commentCount == 0)
        // = -4
        $scorePoor = $this->service->scoreVideoCandidate($poorVideo, 'latte', 'Semarang');
        $this->assertEquals(-4, $scorePoor);

        // 3. Shorts penalty applied
        $shortsVideo = [
            'name' => 'Latte Art Keren #shorts',
            'metadata' => [
                'description' => 'Latte #shorts',
                'comment_count' => 5,
                'view_count' => 500,
                'duration_seconds' => 30,
                'is_shorts' => true,
            ],
        ];

        // Calculation:
        // +5 (keyword in title)
        // 0 (no location)
        // +5 (commentCount > 0)
        // -3 (is_shorts)
        // = 7
        $scoreShorts = $this->service->scoreVideoCandidate($shortsVideo, 'latte', 'Semarang');
        $this->assertEquals(7, $scoreShorts);
    }

    public function test_select_candidate_videos_filters_out_zero_comments(): void
    {
        $candidates = [
            [
                'external_id' => 'v1',
                'name' => 'Latte Art Semarang Mantap',
                'metadata' => [
                    'comment_count' => 0, // Should be skipped!
                    'view_count' => 100,
                    'duration_seconds' => 300,
                    'is_shorts' => false,
                ],
            ],
            [
                'external_id' => 'v2',
                'name' => 'Latte Art Semarang dengan Komentar',
                'metadata' => [
                    'comment_count' => 15, // Has comments
                    'view_count' => 2000,
                    'duration_seconds' => 300,
                    'is_shorts' => false,
                ],
            ],
            [
                'external_id' => 'v3',
                'name' => 'Latte Art Komentar Disabled',
                'metadata' => [
                    'comment_count' => null, // Disabled comments -> Should be skipped!
                    'view_count' => 500,
                    'duration_seconds' => 180,
                    'is_shorts' => false,
                ],
            ],
        ];

        $selected = $this->service->selectCandidateVideos($candidates, 'latte', 'Semarang', maxSelected: 10, minCommentCount: 1);

        $this->assertCount(1, $selected);
        $this->assertEquals('v2', $selected[0]['external_id']);
    }

    public function test_select_candidate_videos_orders_by_score_descending(): void
    {
        $candidates = [
            [
                'external_id' => 'low_score',
                'name' => 'Minuman Kopi Biasa', // no keyword in title (-2)
                'metadata' => [
                    'comment_count' => 2, // +5
                    'view_count' => 100,
                    'duration_seconds' => 100,
                    'is_shorts' => false,
                ],
            ],
            [
                'external_id' => 'high_score',
                'name' => 'Latte Art Semarang Juara', // keyword (+5), location (+3)
                'metadata' => [
                    'comment_count' => 55, // +5 +3 +2
                    'view_count' => 15000, // +2
                    'duration_seconds' => 300, // +1
                    'is_shorts' => false,
                ],
            ],
            [
                'external_id' => 'mid_score',
                'name' => 'Latte Art Rumahan', // keyword (+5)
                'metadata' => [
                    'comment_count' => 5, // +5
                    'view_count' => 500,
                    'duration_seconds' => 180,
                    'is_shorts' => false,
                ],
            ],
        ];

        $selected = $this->service->selectCandidateVideos($candidates, 'latte', 'Semarang', maxSelected: 2);

        $this->assertCount(2, $selected);
        $this->assertEquals('high_score', $selected[0]['external_id']);
        $this->assertEquals('mid_score', $selected[1]['external_id']);
    }

    public function test_shorts_with_high_engagement_can_still_be_selected(): void
    {
        $candidates = [
            [
                'external_id' => 'viral_short',
                'name' => 'Latte Art Challenge #shorts',
                'metadata' => [
                    'comment_count' => 120, // +5 +3 +2
                    'view_count' => 250000, // +2
                    'duration_seconds' => 45,
                    'is_shorts' => true, // -3
                ],
            ],
            [
                'external_id' => 'regular_low',
                'name' => 'Latte Santai',
                'metadata' => [
                    'comment_count' => 1, // +5
                    'view_count' => 100,
                    'duration_seconds' => 180,
                    'is_shorts' => false,
                ],
            ],
        ];

        $selected = $this->service->selectCandidateVideos($candidates, 'latte', null, maxSelected: 1);

        $this->assertCount(1, $selected);
        $this->assertEquals('viral_short', $selected[0]['external_id']);
    }

    public function test_enrich_videos_with_details_via_http_fake(): void
    {
        Http::fake([
            'https://www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [
                    [
                        'id' => 'v_batch_1',
                        'snippet' => [
                            'title' => 'Enriched Latte Video',
                            'description' => 'Enriched description',
                            'channelTitle' => 'Channel A',
                            'publishedAt' => '2026-09-01T00:00:00Z',
                        ],
                        'statistics' => [
                            'viewCount' => '4500',
                            'likeCount' => '210',
                            'commentCount' => '18',
                        ],
                        'contentDetails' => [
                            'duration' => 'PT5M30S',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $rawVideos = [
            [
                'external_id' => 'v_batch_1',
                'name' => 'Raw Title',
                'metadata' => [],
            ],
        ];

        $enriched = $this->service->enrichVideosWithDetails($rawVideos);

        $this->assertCount(1, $enriched);
        $this->assertEquals('Enriched Latte Video', $enriched[0]['name']);
        $this->assertEquals(18, $enriched[0]['metadata']['comment_count']);
        $this->assertEquals(4500, $enriched[0]['metadata']['view_count']);
        $this->assertEquals(330, $enriched[0]['metadata']['duration_seconds']);
        $this->assertFalse($enriched[0]['metadata']['is_shorts']);
    }

    public function test_full_collect_pipeline_filters_zero_comments_and_runs_progressively(): void
    {
        Http::fake([
            // 1. search.list
            'https://www.googleapis.com/youtube/v3/search*' => Http::response([
                'items' => [
                    [
                        'id' => ['videoId' => 'v_with_comments'],
                        'snippet' => ['title' => 'Latte Art Semarang Terbaik'],
                    ],
                    [
                        'id' => ['videoId' => 'v_zero_comments'],
                        'snippet' => ['title' => 'Short Sepi #shorts'],
                    ],
                ],
            ], 200),

            // 2. videos.list (batch)
            'https://www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [
                    [
                        'id' => 'v_with_comments',
                        'snippet' => [
                            'title' => 'Latte Art Semarang Terbaik',
                            'description' => 'Kopi di Semarang',
                            'channelTitle' => 'Barista Cafe',
                        ],
                        'statistics' => [
                            'viewCount' => '3000',
                            'commentCount' => '5',
                        ],
                        'contentDetails' => [
                            'duration' => 'PT6M',
                        ],
                    ],
                    [
                        'id' => 'v_zero_comments',
                        'snippet' => [
                            'title' => 'Short Sepi #shorts',
                            'description' => '',
                        ],
                        'statistics' => [
                            'viewCount' => '100',
                            'commentCount' => '0', // Zero comments!
                        ],
                        'contentDetails' => [
                            'duration' => 'PT20S',
                        ],
                    ],
                ],
            ], 200),

            // 3. commentThreads.list (only called for v_with_comments!)
            'https://www.googleapis.com/youtube/v3/commentThreads*' => Http::response([
                'items' => [
                    [
                        'id' => 'c1',
                        'snippet' => [
                            'topLevelComment' => [
                                'snippet' => [
                                    'authorDisplayName' => 'User1',
                                    'textDisplay' => 'Enak sekali kopinya!',
                                    'publishedAt' => '2026-09-20T12:00:00Z',
                                    'likeCount' => 3,
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $collectedVideos = [];
        $result = $this->service->collect(
            keyword: 'latte',
            location: 'Semarang',
            maxVideos: 10,
            maxCommentsPerVideo: 5,
            onVideoCollected: function ($video, $idx, $total) use (&$collectedVideos) {
                $collectedVideos[] = $video;
            }
        );

        // Only 1 video had comments (> 0), v_zero_comments was skipped!
        $this->assertEquals(2, $result['candidates_found']);
        $this->assertEquals(1, $result['candidates_selected']);
        $this->assertCount(1, $collectedVideos);
        $this->assertEquals('v_with_comments', $collectedVideos[0]['external_id']);
        $this->assertCount(1, $collectedVideos[0]['comments']);
        $this->assertEquals('Enak sekali kopinya!', $collectedVideos[0]['comments'][0]['content']);
    }
}
