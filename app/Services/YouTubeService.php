<?php

namespace App\Services;

use Carbon\CarbonInterval;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YouTubeService
{
    protected ?string $apiKey;
    protected string $baseUrl = 'https://www.googleapis.com/youtube/v3';

    public function __construct(?string $apiKey = null)
    {
        $this->apiKey = $apiKey ?: config('services.youtube.key');
    }

    /**
     * Search YouTube videos, enrich with statistics, score candidates,
     * and collect comments progressively for top selected videos.
     *
     * @param string $keyword
     * @param string|null $location
     * @param int $maxVideos
     * @param int $maxCommentsPerVideo
     * @param callable|null $onVideoCollected function(array $video, int $currentIndex, int $totalVideos): void
     * @return array
     * @throws Exception
     */
    public function collect(
        string $keyword,
        ?string $location = null,
        int $maxVideos = 12,
        int $maxCommentsPerVideo = 10,
        ?callable $onVideoCollected = null
    ): array {
        if (empty($this->apiKey)) {
            throw new Exception("YouTube API Key (YOUTUBE_API_KEY) belum dikonfigurasi.");
        }

        $searchCandidatesLimit = (int) config('collection.youtube.search_candidates_limit', 50);
        $maxSelected = $maxVideos > 0 ? $maxVideos : (int) config('collection.youtube.max_selected_videos', 12);
        $minCommentCount = (int) config('collection.youtube.min_comment_count', 1);

        // 1. Search candidate pool (30–50 candidate videos)
        $searchQuery = trim($keyword . ' ' . ($location ?? ''));
        $rawCandidates = $this->searchVideos($searchQuery, $searchCandidatesLimit);

        if (empty($rawCandidates)) {
            return [
                'external_run_id' => null,
                'items' => [],
                'total_videos' => 0,
                'candidates_found' => 0,
                'candidates_selected' => 0,
            ];
        }

        // 2. Fetch video metadata/statistics in batch via videos.list
        $enrichedCandidates = $this->enrichVideosWithDetails($rawCandidates);

        // 3, 4, 5. Filter (eliminate videos without comments), score, and select top candidates
        $selectedVideos = $this->selectCandidateVideos(
            videos: $enrichedCandidates,
            keyword: $keyword,
            location: $location,
            maxSelected: $maxSelected,
            minCommentCount: $minCommentCount
        );

        $totalVideos = count($selectedVideos);
        $results = [];

        // 6. Collect comments for selected candidates progressively
        foreach ($selectedVideos as $index => $video) {
            $videoId = $video['external_id'];
            $comments = $this->getVideoComments($videoId, $maxCommentsPerVideo);
            $video['comments'] = $comments;
            unset($comments);

            if ($onVideoCollected) {
                $onVideoCollected($video, $index + 1, $totalVideos);
                unset($video);
            } else {
                $results[] = $video;
            }
        }

        return [
            'external_run_id' => null,
            'items' => $results,
            'total_videos' => $totalVideos,
            'candidates_found' => count($rawCandidates),
            'candidates_selected' => $totalVideos,
        ];
    }

    /**
     * Search candidate videos via search.list
     */
    public function searchVideos(string $query, int $maxResults = 50): array
    {
        $url = "{$this->baseUrl}/search";
        $response = Http::retry(2, 500, throw: false)
            ->timeout(20)
            ->get($url, [
                'part' => 'snippet',
                'type' => 'video',
                'q' => $query,
                'maxResults' => max(1, min(50, $maxResults)),
                'key' => $this->apiKey,
            ]);

        if (!$response->successful()) {
            $status = $response->status();
            $reason = $response->json('error.errors.0.reason', '');
            $errorMsg = $response->json('error.message', $response->body());

            if ($status === 403) {
                if ($reason === 'quotaExceeded') {
                    throw new Exception("YouTube API Quota Exceeded. Silakan coba beberapa saat lagi atau gunakan API key baru.");
                }
                throw new Exception("YouTube API Forbidden: {$errorMsg}");
            }

            throw new Exception("Gagal mencari video YouTube: {$errorMsg}");
        }

        $items = $response->json('items', []);
        $videos = [];

        foreach ($items as $item) {
            $videoId = $item['id']['videoId'] ?? null;
            if (!$videoId) {
                continue;
            }

            $snippet = $item['snippet'] ?? [];
            $videos[] = [
                'external_id' => $videoId,
                'name' => $snippet['title'] ?? 'Video YouTube',
                'url' => "https://www.youtube.com/watch?v={$videoId}",
                'metadata' => [
                    'channel_name' => $snippet['channelTitle'] ?? null,
                    'channel_id' => $snippet['channelId'] ?? null,
                    'published_at' => $snippet['publishedAt'] ?? null,
                    'description' => substr($snippet['description'] ?? '', 0, 500),
                ],
            ];
        }

        return $videos;
    }

    /**
     * Enrich candidate videos with statistics and contentDetails via videos.list in batches of up to 50
     *
     * @param array $videos
     * @return array
     */
    public function enrichVideosWithDetails(array $videos): array
    {
        if (empty($videos)) {
            return [];
        }

        $videoMap = [];
        foreach ($videos as $v) {
            $videoMap[$v['external_id']] = $v;
        }

        $videoIds = array_keys($videoMap);
        $chunks = array_chunk($videoIds, 50);

        foreach ($chunks as $chunk) {
            $response = Http::retry(2, 500, throw: false)
                ->timeout(20)
                ->get("{$this->baseUrl}/videos", [
                    'part' => 'snippet,statistics,contentDetails',
                    'id' => implode(',', $chunk),
                    'key' => $this->apiKey,
                ]);

            if (!$response->successful()) {
                $status = $response->status();
                $reason = $response->json('error.errors.0.reason', '');
                if ($status === 403 && $reason === 'quotaExceeded') {
                    throw new Exception("YouTube API Quota Exceeded. Silakan coba beberapa saat lagi atau gunakan API key baru.");
                }
                Log::warning("Gagal mengambil detail video YouTube batch: " . $response->body());
                continue;
            }

            $items = $response->json('items', []);
            foreach ($items as $item) {
                $id = $item['id'] ?? null;
                if (!$id || !isset($videoMap[$id])) {
                    continue;
                }

                $snippet = $item['snippet'] ?? [];
                $statistics = $item['statistics'] ?? [];
                $contentDetails = $item['contentDetails'] ?? [];

                $title = $snippet['title'] ?? $videoMap[$id]['name'];
                $description = $snippet['description'] ?? ($videoMap[$id]['metadata']['description'] ?? '');
                $durationRaw = $contentDetails['duration'] ?? null;
                $durationSeconds = $this->parseDurationToSeconds($durationRaw);

                // commentCount might be null if comments are disabled
                $commentCount = isset($statistics['commentCount']) ? (int) $statistics['commentCount'] : null;
                $viewCount = isset($statistics['viewCount']) ? (int) $statistics['viewCount'] : 0;
                $likeCount = isset($statistics['likeCount']) ? (int) $statistics['likeCount'] : 0;

                // Shorts detection (<= 60s or #shorts in title/desc)
                $isShorts = ($durationSeconds > 0 && $durationSeconds <= 60)
                    || stripos($title, '#shorts') !== false
                    || stripos($title, '#short') !== false
                    || stripos($description, '#shorts') !== false;

                $videoMap[$id]['name'] = $title;
                $videoMap[$id]['metadata'] = array_merge($videoMap[$id]['metadata'] ?? [], [
                    'description' => substr($description, 0, 500),
                    'duration' => $durationRaw,
                    'duration_seconds' => $durationSeconds,
                    'view_count' => $viewCount,
                    'like_count' => $likeCount,
                    'comment_count' => $commentCount,
                    'is_shorts' => $isShorts,
                    'channel_name' => $snippet['channelTitle'] ?? ($videoMap[$id]['metadata']['channel_name'] ?? null),
                    'published_at' => $snippet['publishedAt'] ?? ($videoMap[$id]['metadata']['published_at'] ?? null),
                ]);
            }
        }

        return array_values($videoMap);
    }

    /**
     * Score a video candidate based on keyword relevance, location context, and engagement signals.
     *
     * @param array $video
     * @param string $keyword
     * @param string|null $location
     * @return int
     */
    public function scoreVideoCandidate(array $video, string $keyword, ?string $location = null): int
    {
        $score = 0;
        $title = $video['name'] ?? '';
        $description = $video['metadata']['description'] ?? '';
        $commentCount = $video['metadata']['comment_count'] ?? null;
        $viewCount = (int) ($video['metadata']['view_count'] ?? 0);
        $durationSeconds = (int) ($video['metadata']['duration_seconds'] ?? 0);
        $isShorts = !empty($video['metadata']['is_shorts']);

        // 1. Keyword in title
        if (!empty($keyword) && stripos($title, $keyword) !== false) {
            $score += 5;
        } else {
            $score -= 2;
        }

        // 2. Location in title or description
        if (!empty($location) && (stripos($title, $location) !== false || stripos($description, $location) !== false)) {
            $score += 3;
        }

        // 3. Comment count signals
        if ($commentCount !== null && $commentCount > 0) {
            $score += 5;
            if ($commentCount >= 10) {
                $score += 3;
            }
            if ($commentCount >= 50) {
                $score += 2;
            }
        } else {
            // commentCount == 0 or comments disabled/unknown
            $score -= 2;
        }

        // 4. View count
        if ($viewCount >= 1000) {
            $score += 2;
        }

        // 5. Duration >= 4 minutes (240s)
        if ($durationSeconds >= 240) {
            $score += 1;
        }

        // 6. Shorts penalty
        if ($isShorts) {
            $score -= 3;
        }

        return $score;
    }

    /**
     * Filter out candidates without comments, score candidates, and select top candidates
     *
     * @param array $videos
     * @param string $keyword
     * @param string|null $location
     * @param int $maxSelected
     * @param int $minCommentCount
     * @return array
     */
    public function selectCandidateVideos(
        array $videos,
        string $keyword,
        ?string $location = null,
        int $maxSelected = 12,
        int $minCommentCount = 1
    ): array {
        $scoredVideos = [];

        foreach ($videos as $video) {
            $commentCount = $video['metadata']['comment_count'] ?? null;

            // Requirement 3: Skip videos without comments or where comments are disabled
            if ($commentCount === null || $commentCount < $minCommentCount) {
                Log::info("Skipping video without comments: {$video['external_id']} ({$video['name']}) [commentCount: " . ($commentCount ?? 'null') . "]");
                continue;
            }

            $score = $this->scoreVideoCandidate($video, $keyword, $location);
            $video['candidate_score'] = $score;
            $video['metadata']['candidate_score'] = $score;
            $scoredVideos[] = $video;
        }

        // Sort descending by candidate score, tiebreak with comment count
        usort($scoredVideos, function ($a, $b) {
            $scoreA = $a['candidate_score'] ?? 0;
            $scoreB = $b['candidate_score'] ?? 0;
            if ($scoreA === $scoreB) {
                $commA = $a['metadata']['comment_count'] ?? 0;
                $commB = $b['metadata']['comment_count'] ?? 0;
                return $commB <=> $commA;
            }
            return $scoreB <=> $scoreA;
        });

        return array_slice($scoredVideos, 0, $maxSelected);
    }

    /**
     * Parse ISO 8601 duration (e.g. PT4M13S) to seconds
     */
    public function parseDurationToSeconds(?string $duration): int
    {
        if (empty($duration)) {
            return 0;
        }

        try {
            return (int) (CarbonInterval::make($duration)?->totalSeconds ?? 0);
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Collect comments for a specific video via commentThreads.list with pagination
     */
    public function getVideoComments(string $videoId, int $maxComments = 10): array
    {
        $comments = [];
        $nextPageToken = null;
        $remaining = $maxComments;

        do {
            $pageSize = min(20, $remaining);
            $params = [
                'part' => 'snippet',
                'videoId' => $videoId,
                'maxResults' => $pageSize,
                'textFormat' => 'plainText',
                'key' => $this->apiKey,
            ];

            if ($nextPageToken) {
                $params['pageToken'] = $nextPageToken;
            }

            $response = Http::retry(2, 500, throw: false)
                ->timeout(15)
                ->get("{$this->baseUrl}/commentThreads", $params);

            if (!$response->successful()) {
                $status = $response->status();
                $err = $response->json('error.errors.0.reason', '');

                // If comments are disabled or not found, skip gracefully without halting other videos
                if ($err === 'commentsDisabled' || $status === 404) {
                    Log::info("Komentar dinonaktifkan atau video tidak ditemukan untuk video {$videoId}.");
                    break;
                }

                // If quota exceeded or access forbidden
                if ($status === 403) {
                    $reason = $response->json('error.errors.0.reason', '');
                    if ($reason === 'quotaExceeded') {
                        $msg = $response->json('error.message', 'YouTube API Quota exceeded.');
                        Log::error("YouTube API 403 Quota: {$msg}");
                        throw new Exception("YouTube API Quota Exceeded. Silakan coba beberapa saat lagi atau gunakan API key baru.");
                    }
                    $msg = $response->json('error.message', 'YouTube API Forbidden.');
                    Log::error("YouTube API 403: {$msg}");
                    throw new Exception("YouTube API Error: {$msg}");
                }

                Log::warning("Gagal mengambil komentar video {$videoId}: " . $response->body());
                break;
            }

            $items = $response->json('items', []);
            foreach ($items as $item) {
                $commentId = $item['id'] ?? null;
                $topSnippet = $item['snippet']['topLevelComment']['snippet'] ?? [];
                $text = trim($topSnippet['textDisplay'] ?? $topSnippet['textOriginal'] ?? '');

                if (empty($text) || !$commentId) {
                    continue;
                }

                $comments[] = [
                    'external_id' => $commentId,
                    'source_parent_id' => $videoId,
                    'author_name' => $topSnippet['authorDisplayName'] ?? null,
                    'content' => $text,
                    'rating' => null,
                    'published_at' => $topSnippet['publishedAt'] ?? null,
                    'metadata' => [
                        'like_count' => (int)($topSnippet['likeCount'] ?? 0),
                    ],
                ];

                $remaining--;
                if ($remaining <= 0) {
                    break 2;
                }
            }

            $nextPageToken = $response->json('nextPageToken');

        } while ($nextPageToken && $remaining > 0);

        return $comments;
    }
}
