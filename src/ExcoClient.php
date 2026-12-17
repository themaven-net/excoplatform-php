<?php

namespace Exco;

use Exception;

class ExcoClient {

    /**
     * JSON flags for signed data and request bodies. Ex.co checks the signature against
     * JSON that keeps non-ASCII characters as UTF-8, so they must not be escaped as \uXXXX.
     * That includes U+2028 and U+2029, which JSON_UNESCAPED_UNICODE alone still escapes.
     */
    const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS;

    /** @var string API client version */
    private $_version = '1.0.0';

    /** @var string API hostname */
    private $_host = "external.ex.co";

    /** @var string Ex.co API key */
    private $_api_key;

    /** @var string Ex.co account secret */
    private $_account_secret;

    public $Media;
    public $Playlists;

    /**
     * ExcoClient constructor.
     *
     * @param string $api_key API key provided by your Ex.co account manager
     * @param string $account_secret Account secret provided by your Ex.co account manager
     * @param string $host Optional override for the API hostname
     */
    public function __construct($api_key, $account_secret, $host = null) {
        if (empty($api_key) || empty($account_secret)) {
            throw new Exception('API key and secret are required');
        }

        $this->_api_key = $api_key;
        $this->_account_secret = $account_secret;
        if ($host) {
            $this->_host = $host;
        }

        $this->Media = new _MediaClient($this);
        $this->Playlists = new _PlaylistsClient($this);
    }

    /**
     * Generate HMAC-SHA256 signature.
     *
     * For POST/PUT/PATCH: sign the request body JSON.
     * For other methods: sign the query parameters JSON.
     * If no data is present, sign an empty object "{}".
     *
     * @param string $json_data JSON-encoded string of body or query params
     * @return string Hex-encoded HMAC-SHA256 signature
     */
    private function _generate_signature($json_data = null) {
        if ($json_data === null) {
            $json_data = "{}";
        }
        $data_string = $this->_api_key . $json_data;
        $sig = hash_hmac('sha256', $data_string, $this->_account_secret);
        // print("Data string to sign: ");
        // print_r($data_string);
        // print("\nGenerated signature: " . $sig . "\n");
        return $sig;
    }

    /**
     * Make a raw API request without authentication handling.
     *
     * @param string $method HTTP request method
     * @param string $url Full URL to request
     * @param string|null $body HTTP request body string
     * @param array $headers HTTP request headers
     * @return mixed Decoded JSON response, or raw string
     */
    public function raw_request($method, $url, $body = null, $headers = []) {
        $url = 'https://' . $this->_host . $url;

        $curl = curl_init();
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        $headers = [];
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, function($_, $header) use (&$headers) {
            $len = strlen($header);
            $parts = explode(':', $header, 2);

            // Ignore lines that aren't valid headers (like the HTTP status line)
            if (count($parts) < 2) return $len;

            $headers[trim($parts[0])] = trim($parts[1]);
            return $len;
        });
        curl_setopt($curl, CURLOPT_URL, $url);
        $response = curl_exec($curl);

