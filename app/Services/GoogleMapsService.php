<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GoogleMapsService
{
    protected ?string $token;
    protected string $actorId = 'compass~crawler-google-places';

    public function __construct(?string $token = null)
    {
        $this->token = $token ?: config('services.apify.token');
    }

    /**
     * Run Apify Google Maps Scraper Actor and fetch normalized results
     *
     * @param string $keyword
     * @param string|null $location
     * @param int $maxPlaces
     * @param int $maxReviews
     * @param callable|null $onRunStarted callback(string $runId): void
     * @return array{external_run_id: string, items: array}
     * @throws Exception
     */
    public function collect(
        string $keyword,
        ?string $location = null,
        int $maxPlaces = 3,
        int $maxReviews = 10,
        ?callable $onRunStarted = null
    ): array {
        if (empty($this->token)) {
            throw new Exception("Apify API Token (APIFY_TOKEN) belum dikonfigurasi.");
        }

        $searchQuery = trim($keyword . ' ' . ($location ?? ''));
        $input = [
            'searchStringsArray' => [$searchQuery],
            'locationQuery' => $location ?: 'Indonesia',
            'maxCrawledPlacesPerSearch' => $maxPlaces,
            'maxReviews' => $maxReviews,
            'reviewsSort' => 'newest',
            'language' => 'id',
            'scrapePlaceDetailPage' => true,
        ];

        // 1. Start the Actor run via Bearer authorization header
        $startUrl = "https://api.apify.com/v2/acts/{$this->actorId}/runs";
        $startResponse = Http::withToken($this->token)
            ->timeout(30)
            ->post($startUrl, $input);

        if (!$startResponse->successful()) {
            $errorMsg = $startResponse->json('error.message', 'Unknown Apify error');
            throw new Exception("Gagal memulai Apify Actor: {$errorMsg}");
        }

        $runData = $startResponse->json('data');
        $runId = $runData['id'] ?? null;
        $datasetId = $runData['defaultDatasetId'] ?? null;

        if (!$runId || !$datasetId) {
            throw new Exception("Apify response tidak mengembalikan run ID atau dataset ID.");
        }

        if ($onRunStarted) {
            $onRunStarted($runId);
        }

        // 2. Poll until run finishes using config timeouts
        $pollInterval = (int) config('collection.apify.poll_interval', 5);
        $pollTimeout = (int) config('collection.apify.poll_timeout', 600);
        $startTime = time();
        $status = 'RUNNING';

        while (in_array($status, ['READY', 'RUNNING'], true)) {
            if ((time() - $startTime) >= $pollTimeout) {
                // Best-effort abort
                try {
                    Http::withToken($this->token)
                        ->timeout(10)
                        ->post("https://api.apify.com/v2/acts/{$this->actorId}/runs/{$runId}/abort");
                } catch (\Throwable $e) {
                    Log::warning("Gagal membatalkan Apify run {$runId} setelah timeout.");
                }

                throw new Exception("Apify run {$runId} melebihi batas waktu polling ({$pollTimeout}s).");
            }

            sleep($pollInterval);

            $statusUrl = "https://api.apify.com/v2/acts/{$this->actorId}/runs/{$runId}";
            $statusResponse = Http::withToken($this->token)
                ->timeout(15)
                ->get($statusUrl);

            if ($statusResponse->successful()) {
                $status = $statusResponse->json('data.status', 'UNKNOWN');
            } else {
                Log::warning("Gagal memeriksa status run {$runId}: HTTP {$statusResponse->status()}");
            }
        }

        if ($status !== 'SUCCEEDED') {
            throw new Exception("Apify run {$runId} tidak berhasil. Status akhir: {$status}");
        }

        // 3. Fetch dataset items
        $datasetUrl = "https://api.apify.com/v2/datasets/{$datasetId}/items?clean=true";
        $datasetResponse = Http::withToken($this->token)
            ->timeout(60)
            ->get($datasetUrl);

        if (!$datasetResponse->successful()) {
            throw new Exception("Gagal mengambil dataset {$datasetId}: HTTP {$datasetResponse->status()}");
        }

        $rawItems = $datasetResponse->json();
        if (!is_array($rawItems)) {
            $rawItems = [];
        }

        return [
            'external_run_id' => $runId,
            'items' => $this->parseItems($rawItems),
        ];
    }

    /**
     * Parse raw Apify dataset items into structured businesses & reviews
     */
    public function parseItems(array $rawItems): array
    {
        $businesses = [];

        foreach ($rawItems as $item) {
            $placeId = $item['placeId'] ?? $item['id'] ?? null;
            if (!$placeId) {
                continue;
            }

            $business = [
                'external_id' => $placeId,
                'name' => $item['title'] ?? 'Bisnis Tanpa Nama',
                'url' => $item['url'] ?? null,
                'metadata' => [
                    'category' => $item['categoryName'] ?? null,
                    'address' => $item['address'] ?? null,
                    'rating' => isset($item['totalScore']) ? (float)$item['totalScore'] : null,
                    'review_count' => isset($item['reviewsCount']) ? (int)$item['reviewsCount'] : null,
                ],
                'reviews' => [],
            ];

            $reviews = $item['reviews'] ?? [];
            if (is_array($reviews)) {
                foreach ($reviews as $rev) {
                    $reviewId = $rev['reviewId'] ?? $rev['id'] ?? null;
                    $text = trim($rev['text'] ?? $rev['reviewText'] ?? '');

                    // Abaikan jika tidak ada text review (content wajib terisi menurut DATA_MODEL.md)
                    if (empty($text) || !$reviewId) {
                        continue;
                    }

                    $business['reviews'][] = [
                        'external_id' => $reviewId,
                        'source_parent_id' => $placeId,
                        'author_name' => $rev['name'] ?? $rev['reviewerName'] ?? null,
                        'content' => $text,
                        'rating' => isset($rev['stars']) ? max(1, min(5, (int)$rev['stars'])) : (isset($rev['rating']) ? max(1, min(5, (int)$rev['rating'])) : null),
                        'published_at' => $rev['publishedAtDate'] ?? $rev['publishedDate'] ?? null,
                        'metadata' => [
                            'review_url' => $rev['reviewUrl'] ?? null,
                            'owner_response' => $rev['responseFromOwnerText'] ?? null,
                        ],
                    ];
                }
            }

            $businesses[] = $business;
        }

        return $businesses;
    }
}
