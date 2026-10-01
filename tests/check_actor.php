<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$token = config('services.apify.token');

$ch = curl_init('https://api.apify.com/v2/acts/compass~crawler-google-places?token=' . $token);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$res = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $httpCode\n";
$data = json_decode($res, true);
if (isset($data['data'])) {
    echo "Actor title: " . ($data['data']['title'] ?? 'N/A') . "\n";
    echo "Actor name: " . ($data['data']['name'] ?? 'N/A') . "\n";
} else {
    echo "Response: $res\n";
}
