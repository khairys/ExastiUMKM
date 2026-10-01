<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$token = config('services.apify.token');
echo "Using Apify Token: " . substr($token, 0, 10) . "...\n";

// Let's check token by querying Apify user info
$ch = curl_init('https://api.apify.com/v2/users/me?token=' . $token);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$res = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $httpCode\n";
echo "User info response: " . substr($res, 0, 300) . "\n";