        $decoded = json_decode($response, true);
        return $decoded !== null ? $decoded : $response;
    }

    /**
     * Make a raw API request without authentication handling.
     *
     * @param string $method HTTP request method
     * @param string $url Full URL to request
     * @param string|null $body HTTP request body string
     * @param array $headers HTTP request headers
     * @return mixed List containing headers array and second, decoded JSON response, or raw string
     */
    public function s3_request($method, $url, $body = null, $headers = []) {
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        $headers = [];
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, function($_, $header) use (&$headers) {
            $len = strlen($header);
            $parts = explode(':', $header, 2);

            // Ignore lines that aren't valid headers (like the HTTP status line)
            if (count($parts) < 2) return $len;

            $headers[trim($parts[0])] = trim($parts[1]);
            return $len;
        });
        curl_setopt($curl, CURLOPT_URL, $url);
        $response = curl_exec($curl);

        print("Raw response from " . $method . " " . $url . ":\n");
        print_r($response);
        print("\n");

        $decoded = json_decode($response, true);
        return [$headers, $decoded !== null ? $decoded : $response];
    }

    /**
     * Make an authenticated API request.
     *
     * @param string $method HTTP request method
     * @param string $path API endpoint path (e.g. "/api/v1/media")
     * @param array|null $body Request body (will be JSON encoded)
     * @param array $headers Additional HTTP request headers
     * @param array|null $query_params Query parameters to append to the URL
     * @return mixed
     */
    public function request($method, $path, $body = null, $headers = [], $query_params = null) {
        $upper_method = strtoupper($method);

        // Determine what data to sign: body for POST/PUT/PATCH, query params for others
        if (in_array($upper_method, ['POST', 'PUT', 'PATCH'])) {
            $sig_data = $body !== null ? $body : (object)[];
        } else {
            $sig_data = $query_params !== null ? $query_params : (object)[];
            // make sure all values in $sig_data are strings
            foreach ($sig_data as $key => $value) {
                if (!is_string($value)) {
                    $sig_data[$key] = json_encode($value, self::JSON_FLAGS);
                }
            }
        }

        $sig_json = json_encode($sig_data, self::JSON_FLAGS);
        $sig = $this->_generate_signature($sig_json);

        $headers[] = "Host: " . $this->_host;
        $headers[] = "api-key: " . $this->_api_key;
        $headers[] = "sig: " . $sig;
        $headers[] = "Content-Type: application/json";
        $headers[] = "User-Agent: excoplatform_client-php/" . $this->_version;

        $encoded_body = null;
        if ($body !== null) {
            $encoded_body = json_encode($body, self::JSON_FLAGS);
        }
        if ($query_params !== null) {
            $path .= "?" . http_build_query($query_params);
        }
        return $this->raw_request($method, $path, $encoded_body, $headers);
    }
}

class _ScopedClient {

    protected $_client;

    public function __construct($client) {
        $this->_client = $client;
    }

    protected function _validate_id($id) {
        if (!is_string($id) || !preg_match('/^[a-z0-9-]+$/i', $id)) {
            throw new Exception('Invalid ID format');
        }
    }
}

/**
 * Client for the Ex.co Media API.
 * Base URL: https://external.ex.co/api/v1/media
 */
class _MediaClient extends _ScopedClient {

    public $Upload;

    public function __construct($client) {
        parent::__construct($client);
        $this->Upload = new _UploadClient($client);
    }

    /**
     * List media objects.
     * GET /api/v1/media?categories={categories}&q={search_query}&fromDate={from_date}&toDate={to_date}&sort={field}&order={asc|desc}&offset={offset}&limit={limit}
     *
     * @param array|null $query_params Supported params: categories, q, fromDate, toDate,
     *                                  sort, order, offset, limit
     * @return mixed
     */
    public function list($query_params = null) {
        return $this->_client->request(
            "GET",
            "/api/v1/media",
            null,
            [],
            $query_params
        );
    }

   /**
     * Search media objects by title.
     * GET /api/v1/media/title-search?title={title}&limit={limit}
     *
     * @param array|null $query_params Supported params: title, categories, cursor, limit,
     *                                  sort, order
     * @return mixed
     */
    public function title_search($query_params = null) {
        return $this->_client->request(
            "GET",
            "/api/v1/media/title-search",
            null,
            [],
            $query_params
        );
    }

    /**
     * Create a media object from an external URL.
     * POST /api/v1/media
     *
     * @param array $body Must include 'mediaData' and 'videoSpecMeta' objects
     * @param array|null $query_params
     * @return mixed
     */
    public function create($body = null) {
        return $this->_client->request(
            "POST",
            "/api/v1/media",
            $body,
            [],
            null
        );
    }

    /**
     * Get a media object by ID.
     * GET /api/v1/media?id={media_id}
     *
     * @param string $media_id
     * @return mixed
     */
    public function get($media_id) {
        $this->_validate_id($media_id);
        return $this->_client->request(
            "GET",
            "/api/v1/media",
            null,
            [],
            ["id" => $media_id]
        );
    }

