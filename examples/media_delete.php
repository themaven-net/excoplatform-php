<?php
require('vendor/autoload.php');

// set these environment variables
$api_key = $_ENV['EXCO_API_KEY'];
$account_secret = $_ENV['EXCO_ACCOUNT_SECRET'];

if ($api_key === null || $account_secret === null) {
    print("Please set the EXCO_API_KEY and EXCO_ACCOUNT_SECRET environment variables.\n");
    exit(1);
}

$media_id = count($argv) > 1 ? $argv[1] : null;
if (!$media_id) {
    print("Usage: php {$argv[0]} <media_id>\n");
    exit(1);
}

$exco = new Exco\ExcoClient($api_key, $account_secret);

print("Deleting media with ID: {$media_id}...\n");
$response = $exco->Media->delete($media_id);
print("Response:\n");
print_r($response);
print("\n");
