<?php

namespace App\Services;

use App\Models\CollectionRun;
use App\Models\CollectionTarget;
use App\Models\Opinion;
use App\Models\Source;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CollectionService
{
    protected GoogleMapsService $googleMapsService;
    protected YouTubeService $youtubeService;

    public function __construct(
        ?GoogleMapsService $googleMapsService = null,
        ?YouTubeService $youtubeService = null
    ) {
        $this->googleMapsService = $googleMapsService ?: app(GoogleMapsService::class);
        $this->youtubeService = $youtubeService ?: app(YouTubeService::class);
    }

    /**
     * Execute collection for a specific target and source type
     *
     * @param CollectionTarget $target
     * @param string $sourceType 'google_maps' | 'youtube'
     * @param array $options ['max_items' => int, 'max_opinions' => int]
     * @return CollectionRun
     */
    public function execute(CollectionTarget $target, string $sourceType, array $options = []): CollectionRun
    {
        if (!in_array($sourceType, ['google_maps', 'youtube'])) {
            throw new Exception("Source type tidak valid: {$sourceType}");
        }

        // 1. Create collection run with pending status
        $run = CollectionRun::create([
            'collection_target_id' => $target->id,
            'source_type' => $sourceType,
            'status' => 'pending',
            'started_at' => now(),
            'items_found' => 0,
            'items_saved' => 0,
            'items_duplicate' => 0,
        ]);

        // 2. Mark as running
        $run->update(['status' => 'running']);

        $maxItems = $options['max_items'] ?? 3;
        $maxOpinions = $options['max_opinions'] ?? 10;

        try {
            if ($sourceType === 'google_maps') {
                $collectionResult = $this->googleMapsService->collect(
                    keyword: $target->keyword,
                    location: $target->location,
                    maxPlaces: $maxItems,
                    maxReviews: $maxOpinions,
                    onRunStarted: function (string $runId) use ($run) {
                        $run->update(['external_run_id' => $runId]);
                    }
                );
            } else {
                $collectionResult = $this->youtubeService->collect(
                    keyword: $target->keyword,
                    location: $target->location,
                    maxVideos: $maxItems,
                    maxCommentsPerVideo: $maxOpinions
                );
            }

            if (!empty($collectionResult['external_run_id']) && !$run->external_run_id) {
                $run->update(['external_run_id' => $collectionResult['external_run_id']]);
            }

            // 3. Process normalization and deduplication
            $itemsFound = 0;
            $itemsSaved = 0;
            $itemsDuplicate = 0;

            DB::transaction(function () use (
                $sourceType,
                $collectionResult,
                &$itemsFound,
                &$itemsSaved,
                &$itemsDuplicate
            ) {
                foreach ($collectionResult['items'] as $sourceData) {
                    $source = Source::updateOrCreate(
                        [
                            'source_type' => $sourceType,
                            'external_id' => (string)$sourceData['external_id'],
                        ],
                        [
                            'name' => $sourceData['name'],
                            'url' => $sourceData['url'] ?? null,
                            'metadata' => $sourceData['metadata'] ?? null,
                        ]
                    );

                    $opinions = $sourceData['reviews'] ?? $sourceData['comments'] ?? [];
                    foreach ($opinions as $opData) {
                        $itemsFound++;

                        $externalId = (string)$opData['external_id'];
                        $existing = Opinion::where('source_type', $sourceType)
                            ->where('external_id', $externalId)
                            ->first();

                        if ($existing) {
                            $itemsDuplicate++;
                            continue;
                        }

                        // Parse published_at
                        $publishedAt = null;
                        if (!empty($opData['published_at'])) {
                            try {
                                $publishedAt = Carbon::parse($opData['published_at']);
                            } catch (\Throwable $e) {
                                $publishedAt = null;
                            }
                        }

                        Opinion::create([
                            'source_id' => $source->id,
                            'source_type' => $sourceType,
                            'external_id' => $externalId,
                            'source_parent_id' => (string)($opData['source_parent_id'] ?? $source->external_id),
                            'author_name' => $opData['author_name'] ?? null,
                            'content' => $opData['content'],
                            'rating' => $opData['rating'] ?? null,
                            'published_at' => $publishedAt,
                            'collected_at' => now(),
                            'sentiment' => null, // Sentiment processed in later phase
                            'metadata' => $opData['metadata'] ?? null,
                        ]);

                        $itemsSaved++;
                    }
                }
            });

            // 4. Mark success (empty result is also success)
            $run->update([
                'status' => 'success',
                'items_found' => $itemsFound,
                'items_saved' => $itemsSaved,
                'items_duplicate' => $itemsDuplicate,
                'finished_at' => now(),
            ]);

            return $run->fresh();

        } catch (Exception $e) {
            Log::error("Collection run #{$run->id} failed: " . $e->getMessage());

            $run->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);

            return $run->fresh();
        }
    }
}
