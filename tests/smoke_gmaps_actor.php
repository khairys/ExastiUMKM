<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$token = config('services.apify.token');

$input = [
    'searchStringsArray' => ['kedai kopi Semarang'],
    'locationQuery' => 'Semarang, Indonesia',
    'maxCrawledPlacesPerSearch' => 1,
    'maxReviews' => 3,
    'reviewsSort' => 'newest',
    'language' => 'id',
    'scrapePlaceDetailPage' => true,
];

echo "Starting Actor compass~crawler-google-places...\n";

$ch = curl_init('https://api.apify.com/v2/acts/compass~crawler-google-places/runs?token=' . $token);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($input));
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "Run HTTP code: $httpCode\n";
$data = json_decode($response, true);
if ($httpCode !== 201 && $httpCode !== 200) {
    echo "Error starting run: $response\n";
    exit(1);
}

$runId = $data['data']['id'] ?? null;
$datasetId = $data['data']['defaultDatasetId'] ?? null;
echo "Run started successfully. Run ID: $runId | Dataset ID: $datasetId\n";

// Polling until finished
$status = 'RUNNING';
$maxAttempts = 30; // 30 * 5s = 150s
$attempt = 0;

while (in_array($status, ['READY', 'RUNNING']) && $attempt < $maxAttempts) {
    sleep(5);
    $attempt++;
    $ch = curl_init("https://api.apify.com/v2/acts/compass~crawler-google-places/runs/{$runId}?token={$token}");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $runRes = curl_exec($ch);
    curl_close($ch);
    
    $runData = json_decode($runRes, true);
    $status = $runData['data']['status'] ?? 'UNKNOWN';
    echo "Attempt {$attempt}: Status = {$status}\n";
}

if ($status !== 'SUCCEEDED') {
    echo "Run did not succeed within timeout or failed. Status: $status\n";
    exit(1);
}

// Fetch dataset items
$ch = curl_init("https://api.apify.com/v2/datasets/{$datasetId}/items?token={$token}&clean=true");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$datasetRes = curl_exec($ch);
curl_close($ch);

$items = json_decode($datasetRes, true);
echo "Fetched " . count($items) . " items from dataset.\n";

if (!empty($items)) {
    $first = $items[0];
    echo "Business Title: " . ($first['title'] ?? 'N/A') . "\n";
    echo "Place ID: " . ($first['placeId'] ?? 'N/A') . "\n";
    echo "URL: " . ($first['url'] ?? 'N/A') . "\n";
    echo "Total Reviews count: " . ($first['reviewsCount'] ?? 'N/A') . "\n";
    
    $reviews = $first['reviews'] ?? [];
    echo "Reviews extracted: " . count($reviews) . "\n";
    if (!empty($reviews)) {
        $firstReview = $reviews[0];
        echo "Sample Review ID: " . ($firstReview['reviewId'] ?? $firstReview['id'] ?? 'N/A') . "\n";
        echo "Sample Reviewer: " . ($firstReview['name'] ?? $firstReview['reviewerName'] ?? 'N/A') . "\n";
        echo "Sample Rating: " . ($firstReview['stars'] ?? $firstReview['rating'] ?? 'N/A') . "\n";
        echo "Sample Text: " . substr($firstReview['text'] ?? $firstReview['reviewText'] ?? 'N/A', 0, 100) . "\n";
        echo "Sample Date: " . ($firstReview['publishedAtDate'] ?? $firstReview['publishedDate'] ?? 'N/A') . "\n";
    }
}