    /**
     * Update a media object.
     * PATCH /api/v1/media/{media_id}
     *
     * @param string $media_id
     * @param array $body Must include 'videoSpecMeta' object
     * @param array|null $query_params
     * @return mixed
     */
    public function update($media_id, $body) {
        $this->_validate_id($media_id);
        /*
        * Example body object:
        *     {
        *           "id": "string",
        *           "videoSpecMeta": {
        *               "title": "string",
        *               "description": "string",
        *               "author": "string",
        *               "credit": "string",
        *               "caption": "string",
        *               "link": "string",
        *               "tags": [
        *                   "string"
        *               ],
        *               "locale": "en-US",
        *               "category": [
        *                   "entertainment"
        *               ],
        *               "pubDate": "2023-03-05T12:52:29.213Z",
        *               "availabilityStartAt": "2024-05-14T13:11:19.044Z",
        *               "externalId": "string"
        *           }
        *     }
        */
        return $this->_client->request(
            "PATCH",
            "/api/v1/media/" . $media_id,
            $body,
            [],
            null
        );
    }

    /**
     * Delete a media object.
     * DELETE /api/v1/media/{media_id}
     *
     * @param string $media_id
     * @return mixed
     */
    public function delete($media_id) {
        $this->_validate_id($media_id);
        return $this->_client->request(
            "DELETE",
            "/api/v1/media/" . $media_id,
            null,
            [],
            null
        );
    }

    /**
     * Re-upload a media object from a new external URL.
     * PUT /api/v1/media/{media_id}/reupload
     *
     * @param string $media_id
     * @param array $body Must include 'mediaData' object
     * @param array|null $query_params
     * @return mixed
     */
    public function reupload($media_id, $body) {
        /*
        * Example body object:
        *     {
        *           "id": "string",
        *           "mediaData": {
        *               "provider": "external",
        *               "mimeType": "video/mp4",
        *               "originalVideoUrl": "string",
        *               "poster": "string",
        *               "height": 0,
        *               "width": 0
        *           }
        *     }
        */
        $this->_validate_id($media_id);
        return $this->_client->request(
            "PUT",
            "/api/v1/media/" . $media_id . "/reupload",
            $body,
            [],
            null
        );
    }
}

class _UploadClient extends _ScopedClient {

    public $Multipart;

    public function __construct($client) {
        parent::__construct($client);
        $this->Multipart = new _MultipartClient($client);
    }
}

class _MultipartClient extends _ScopedClient {

    public function init($body) {
        return $this->_client->request(
            "POST",
            "/api/v1/media/upload/multipart/init",
            $body,
            [],
            null
        );
    }

    /**
     * Get a presigned upload URL for a specific part. Part numbers start at 1.
     * GET /api/v1/media/upload/multipart/part-url?key=<key>&uploadId=<uploadId>&partNumber=<n>&checksum=<base64Sha256>&size=<bytes>
     * 
     * @param array $query_params Must include 'key', 'uploadId', 'partNumber', 'checksum', and 'size'
     * @return mixed
     */
    public function part_url($body, $query_params = null) {
        return $this->_client->request(
            "GET",
            "/api/v1/media/upload/multipart/part-url",
            $body,
            [],
            $query_params
        );
    }

    /**
     * Confirm that a part was successfully uploaded to the presigned URL.
     * POST /api/v1/media/upload/multipart/part/confirm
     * 
     * @param array $body Must include 'key', 'uploadId', 'partNumber', 'etag', 'size', and 'checksum'
     * @return mixed
     */
    public function part_confirm($body) {
        return $this->_client->request(
            "POST",
            "/api/v1/media/upload/multipart/part/confirm",
            $body,
            [],
            null
        );
    }

    public function part_upload($url, $data) {
        $headers = [
            "Content-Type: application/octet-stream",
        ];
        return $this->_client->s3_request(
            "PUT",
            $url,
            $data,
            $headers
        );
    }

    public function part_fail($body) {
        return $this->_client->request(
            "POST",
            "/api/v1/media/upload/multipart/part/fail",
            $body,
            [],
            null
        );
    }

    public function abort($body) {
        return $this->_client->request(
            "POST",
            "/api/v1/media/upload/multipart/abort",
            $body,
            [],
            null
        );
    }

