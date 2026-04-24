<?php
require('vendor/autoload.php');

// set these environment variables
$api_key = $_ENV['EXCO_API_KEY'];
$account_secret = $_ENV['EXCO_ACCOUNT_SECRET'];

if ($api_key === null || $account_secret === null) {
    print("Please set the EXCO_API_KEY and EXCO_ACCOUNT_SECRET environment variables.\n");
    exit(1);
}

$search = count($argv) > 1 ? $argv[1] : null;
if (!$search) {
    print("Usage: php {$argv[0]} <keyword>\n");
    exit(1);
}

$exco = new Exco\ExcoClient($api_key, $account_secret);

print("Searching media by title with keyword: {$search}...\n");
$response = $exco->Media->title_search([
    'title' => $search,
    'limit' => 10,
]);
print("Response:\n");
print_r($response);
print("\n");
