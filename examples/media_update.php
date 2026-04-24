<?php
require_once('vendor/autoload.php');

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

// read title
$title = readline("Title: ");
$description = readline("Description: ");
$author = readline("Author: ");
$tags = readline("Tags (comma-separated): ");


$exco = new Exco\ExcoClient($api_key, $account_secret);
$body = [
    'id' => $media_id,
    'videoSpecMeta' => [
        'title' => $title,
        'description' => $description,
        'author' => $author,
        'tags' => isset($tags) ? explode(',', $tags) : [],
        'pubDate' => date('c'),
    ],
];

print("Updating media with ID: {$media_id}...\n");
$media = $exco->Media->update($media_id, $body);
if (isset($media['error'])) {
    die(print_r($media));
}
print("Response:\n");
print_r($media);
print("\n\n");

# Grab the current properties for this video to populate the form.
print("Getting media with ID: {$media_id}...\n");
$media = $exco->Media->get($media_id);
if (isset($media['error'])) {
    die(print_r($media));
}
print("Response:\n");
print_r($media);
print("\n\n");
