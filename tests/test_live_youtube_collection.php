<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\CollectionTarget;
use App\Models\Opinion;
use App\Models\Source;
use App\Services\CollectionService;

$target = CollectionTarget::firstOrCreate([
    'keyword' => 'kopi',
    'location' => 'Semarang',
]);

echo "Target ID: {$target->id}\n";

$service = app(CollectionService::class);

echo "Executing live YouTube collection (1 video, 3 comments max)...\n";
$run1 = $service->execute($target, 'youtube', ['max_items' => 1, 'max_opinions' => 3]);

echo "Run 1 Status: {$run1->status}\n";
echo "Run 1 Found: {$run1->items_found} | Saved: {$run1->items_saved} | Dup: {$run1->items_duplicate}\n";

$initialOpinionsCount = Opinion::count();
echo "Total opinions in DB: {$initialOpinionsCount}\n";

echo "\nExecuting second run to verify deduplication...\n";
$run2 = $service->execute($target, 'youtube', ['max_items' => 1, 'max_opinions' => 3]);

echo "Run 2 Status: {$run2->status}\n";
echo "Run 2 Found: {$run2->items_found} | Saved: {$run2->items_saved} | Dup: {$run2->items_duplicate}\n";
echo "Total opinions in DB after run 2: " . Opinion::count() . "\n";
