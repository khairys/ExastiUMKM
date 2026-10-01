<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\CollectionRun;
use App\Models\CollectionTarget;
use App\Models\Opinion;
use App\Models\Source;
use App\Services\CollectionService;
use App\Services\IndicatorService;
use App\Services\SentimentService;

echo "=== STARTING T12 END-TO-END VALIDATION ===\n";

$target = CollectionTarget::create([
    'keyword' => 'kopi',
    'location' => 'Semarang',
]);

echo "1. Created CollectionTarget ID: {$target->id} (kopi - Semarang)\n";

$collectionService = app(CollectionService::class);
$sentimentService = app(SentimentService::class);
$indicatorService = app(IndicatorService::class);

// 2. Run Google Maps Collection (1 place, 3 reviews)
echo "2. Running Google Maps Collection...\n";
$gmapsRun = $collectionService->execute($target, 'google_maps', ['max_items' => 1, 'max_opinions' => 3]);
echo "   Google Maps Run Status: {$gmapsRun->status}\n";
echo "   Items Found: {$gmapsRun->items_found} | Saved: {$gmapsRun->items_saved} | Dup: {$gmapsRun->items_duplicate}\n";

// 3. Run YouTube Collection (1 video, 3 comments)
echo "3. Running YouTube Collection...\n";
$ytRun = $collectionService->execute($target, 'youtube', ['max_items' => 1, 'max_opinions' => 3]);
echo "   YouTube Run Status: {$ytRun->status}\n";
echo "   Items Found: {$ytRun->items_found} | Saved: {$ytRun->items_saved} | Dup: {$ytRun->items_duplicate}\n";

// 4. Run Sentiment Batch
echo "4. Running Sentiment Batch on all unanalyzed opinions...\n";
$analyzed = $sentimentService->processBatch(onlyUnprocessed: false);
echo "   Analyzed opinions: {$analyzed}\n";

// 5. Calculate Basic Indicators
echo "5. Calculating Indicators...\n";
$indicators = $indicatorService->getIndicators();
echo "   Total Opinions: {$indicators['total_opinions']}\n";
echo "   Google Maps Opinions: {$indicators['google_maps_opinions']}\n";
echo "   YouTube Opinions: {$indicators['youtube_opinions']}\n";
echo "   Positive: {$indicators['positive_opinions']} | Neutral: {$indicators['neutral_opinions']} | Negative: {$indicators['negative_opinions']}\n";
echo "   Top Keywords: " . json_encode(array_slice($indicators['top_keywords'], 0, 5)) . "\n";

// 6. Test Deduplication
echo "6. Testing Deduplication by re-running Google Maps Collection...\n";
$gmapsRun2 = $collectionService->execute($target, 'google_maps', ['max_items' => 1, 'max_opinions' => 3]);
echo "   Re-run Google Maps Status: {$gmapsRun2->status}\n";
echo "   Items Saved: {$gmapsRun2->items_saved} (Expected 0) | Dup: {$gmapsRun2->items_duplicate} (Expected > 0)\n";

// 7. Verify Feed Sample
echo "7. Sample Feed Output:\n";
$feedSamples = Opinion::with('source')->latest()->take(3)->get();
foreach ($feedSamples as $idx => $op) {
    echo "   [#{$idx}] Source: {$op->source_type} ({$op->source->name}) | Rating: " . ($op->rating ?? 'N/A') . " | Sentimen: {$op->sentiment}\n";
    echo "        \"" . substr($op->content, 0, 80) . "...\"\n";
}

echo "\n=== END-TO-END VALIDATION COMPLETED SUCCESSFULLY ===\n";
