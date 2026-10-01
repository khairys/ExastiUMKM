<?php

namespace App\Services;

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
     * Search YouTube videos and collect their comments progressively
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
        int $maxVideos = 3,
        int $maxCommentsPerVideo = 10,
        ?callable $onVideoCollected = null
    ): array {
        if (empty($this->apiKey)) {
            throw new Exception("YouTube API Key (YOUTUBE_API_KEY) belum dikonfigurasi.");
        }

        $searchQuery = trim($keyword . ' ' . ($location ?? ''));
        $videos = $this->searchVideos($searchQuery, $maxVideos);
        $totalVideos = count($videos);

        $results = [];
        foreach ($videos as $index => $video) {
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
        ];
    }

    /**
     * Search videos via search.list
     */
    public function searchVideos(string $query, int $maxResults = 3): array
    {
        $url = "{$this->baseUrl}/search";
        $response = Http::retry(2, 500, throw: false)
            ->timeout(20)
            ->get($url, [
                'part' => 'snippet',
                'type' => 'video',
                'q' => $query,
                'maxResults' => max(1, min(10, $maxResults)),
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
                    'description' => substr($snippet['description'] ?? '', 0, 300),
                ],
            ];
        }

        return $videos;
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

                // If comments are disabled, skip gracefully without halting other videos
                if ($err === 'commentsDisabled') {
                    Log::info("Komentar dinonaktifkan untuk video {$videoId}.");
                    break;
                }

                // If quota exceeded or access forbidden
                if ($status === 403) {
                    $msg = $response->json('error.message', 'YouTube API Quota exceeded or Forbidden.');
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
