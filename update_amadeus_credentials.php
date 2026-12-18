<?php

require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

// Get new credentials from command line arguments or prompt
if ($argc < 3) {
    echo "Usage: php update_amadeus_credentials.php <api_key> <api_secret> [endpoint]\n";
    echo "\nThe endpoint defaults to https://api.amadeus.com.\n";
    echo "test.api.amadeus.com no longer resolves, so the test host cannot be used.\n";
    echo "Production keys only work against the production host.\n";
    echo "\n1. Go to https://developers.amadeus.com/\n";
    echo "2. Open your application\n";
    echo "3. Copy the API Key and API Secret\n";
    echo "4. Run: php update_amadeus_credentials.php YOUR_API_KEY YOUR_API_SECRET\n";
    exit(1);
}

$apiKey = $argv[1];
$apiSecret = $argv[2];

// The Amadeus test host (test.api.amadeus.com) stopped resolving, so the
// provider row must point at the production host or every search fails at
// DNS before it reaches Amadeus.
$endpoint = rtrim($argv[3] ?? 'https://api.amadeus.com', '/');

if (!preg_match('#^https://#', $endpoint)) {
    echo "The endpoint must start with https://\n";
    exit(1);
}

$provider = \App\Models\Provider::where('name', 'Amadeus')->where('type', 'hotels')->first();

if ($provider) {
    $provider->update([
        'api_key' => $apiKey,
        'api_secret' => $apiSecret,
        'endpoint' => $endpoint,
        'is_active' => true
    ]);

    echo "✅ Amadeus credentials updated successfully!\n";
    echo "API Key: " . substr($apiKey, 0, 10) . "...\n";
    echo "API Secret: " . substr($apiSecret, 0, 10) . "...\n";
    echo "Endpoint: " . $endpoint . "\n";
    echo "Provider Status: Active\n";
} else {
    echo "❌ Amadeus hotel provider not found\n";
}
