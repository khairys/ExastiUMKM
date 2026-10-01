<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$key = config('services.youtube.key');
echo "Using YouTube API Key: " . substr($key, 0, 10) . "...\n";

// 1. search.list
$query = urlencode('kopi Semarang');
$searchUrl = "https://www.googleapis.com/youtube/v3/search?part=snippet&type=video&maxResults=2&q={$query}&key={$key}";

$ch = curl_init($searchUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$searchRes = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "search.list HTTP Code: $httpCode\n";
$searchData = json_decode($searchRes, true);

if ($httpCode !== 200) {
    echo "Error searching YouTube: $searchRes\n";
    exit(1);
}

$items = $searchData['items'] ?? [];
echo "Found " . count($items) . " videos.\n";

if (empty($items)) {
    echo "No videos returned.\n";
    exit(1);
}

foreach ($items as $video) {
    $vId = $video['id']['videoId'] ?? null;
    $vTitle = $video['snippet']['title'] ?? null;
    $vChannel = $video['snippet']['channelTitle'] ?? null;
    $vDate = $video['snippet']['publishedAt'] ?? null;
    
    echo "\nChecking Video ID: $vId ($vTitle)\n";
    
    $commentsUrl = "https://www.googleapis.com/youtube/v3/commentThreads?part=snippet&videoId={$vId}&maxResults=5&key={$key}";
    $ch = curl_init($commentsUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $commentsRes = curl_exec($ch);
    $cHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    echo "commentThreads.list HTTP Code: $cHttpCode\n";
    $commentsData = json_decode($commentsRes, true);
    
    if ($cHttpCode === 200) {
        $cItems = $commentsData['items'] ?? [];
        echo "Found " . count($cItems) . " comments for video $vId.\n";
        if (!empty($cItems)) {
            $c0 = $cItems[0]['snippet']['topLevelComment']['snippet'] ?? [];
            echo "Sample Comment ID: " . ($cItems[0]['id'] ?? 'N/A') . "\n";
            echo "Author: " . ($c0['authorDisplayName'] ?? 'N/A') . "\n";
            echo "Text: " . substr($c0['textDisplay'] ?? 'N/A', 0, 100) . "\n";
            echo "Published: " . ($c0['publishedAt'] ?? 'N/A') . "\n";
            echo "Like count: " . ($c0['likeCount'] ?? 0) . "\n";
            break;
        }
    } else {
        echo "Comments response ($cHttpCode): " . ($commentsData['error']['message'] ?? $commentsRes) . "\n";
    }
}

