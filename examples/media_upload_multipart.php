<?php
require_once('vendor/autoload.php');

// Demonstrates usage of:
// * $exco->Media->Upload->Multipart->init
// * $exco->Media->Upload->Multipart->part_url
// * $exco->Media->Upload->Multipart->part_upload
// * $exco->Media->Upload->Multipart->part_confirm
// * $exco->Media->Upload->Multipart->complete
// * $exco->Media->create

// set these environment variables
$api_key = $_ENV['EXCO_API_KEY'];
$account_secret = $_ENV['EXCO_ACCOUNT_SECRET'];

if ($api_key === null || $account_secret === null) {
    print("Please set the EXCO_API_KEY and EXCO_ACCOUNT_SECRET environment variables.\n");
    exit(1);
}

$filename = count($argv) > 1 ? $argv[1] : null;
if (!$filename || !file_exists($filename)) {
    print("Usage: php {$argv[0]} <path_to_file>\n");
    exit(1);
}

$exco = new Exco\ExcoClient($api_key, $account_secret);

// $abort_resp = $exco->Media->Upload->Multipart->abort([
//     "key" => "external-uploads/034d1b95-8990-4497-a2c9-b276f618bd58/a28d1c8c-9465-4789-9463-aa02153c577d.mp4",
//     "uploadId" => "",
// ]);
// print_r($abort_resp);
// print("\n");

// // exit
// exit(0);

print("Initializing multipart upload session...\n");
$basename = basename($filename);
$media_mime_type = mime_content_type($filename);
if (!$media_mime_type || !preg_match('/video\/mp4|video\/quicktime|video\/x-msvideo/', $media_mime_type)) {
    print("Could not determine MIME type for file: {$filename}\n");
    exit(1);
}
$file_size = filesize($filename);
$total_parts = $file_size > 0 ? ceil($file_size / (8 * 1024 * 1024)) : 1; // 8 MB parts

$init_resp = $exco->Media->Upload->Multipart->init([
    "name" => $basename,
    "type" => $media_mime_type,
    "totalParts" => $total_parts,
    "fileSize" => $file_size,
]);
print("Response:\n");
print_r($init_resp);
print("\n\n");

/*
Response:

(
    [uploadId] => PP6hrKQPPjQ30lgsOqw.UOESDnRZE8B7IxnZnxJ.YqEUsgEyeZh1qQI9wabUh.C4YijEAbUhuzosNOHp7UxeNy_q0GThqni1DZHq7S2sm8J.ML1QADBRoiHKm4_Dn7Fi
    [key] => external-uploads/034d1b95-8990-4497-a2c9-b276f618bd58/e1a93b0e-0b30-49dd-9afc-0f60889ca31e.mp4
    [fileName] => e1a93b0e-0b30-49dd-9afc-0f60889ca31e.mp4
    [id] => e1a93b0e-0b30-49dd-9afc-0f60889ca31e
    [bucket] => playbuzz-cdn
    [session] => Array
        (
            [uploadId] => PP6hrKQPPjQ30lgsOqw.UOESDnRZE8B7IxnZnxJ.YqEUsgEyeZh1qQI9wabUh.C4YijEAbUhuzosNOHp7UxeNy_q0GThqni1DZHq7S2sm8J.ML1QADBRoiHKm4_Dn7Fi
            [key] => external-uploads/034d1b95-8990-4497-a2c9-b276f618bd58/e1a93b0e-0b30-49dd-9afc-0f60889ca31e.mp4
            [accountId] => 034d1b95-8990-4497-a2c9-b276f618bd58
            [fileName] => e1a93b0e-0b30-49dd-9afc-0f60889ca31e.mp4
            [totalParts] => 3
            [fileSize] => 24560123
            [contentType] => video/mp4
            [status] => in-progress
            [parts] => Array
                (
                )

            [createdAt] => 1777043119420
            [updatedAt] => 1777043119420
            [ttl] => 7200000
        )

)
*/

// abort request looks like this:
// $abort_resp = $exco->Media->Upload->Multipart->abort([
//     "key" => $resp['key'],
//     "uploadId" => $resp['session'][0]['uploadId'],
// ]);

$key = $init_resp['key'];
$upload_id = $init_resp['session']['uploadId'];
$parts = [];