    /**
     * Check the status of a multipart upload, including which parts have been successfully uploaded.
     * GET /api/v1/media/multipart/status?key=<key>&uploadId=<uploadId>
     *
     * @param array $query_params Must include 'key' and 'uploadId'
     * @return mixed
     */
    public function status($body, $query_params = null) {
        return $this->_client->request(
            "GET",
            "/api/v1/media/upload/multipart/status",
            $body,
            [],
            $query_params
        );
    }

    public function complete($body) {
        return $this->_client->request(
            "POST",
            "/api/v1/media/upload/multipart/complete",
            $body,
            [],
            null
        );
    }
}

/**
 * Client for creating and updating static playlists.
 */
class _StaticPlaylistClient extends _ScopedClient {

    /**
     * Create a static playlist.
     * POST /api/v1/playlists/static
     *
     * @param array $body Must include 'name' and 'videos'; optionally 'order'
     * @param array|null $query_params
     * @return mixed
     */
    public function create($body = null) {
        return $this->_client->request(
            "POST",
            "/api/v1/playlists/static",
            $body,
            [],
            null
        );
    }

    /**
     * Update a static playlist.
     * PATCH /api/v1/playlists/static/{playlist_id}
     *
     * @param string $playlist_id
     * @param array $body Supports 'name' and/or 'order'
     * @param array|null $query_params
     * @return mixed
     */
    public function update($playlist_id, $body) {
        return $this->_client->request(
            "PATCH",
            "/api/v1/playlists/static/" . $playlist_id,
            $body,
            [],
            null
        );
    }
}

/**
 * Client for creating and updating dynamic playlists.
 */
class _DynamicPlaylistClient extends _ScopedClient {

    /**
     * Create a dynamic playlist.
     * POST /api/v1/playlists/dynamic
     *
     * @param array $body Must include 'name', 'source', and 'filter'
     * @param array|null $query_params
     * @return mixed
     */
    public function create($body = null) {
        return $this->_client->request(
            "POST",
            "/api/v1/playlists/dynamic",
            $body,
            [],
            null
        );
    }

    /**
     * Update a dynamic playlist.
     * PATCH /api/v1/playlists/dynamic/{playlist_id}
     *
     * @param string $playlist_id
     * @param array $body Must include 'filter' object (may be empty)
     * @param array|null $query_params
     * @return mixed
     */
    public function update($playlist_id, $body) {
        return $this->_client->request(
            "PATCH",
            "/api/v1/playlists/dynamic/" . $playlist_id,
            $body,
            [],
            null
        );
    }
}

/**
 * Client for the Ex.co Playlist API.
 * Base URL: https://external.ex.co/api/v1/playlists
 */
class _PlaylistsClient extends _ScopedClient {

    public $Static;
    public $Dynamic;

    public function __construct($client) {
        parent::__construct($client);
        $this->Static = new _StaticPlaylistClient($client);
        $this->Dynamic = new _DynamicPlaylistClient($client);
    }

    /**
     * Get a playlist by ID.
     * GET /api/v1/playlists/{playlist_id}
     *
     * @param string $playlist_id
     * @param array|null $query_params
     * @return mixed
     */
    public function get($playlist_id, $query_params = null) {
        return $this->_client->request(
            "GET",
            "/api/v1/playlists/" . $playlist_id,
            null,
            [],
            $query_params
        );
    }

    /**
     * List playlist objects.
     * GET /api/v1/playlists?skip={offset}&size={limit}
     *
     * @param array|null $query_params Supported params: skip, size
     * @return mixed
     */
    public function list($query_params = null) {
        return $this->_client->request(
            "GET",
            "/api/v1/playlists",
            null,
            [],
            $query_params
        );
    }

    /**
     * Delete a playlist.
     * DELETE /api/v1/playlists/{playlist_id}
     *
     * @param string $playlist_id
     * @param array|null $query_params
     * @return mixed
     */
    public function delete($playlist_id, $query_params = null) {
        return $this->_client->request(
            "DELETE",
            "/api/v1/playlists/" . $playlist_id,
            null,
            [],
            $query_params
        );
    }
}
?>
