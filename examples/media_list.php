<?php
// Usage: php {$argv[0]} [<q argument>]

require('vendor/autoload.php');

// set these environment variables
$api_key = $_ENV['EXCO_API_KEY'];
$account_secret = $_ENV['EXCO_ACCOUNT_SECRET'];

if ($api_key === null || $account_secret === null) {
    print("Please set the EXCO_API_KEY and EXCO_ACCOUNT_SECRET environment variables.\n");
    exit(1);
}

$q = count($argv) > 1 ? $argv[1] : '';

$exco = new Exco\ExcoClient($api_key, $account_secret);

print("Listing media with query: {$q}...\n");
$response = $exco->Media->list([
    'q' => $q,
    'limit' => 30,
    'offset' => 0,
    'order' => 'desc',
    'sort' => 'createdAt',
]);

print("Response:\n");
print_r($response);
print("\n");
