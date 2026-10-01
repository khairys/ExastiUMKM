<?php

namespace App\Services;

use App\Jobs\CollectGoogleMapsJob;
use App\Jobs\CollectYouTubeJob;
use App\Models\CollectionRun;
use App\Models\CollectionTarget;
use App\Models\Opinion;
use App\Models\Source;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class CollectionService
{
    protected GoogleMapsService $googleMapsService;
    protected YouTubeService $youtubeService;
    protected RelevanceService $relevanceService;
    protected SentimentService $sentimentService;

    public function __construct(
        ?GoogleMapsService $googleMapsService = null,
        ?YouTubeService $youtubeService = null,
        ?RelevanceService $relevanceService = null,
        ?SentimentService $sentimentService = null
    ) {
        $this->googleMapsService = $googleMapsService ?: app(GoogleMapsService::class);
        $this->youtubeService = $youtubeService ?: app(YouTubeService::class);
        $this->relevanceService = $relevanceService ?: app(RelevanceService::class);
        $this->sentimentService = $sentimentService ?: app(SentimentService::class);
    }

    /**
     * Atomically find existing active run or create a new one.
     *
     * @param CollectionTarget $target
     * @param string $sourceType
     * @return array{0: CollectionRun, 1: bool} Tuple of [$run, $wasCreated]
     * @throws Exception
     */
    public function findOrCreateRun(CollectionTarget $target, string $sourceType): array
    {
        if (!in_array($sourceType, ['google_maps', 'youtube'], true)) {
            throw new Exception("Source type tidak valid: {$sourceType}");
        }

        $lockKey = "collection-run:{$target->id}:{$sourceType}";
        $lock = Cache::lock($lockKey, 10);

        try {
            return $lock->block(5, function () use ($target, $sourceType) {
                return $this->performFindOrCreateRun($target, $sourceType);
            });
        } catch (LockTimeoutException) {
            return $this->performFindOrCreateRun($target, $sourceType);
        }
    }

    /**
     * Check for active run and create if not found.
     *
     * @param CollectionTarget $target
     * @param string $sourceType
     * @return array{0: CollectionRun, 1: bool}
     */
    protected function performFindOrCreateRun(CollectionTarget $target, string $sourceType): array
    {
        // Active run protection: prevent multiple active runs for same target & source
        $activeRun = CollectionRun::where('collection_target_id', $target->id)
            ->where('source_type', $sourceType)
            ->whereIn('status', ['pending', 'running'])
            ->first();

        if ($activeRun) {
            return [$activeRun, false];
        }

        $newRun = CollectionRun::create([
            'collection_target_id' => $target->id,
            'source_type' => $sourceType,
            'status' => 'pending',
            'phase' => 'queued',
            'progress_current' => 0,
            'progress_total' => null,
            'items_found' => 0,
            'items_saved' => 0,
            'items_duplicate' => 0,
            'items_relevant' => 0,
            'items_irrelevant' => 0,
            'items_uncertain' => 0,
            'started_at' => null,
            'finished_at' => null,
        ]);

        return [$newRun, true];
    }

    /**
     * Create a pending collection run or return existing active run (RF-10.2 & Active Run Protection).
     *
     * @param CollectionTarget $target
     * @param string $sourceType
     * @return CollectionRun
     * @throws Exception
     */
    public function createRun(CollectionTarget $target, string $sourceType): CollectionRun
    {
        [$run] = $this->findOrCreateRun($target, $sourceType);
        return $run;
    }

    /**
     * Create collection run and dispatch to queue worker without waiting (RF-10.1 & RF-10.2).
     *
     * @param CollectionTarget $target
     * @param string $sourceType
     * @param array $options
     * @return CollectionRun
     */
    public function queueRun(CollectionTarget $target, string $sourceType, array $options = []): CollectionRun
    {
        [$run, $wasCreated] = $this->findOrCreateRun($target, $sourceType);

        // Only dispatch if the run was newly created and pending in queue
        if ($wasCreated && $run->status === 'pending' && $run->phase === 'queued') {
            if ($sourceType === 'google_maps') {
                CollectGoogleMapsJob::dispatch($run, $options);
            } else {
                CollectYouTubeJob::dispatch($run, $options);
            }
        }

        return $run;
    }

    /**
     * Execute collection run (invoked by queue worker or synchronous test execution).
     *
     * @param CollectionRun $run
     * @param array $options
     * @return CollectionRun
     * @throws Throwable
     */
    public function executeRun(CollectionRun $run, array $options = []): CollectionRun
    {
        $target = $run->target;
        $sourceType = $run->source_type;

        $run->update([
            'status' => 'running',
            'phase' => 'collecting',
            'started_at' => now(),
            'error_message' => null,
        ]);

        $maxItems = $options['max_items'] ?? null;
        $maxOpinions = $options['max_opinions'] ?? config('collection.defaults.max_opinions', 5);

        try {
            if ($sourceType === 'google_maps') {
                $this->executeGoogleMapsRun(
                    $run,
                    $target,
                    $maxItems ? (int) $maxItems : (int) config('collection.defaults.max_items', 2),
                    $maxOpinions
                );
            } else {
                $this->executeYouTubeRun(
                    $run,
                    $target,
                    $maxItems ? (int) $maxItems : (int) config('collection.youtube.max_selected_videos', 12),
                    $maxOpinions
                );
            }

            $run->update([
                'status' => 'success',
                'phase' => 'completed',
                'finished_at' => now(),
            ]);

            return $run->fresh();

        } catch (Throwable $e) {
            Log::error("Collection run #{$run->id} failed: {$e->getMessage()}");

            // Update intermediate error state; final failure is handled if queue exhausts retries
            $run->update([
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Execute Google Maps collection pipeline.
     */
    protected function executeGoogleMapsRun(
        CollectionRun $run,
        CollectionTarget $target,
        int $maxItems,
        int $maxOpinions
    ): void {
        $collectionResult = $this->googleMapsService->collect(
            keyword: $target->keyword,
            location: $target->location,
            maxPlaces: $maxItems,
            maxReviews: $maxOpinions,
            onRunStarted: function (string $runId) use ($run) {
                $run->update(['external_run_id' => $runId]);
            }
        );

        if (!empty($collectionResult['external_run_id']) && !$run->external_run_id) {
            $run->update(['external_run_id' => $collectionResult['external_run_id']]);
        }

        $run->update(['phase' => 'persisting']);

        $itemsFound = 0;
        $itemsSaved = 0;
        $itemsDuplicate = 0;
        $itemsRelevant = 0;
        $sourcesExplored = [];

        foreach ($collectionResult['items'] as $place) {
            $placeSaved = 0;
            $placeSource = null;

            DB::transaction(function () use (
                $place,
                $target,
                &$itemsFound,
                &$itemsSaved,
                &$itemsDuplicate,
                &$itemsRelevant,
                &$placeSaved,
                &$placeSource
            ) {
                $placeSource = Source::updateOrCreate(
                    [
                        'source_type' => 'google_maps',
                        'external_id' => (string) $place['external_id'],
                    ],
                    [
                        'name' => $place['name'],
                        'url' => $place['url'] ?? null,
                        'metadata' => $place['metadata'] ?? null,
                    ]
                );

                $reviews = $place['reviews'] ?? [];
                foreach ($reviews as $rev) {
                    $itemsFound++;
                    $externalId = (string) $rev['external_id'];

                    $existing = Opinion::where('source_type', 'google_maps')
                        ->where('external_id', $externalId)
                        ->first();

                    if ($existing) {
                        $itemsDuplicate++;
                        continue;
                    }

                    $publishedAt = null;
                    if (!empty($rev['published_at'])) {
                        try {
                            $publishedAt = Carbon::parse($rev['published_at']);
                        } catch (\Throwable $e) {
                            $publishedAt = null;
                        }
                    }

                    // Google Maps opinions are inherently relevant (source_native)
                    $sentiment = $this->sentimentService->analyze($rev['content'], $rev['rating'] ?? null);

                    Opinion::create([
                        'collection_target_id' => $target->id,
                        'source_id' => $placeSource->id,
                        'source_type' => 'google_maps',
                        'external_id' => $externalId,
                        'source_parent_id' => (string) ($rev['source_parent_id'] ?? $placeSource->external_id),
                        'author_name' => $rev['author_name'] ?? null,
                        'content' => $rev['content'],
                        'rating' => $rev['rating'] ?? null,
                        'published_at' => $publishedAt,
                        'collected_at' => now(),
                        'sentiment' => $sentiment,
                        'relevance_status' => 'relevant',
                        'relevance_score' => 5,
                        'relevance_method' => 'source_native',
                        'relevance_reason' => 'google_maps_review',
                        'metadata' => array_merge($rev['metadata'] ?? [], [
                            'target_keyword' => $target->keyword,
                            'target_location' => $target->location,
                        ]),
                    ]);

                    $itemsSaved++;
                    $itemsRelevant++;
                    $placeSaved++;
                }
            });

            $sourcesExplored[] = [
                'source_id' => $placeSource?->id,
                'source_type' => 'google_maps',
                'name' => $place['name'],
                'url' => $place['url'] ?? null,
                'external_id' => (string) $place['external_id'],
                'items_found' => count($place['reviews'] ?? []),
                'items_saved' => $placeSaved,
                'items_relevant' => $placeSaved,
                'rating' => $place['metadata']['rating'] ?? null,
                'address' => $place['metadata']['address'] ?? null,
            ];
        }

        $run->update([
            'items_found' => $itemsFound,
            'items_saved' => $itemsSaved,
            'items_duplicate' => $itemsDuplicate,
            'items_relevant' => $itemsRelevant,
            'items_irrelevant' => 0,
            'items_uncertain' => 0,
            'metadata' => array_merge($run->metadata ?? [], [
                'sources' => $sourcesExplored,
            ]),
        ]);
    }

    /**
     * Execute YouTube collection pipeline with progressive persistence and relevance classification.
     */
    protected function executeYouTubeRun(
        CollectionRun $run,
        CollectionTarget $target,
        int $maxItems,
        int $maxOpinions
    ): void {
        $counters = [
            'found' => 0,
            'saved' => 0,
            'duplicate' => 0,
            'relevant' => 0,
            'irrelevant' => 0,
            'uncertain' => 0,
        ];
        $sourcesExplored = [];

        $processVideo = function (array $video, int $currentIndex, int $totalVideos) use (
            $run,
            $target,
            &$counters,
            &$sourcesExplored
        ) {
            $run->update([
                'phase' => 'persisting',
                'progress_current' => $currentIndex,
                'progress_total' => $totalVideos,
            ]);

            $videoSaved = 0;
            $videoRelevant = 0;
            $videoSource = null;

            DB::transaction(function () use ($video, $target, &$counters, &$videoSaved, &$videoRelevant, &$videoSource) {
                $videoSource = Source::updateOrCreate(
                    [
                        'source_type' => 'youtube',
                        'external_id' => (string) $video['external_id'],
                    ],
                    [
                        'name' => $video['name'],
                        'url' => $video['url'] ?? null,
                        'metadata' => $video['metadata'] ?? null,
                    ]
                );

                $comments = $video['comments'] ?? [];
                foreach ($comments as $comData) {
                    $counters['found']++;
                    $externalId = (string) $comData['external_id'];

                    $existing = Opinion::where('source_type', 'youtube')
                        ->where('external_id', $externalId)
                        ->first();

                    if ($existing) {
                        $counters['duplicate']++;
                        continue;
                    }

                    // Relevance Classification before Sentiment Analysis
                    $rel = $this->relevanceService->classify(
                        content: $comData['content'],
                        keyword: $target->keyword,
                        location: $target->location,
                        videoTitle: $video['name'],
                        videoDescription: $video['metadata']['description'] ?? null
                    );

                    $sentiment = null;
                    if ($rel['status'] === 'relevant') {
                        $counters['relevant']++;
                        $videoRelevant++;
                        $sentiment = $this->sentimentService->analyze($comData['content'], null);
                    } elseif ($rel['status'] === 'uncertain') {
                        $counters['uncertain']++;
                    } else {
                        $counters['irrelevant']++;
                    }

                    $publishedAt = null;
                    if (!empty($comData['published_at'])) {
                        try {
                            $publishedAt = Carbon::parse($comData['published_at']);
                        } catch (\Throwable $e) {
                            $publishedAt = null;
                        }
                    }

                    Opinion::create([
                        'collection_target_id' => $target->id,
                        'source_id' => $videoSource->id,
                        'source_type' => 'youtube',
                        'external_id' => $externalId,
                        'source_parent_id' => (string) ($comData['source_parent_id'] ?? $videoSource->external_id),
                        'author_name' => $comData['author_name'] ?? null,
                        'content' => $comData['content'],
                        'rating' => null,
                        'published_at' => $publishedAt,
                        'collected_at' => now(),
                        'sentiment' => $sentiment,
                        'relevance_status' => $rel['status'],
                        'relevance_score' => $rel['score'],
                        'relevance_method' => $rel['method'],
                        'relevance_reason' => $rel['reason'],
                        'metadata' => array_merge($comData['metadata'] ?? [], [
                            'target_keyword' => $target->keyword,
                            'target_location' => $target->location,
                        ]),
                    ]);

                    $counters['saved']++;
                    $videoSaved++;
                }
            });

            $sourcesExplored[] = [
                'source_id' => $videoSource?->id,
                'source_type' => 'youtube',
                'name' => $video['name'],
                'url' => $video['url'] ?? null,
                'external_id' => (string) $video['external_id'],
                'items_found' => count($video['comments'] ?? []),
                'items_saved' => $videoSaved,
                'items_relevant' => $videoRelevant,
                'channel_name' => $video['metadata']['channel_name'] ?? null,
                'published_at' => $video['metadata']['published_at'] ?? null,
                'view_count' => $video['metadata']['view_count'] ?? null,
                'comment_count' => $video['metadata']['comment_count'] ?? null,
                'candidate_score' => $video['candidate_score'] ?? ($video['metadata']['candidate_score'] ?? null),
            ];

            // Update run counters and explored sources progressively per video
            $run->update([
                'items_found' => $counters['found'],
                'items_saved' => $counters['saved'],
                'items_duplicate' => $counters['duplicate'],
                'items_relevant' => $counters['relevant'],
                'items_irrelevant' => $counters['irrelevant'],
                'items_uncertain' => $counters['uncertain'],
                'phase' => ($currentIndex < $totalVideos) ? 'collecting' : 'persisting',
                'metadata' => array_merge($run->metadata ?? [], [
                    'sources' => $sourcesExplored,
                ]),
            ]);
        };

        $result = $this->youtubeService->collect(
            keyword: $target->keyword,
            location: $target->location,
            maxVideos: $maxItems,
            maxCommentsPerVideo: $maxOpinions,
            onVideoCollected: $processVideo
        );

        // Fallback for mocks/tests that return items array without triggering onVideoCollected callback
        if ($counters['found'] === 0 && !empty($result['items'])) {
            $total = count($result['items']);
            foreach ($result['items'] as $idx => $video) {
                $processVideo($video, $idx + 1, $total);
            }
        }

        $totalSelected = $result['total_videos'] ?? count($sourcesExplored);

        $run->update([
            'items_found' => $counters['found'],
            'items_saved' => $counters['saved'],
            'items_duplicate' => $counters['duplicate'],
            'items_relevant' => $counters['relevant'],
            'items_irrelevant' => $counters['irrelevant'],
            'items_uncertain' => $counters['uncertain'],
            'progress_current' => $totalSelected,
            'progress_total' => $totalSelected,
            'metadata' => array_merge($run->metadata ?? [], [
                'sources' => $sourcesExplored,
                'candidates_found' => $result['candidates_found'] ?? null,
                'candidates_selected' => $result['candidates_selected'] ?? $totalSelected,
            ]),
        ]);
    }

    /**
     * Backward-compatible synchronous execute helper.
     *
     * @param CollectionTarget $target
     * @param string $sourceType
     * @param array $options
     * @return CollectionRun
     * @throws Throwable
     */
    public function execute(CollectionTarget $target, string $sourceType, array $options = []): CollectionRun
    {
        $run = $this->createRun($target, $sourceType);
        try {
            return $this->executeRun($run, $options);
        } catch (\Throwable $e) {
            $run->update([
                'status' => 'failed',
                'phase' => 'failed',
                'finished_at' => now(),
                'error_message' => $e->getMessage(),
            ]);
            return $run->fresh();
        }
    }
}