$bytes_to_upload = $file_size;
$fh = fopen($filename, 'r');
$part_number = 0;
while ($bytes_to_upload > 0) {
    $part_number++;
    $part_size = min($bytes_to_upload, 8192000); // 8 MB
    $part_data = fread($fh, $part_size);
    $checksum = base64_encode(hash('sha256', $part_data, true));

    print("Getting presigned URL for part number " . $part_number . "...\n");
    $part_url = $exco->Media->Upload->Multipart->part_url(
        null,
        [
            "key" => $key,
            "uploadId" => $upload_id,
            "partNumber" => $part_number,
            "checksum" => $checksum,
            "size" => $part_size,
        ]
    );
    print("Response:\n");
    print_r($part_url);
    print("\n");

    print("Uploading part number " . $part_number . " to storage provider...\n");
    $signed_url = $part_url['signedUrl'];
    list($upload_headers, $upload_resp) = $exco->Media->Upload->Multipart->part_upload(
        $signed_url,
        $part_data
    );
    print("Upload headers and response:\n");
    print_r($upload_headers);
    print("\n");
    print_r($upload_resp);
    print("\n\n");
    $etag = $upload_headers["ETag"];
    $parts[] = [
        "partNumber" => $part_number,
        "etag" => $etag,
        "checksum" => $checksum,
        "size" => $part_size,
    ];
    
    // status
    print("Status check...\n");
    $status_resp = $exco->Media->Upload->Multipart->status([
        "key" => $key,
        "uploadId" => $upload_id,
    ]);
    print("Response:\n");
    print_r($status_resp);
    print("\n\n");

    // confirm
    print("Confirming part upload for part number " . $part_number . "...\n");
    $confirm_resp = $exco->Media->Upload->Multipart->part_confirm([
        "key" => $key,
        "uploadId" => $upload_id,
        "partNumber" => $part_number,
        "etag" => $etag,
        "checksum" => $checksum,
        "size" => $part_size,
    ]);
    print("Response:\n");
    print_r($confirm_resp);
    print("\n\n");

    $bytes_to_upload -= $part_size;
}
fclose($fh);

print("Completing multipart upload...\n");
$complete_resp = $exco->Media->Upload->Multipart->complete([
    "key" => $key,
    "uploadId" => $upload_id,
    "parts" => $parts,
]);
print("Response:\n");
print_r($complete_resp);
print("\n\n");

print("Creating media with uploaded file...\n");
$body = [
    "mediaData" => [
        "provider" => "external",
        "mimeType" => $media_mime_type,
        "originalVideoUrl" => $complete_resp['location'],
    ],
    "videoSpecMeta" => [
        "title" => "Upload Test: " . $basename,
        "description" => "Testing multipart upload flow in PHP client",
        "author" => "Developer",
        "duration" => 120,
        "tags" => ["test", "multipart", "php"],
        "pubDate" => date('c'),
    ],
];
$create_response = $exco->Media->create($body);
print("Response:\n");
print_r($create_response);
print("\n\n");

/**
const { createHash, createHmac } = require('node:crypto');
const { open } = require('node:fs/promises');
const { basename } = require('node:path');

const API_BASE = 'https://external.ex.co';

// TODO: Set these to your real EX.CO credentials
const API_KEY = '';
const API_SECRET = '';

const CHUNK_SIZE = 8 * 1024 * 1024; // 8 MB

async function main() {
  const inputPath = process.argv[2];
  if (!inputPath) {
    console.error('Usage: node upload.js /absolute/path/to/file');
    process.exit(1);
  }

  if (!API_KEY || !API_SECRET) {
    throw new Error('Set API_KEY and API_SECRET before running the upload script.');
  }

  const fileHandle = await open(inputPath, 'r');
  try {
    const stats = await fileHandle.stat();
    const totalParts = Math.max(1, Math.ceil(stats.size / CHUNK_SIZE));
    const initPayload = {
      name: basename(inputPath),
      type: 'application/octet-stream',
      totalParts,
      fileSize: stats.size,
    };

    const init = await requestJson('POST', '/api/v1/media/upload/multipart/init', {
      body: initPayload,
    });

    const { uploadId, key } = init;
    console.log(`Session created. uploadId=${uploadId}, key=${key}`);

    const uploadedParts = [];

    for (let partNumber = 1; partNumber <= totalParts; partNumber += 1) {
      const start = (partNumber - 1) * CHUNK_SIZE;
      const end = Math.min(start + CHUNK_SIZE, stats.size);
      const size = end - start;

      const chunk = await readChunk(fileHandle, start, size);
      if (chunk.length !== size) {
        throw new Error(`Failed to read expected bytes for part ${partNumber}.`);
      }

      const checksum = sha256Base64(chunk);

      const partUrl = await requestJson('GET', '/api/v1/media/upload/multipart/part-url', {
        query: { key, uploadId, partNumber, checksum, size },
      });

      const signedUrl = partUrl?.signedUrl || partUrl?.url;
      if (!signedUrl) {
        throw new Error('Missing signedUrl in part-url response.');
      }


      console.log('Signed URL:', signedUrl);

      console.log(`Uploading part ${partNumber}/${totalParts} (${size} bytes)...`);

      const putResponse = await fetch(signedUrl, {
        method: 'PUT',
        body: chunk,
        headers: {
          'Content-Type': 'application/octet-stream',
        },
      });

      if (!putResponse.ok) {
        const errorText = await putResponse.text();
        throw new Error(`Part upload failed with ${putResponse.status}: ${errorText}`);
      }

      const etag = putResponse.headers.get('ETag') || putResponse.headers.get('etag');
      if (!etag) {
        throw new Error('Missing ETag header from storage response.');
      }

      const confirm = await requestJson('POST', '/api/v1/media/upload/multipart/part/confirm', {
        body: { key, uploadId, partNumber, etag, checksum, size },
      });

      console.log('Part confirm response:', confirm);

      uploadedParts.push({
        partNumber,
        etag,
        checksum,
        size,
      });
      console.log(`Part ${partNumber} confirmed.`);
    }

    console.log('Completing multipart upload...');

    const complete = await requestJson('POST', '/api/v1/media/upload/multipart/complete', {
      body: { key, uploadId, parts: uploadedParts },
    });

    console.log('Upload complete:', complete);
    console.log('Next step: call POST /api/v1/media with the returned location to create the media item.');
  } finally {
    await fileHandle.close();
  }
}

async function readChunk(fileHandle, start, length) {
  const buffer = Buffer.alloc(length);
  const { bytesRead } = await fileHandle.read(buffer, 0, length, start);
  return buffer.subarray(0, bytesRead);
}

async function requestJson(method, path, { query, body } = {}) {
  const url = new URL(path, API_BASE);

  if (query) {
    Object.entries(query).forEach(([key, value]) => {
      if (value !== undefined && value !== null) {
        url.searchParams.set(key, String(value));
      }
    });
  }

  const headers = new Headers({
    'api-key': API_KEY,
  });

  const signature = await createSignature({
    method,
    path: url.pathname,
    query: Object.fromEntries(url.searchParams),
    body,
  });

  if (signature) {
    headers.set('sig', signature);
  }

  let jsonBody;
  if (body !== undefined) {
    headers.set('Content-Type', 'application/json');
    jsonBody = JSON.stringify(body);
  }

  const response = await fetch(url.toString(), {
    method,
    headers,
    body: jsonBody,
  });

  if (!response.ok) {
    const errorText = await response.text();
    throw new Error(`${method} ${url.pathname} failed with ${response.status}: ${errorText}`);
  }

  if (response.status === 204) {
    return {};
  }

  return response.json();
}

async function createSignature({ method, path, query, body }) {
  const payload = pickPayloadForSignature(body, query);
  const message = printStringForSig(API_KEY, payload);

  const hmac = createHmac('sha256', API_SECRET);
  hmac.update(message);
  return hmac.digest('hex');
}

function pickPayloadForSignature(body, query) {
  if (body !== undefined && body !== null) {
    return body;
  }

  if (query !== undefined && query !== null) {
    return query;
  }

  return {};
}

// key - api-key, obj - body or queries
function printStringForSig(key, obj) {
  const payload = obj ?? {};
  const stringifiedObj = JSON.stringify(payload);
  const result = `${key}${stringifiedObj}`;
  console.log(result);
  return result;
}

function sha256Base64(buffer) {
  return createHash('sha256').update(buffer).digest('base64');
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});

*/