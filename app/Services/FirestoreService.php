<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Minimal Firestore writer using service account JWT exchange and REST API.
 *
 * Requires a Google service account JSON placed at the path configured by
 * FIREBASE_SERVICE_ACCOUNT environment variable or storage/firebase-service-account.json
 */
class FirestoreService
{
    protected static function serviceAccountPath(): ?string
    {
        return env('FIREBASE_SERVICE_ACCOUNT') ?: storage_path('firebase-service-account.json');
    }

    protected static function getServiceAccount(): ?array
    {
        $path = self::serviceAccountPath();
        if (!file_exists($path)) {
            Log::warning('Firestore service account file not found: ' . $path);
            return null;
        }

        $json = json_decode(file_get_contents($path), true);
        return is_array($json) ? $json : null;
    }

    protected static function base64UrlEncode(string $input): string
    {
        return rtrim(strtr(base64_encode($input), '+/', '-_'), '=');
    }

    protected static function getAccessToken(): ?string
    {
        $sa = self::getServiceAccount();
        if (!$sa) return null;

        $now = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $aud = 'https://oauth2.googleapis.com/token';

        $claims = [
            'iss' => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/datastore https://www.googleapis.com/auth/cloud-platform',
            'aud' => $aud,
            'exp' => $now + 3600,
            'iat' => $now,
        ];

        $jwt = self::base64UrlEncode(json_encode($header)) . '.' . self::base64UrlEncode(json_encode($claims));

        $privateKey = $sa['private_key'] ?? null;
        if (!$privateKey) {
            Log::error('Firestore service account missing private_key');
            return null;
        }

        $signature = '';
        $ok = openssl_sign($jwt, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (!$ok) {
            Log::error('Failed to sign JWT for Firestore access token');
            return null;
        }

        $assertion = $jwt . '.' . self::base64UrlEncode($signature);

        $resp = @file_get_contents('https://oauth2.googleapis.com/token', false, stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => http_build_query([
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $assertion,
                ], '', '&'),
                'timeout' => 10,
            ],
        ]));

        if (!$resp) {
            Log::error('Empty response requesting Firestore access token');
            return null;
        }

        $data = json_decode($resp, true);
        return $data['access_token'] ?? null;
    }

    /**
     * Why the last Firestore call did not go through, if it did not.
     * Lets the admin UI tell "Firestore is not configured" apart from
     * "the write was rejected", instead of silently dropping the meal.
     */
    protected static ?string $lastError = null;

    public static function lastError(): ?string
    {
        return static::$lastError;
    }

    public static function isConfigured(): bool
    {
        $sa = self::getServiceAccount();

        return is_array($sa) && !empty($sa['client_email']) && !empty($sa['private_key']);
    }

    /**
     * The service account decides which project meals are written to. If that
     * differs from the project the app is configured for, every write succeeds
     * and no meal ever appears in the app.
     */
    public static function projectMismatch(): ?array
    {
        $sa = self::getServiceAccount();
        $serviceAccountProject = $sa['project_id'] ?? null;
        $appProject = config('services.firebase.web.projectId') ?: env('FIREBASE_PROJECT_ID');

        if (!$serviceAccountProject || !$appProject) {
            return null;
        }

        if ($serviceAccountProject === $appProject) {
            return null;
        }

        return ['service_account' => $serviceAccountProject, 'app' => $appProject];
    }

    /**
     * Run the query the app runs for its menu: available meals, newest first.
     * Reading a document by path (what probe() did before) proves nothing about
     * whether the app's listener will see it, so ask Firestore the same question
     * the app asks.
     */
    /**
     * Run the query the app's menu listener runs and return the document ids.
     *
     * $availableOnly = null lists every meal newest-first, which needs no
     * composite index. Passing true adds the availability filter, and that
     * combination is what Firestore demands an index for, so the two are
     * checked separately: a failing filtered query must not be mistaken for a
     * broken write.
     */
    public static function mealsVisibleToApp(int $limit = 10, ?bool $availableOnly = null): array
    {
        $sa = self::getServiceAccount();
        $projectId = $sa['project_id'] ?? env('FIREBASE_PROJECT_ID');
        if (!$sa || !$projectId) {
            return ['ok' => false, 'error' => 'No service account or project id', 'ids' => []];
        }

        $token = self::getAccessToken();
        if (!$token) {
            return ['ok' => false, 'error' => 'No Google access token', 'ids' => []];
        }

        $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents:runQuery";

        $query = [
            'from' => [['collectionId' => 'montego_meals']],
            'orderBy' => [['field' => ['fieldPath' => 'createdAt'], 'direction' => 'DESCENDING']],
            'limit' => $limit,
        ];

        if ($availableOnly === true) {
            $query['where'] = ['fieldFilter' => [
                'field' => ['fieldPath' => 'available'],
                'op' => 'EQUAL',
                'value' => ['booleanValue' => true],
            ]];
        }

        [$status, $decoded] = self::httpJson('POST', $url, $token, json_encode(['structuredQuery' => $query]));

        if ($status !== 200 || !is_array($decoded)) {
            $text = self::errorText($decoded) ?: 'Firestore rejected the query without a message';
            return ['ok' => false, 'error' => $text . " (HTTP {$status})", 'ids' => []];
        }

        $ids = [];
        foreach ($decoded as $row) {
            if (isset($row['error'])) {
                $text = self::errorText(['error' => $row['error']]) ?: 'Firestore rejected the query';
                return ['ok' => false, 'error' => $text, 'ids' => []];
            }
            if (!empty($row['document']['name'])) {
                $ids[] = basename($row['document']['name']);
            }
        }

        return ['ok' => true, 'error' => null, 'ids' => $ids];
    }

    /**
     * Firestore reports query errors as either {error:{...}} or [{error:{...}}],
     * and puts the index-creation link in details[].metadata. All of it is
     * worth showing: the message alone rarely says what to do.
     */
    private static function errorText($decoded): string
    {
        $error = null;

        if (is_array($decoded)) {
            if (isset($decoded['error']) && is_array($decoded['error'])) {
                $error = $decoded['error'];
            } elseif (isset($decoded[0]['error']) && is_array($decoded[0]['error'])) {
                $error = $decoded[0]['error'];
            }
        }

        if (!$error) {
            return '';
        }

        $text = implode(': ', array_filter([$error['status'] ?? null, $error['message'] ?? null]));

        foreach ((array) ($error['details'] ?? []) as $detail) {
            if (!is_array($detail)) {
                continue;
            }
            foreach ((array) ($detail['metadata'] ?? []) as $value) {
                if (is_string($value) && str_contains($value, 'http')) {
                    $text .= ' | Create the index here: ' . $value;
                }
            }
        }

        return trim($text);
    }

    /**
     * Write order document to Firestore 'montego_orders' collection.
     * Uses order id as document name if no firebase_id present.
     */
    public static function writeOrder(array $orderData, ?string $docId = null): bool
    {
        $sa = self::getServiceAccount();
        if (!$sa) return false;

        $projectId = $sa['project_id'] ?? env('FIREBASE_PROJECT_ID');
        if (!$projectId) {
            Log::error('Firestore project id not found in service account or FIREBASE_PROJECT_ID');
            return false;
        }

        $token = self::getAccessToken();
        if (!$token) return false;

        $docId = $docId ?: ('order-' . ($orderData['id'] ?? Str::random(8)));

        // Write to two collections to support admin UI and mobile app listeners.
        $collections = ['orders', 'montego_orders'];

        // Convert simple PHP array to Firestore document fields (string/number/bool)
        $fields = [];
        foreach ($orderData as $k => $v) {
            if (is_null($v)) continue;
            if (is_bool($v)) {
                $fields[$k] = ['booleanValue' => $v];
            } elseif (is_int($v)) {
                $fields[$k] = ['integerValue' => (string) $v];
            } elseif (is_numeric($v)) {
                $fields[$k] = ['doubleValue' => (float) $v];
            } elseif (is_array($v)) {
                // store arrays as mapValue with fields by index
                $fields[$k] = ['arrayValue' => ['values' => array_map(function ($item) {
                    return ['stringValue' => json_encode($item)];
                }, $v)]];
            } else {
                $fields[$k] = ['stringValue' => (string) $v];
            }
        }

        $body = json_encode(['fields' => $fields]);

        $opts = [
            'http' => [
                'method' => 'PATCH',
                'header' => "Content-Type: application/json\r\nAuthorization: Bearer {$token}\r\n",
                'content' => $body,
                'timeout' => 10,
            ],
        ];

        $allOk = true;
        foreach ($collections as $collection) {
            $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/{$collection}/" . urlencode($docId);
            $result = @file_get_contents($url, false, stream_context_create($opts));
            if (!$result) {
                Log::error('Failed to write order to Firestore', ['collection' => $collection, 'url' => $url, 'body' => $body]);
                $allOk = false;
            } else {
                Log::info('Wrote order to Firestore', ['collection' => $collection, 'docId' => $docId]);
            }
        }

        return $allOk;
    }

    /**
     * Recursively convert a PHP value into a Firestore REST API "value" object.
     * Handles nested arrays (as Firestore arrayValue) and associative arrays (as mapValue),
     * unlike the flat encoder used in writeOrder().
     */
    protected static function encodeValue($v): array
    {
        if (is_null($v)) {
            return ['nullValue' => null];
        }
        if (is_bool($v)) {
            return ['booleanValue' => $v];
        }
        if (is_int($v)) {
            return ['integerValue' => (string) $v];
        }
        if (is_float($v)) {
            return ['doubleValue' => $v];
        }
        if (is_array($v)) {
            // A single-key array that names a Firestore value type is already
            // encoded (e.g. ['timestampValue' => '...']). Wrapping it again
            // stored a MAP named timestampValue instead of a real Timestamp,
            // and Firestore queries that order by that field then skip the
            // document entirely.
            if (count($v) === 1) {
                $key = array_key_first($v);
                if (in_array($key, [
                    'nullValue', 'booleanValue', 'integerValue', 'doubleValue',
                    'timestampValue', 'stringValue', 'bytesValue', 'referenceValue',
                    'geoPointValue', 'arrayValue', 'mapValue',
                ], true)) {
                    return $v;
                }
            }

            $isAssoc = count($v) > 0 && array_keys($v) !== range(0, count($v) - 1);
            if ($isAssoc) {
                $fields = [];
                foreach ($v as $k => $val) {
                    $fields[$k] = self::encodeValue($val);
                }
                return ['mapValue' => ['fields' => $fields]];
            }
            return ['arrayValue' => ['values' => array_map(
                fn($item) => self::encodeValue($item),
                $v
            )]];
        }
        return ['stringValue' => (string) $v];
    }

    protected static function encodeFields(array $data): array
    {
        $fields = [];
        foreach ($data as $k => $v) {
            if (is_null($v)) continue;
            $fields[$k] = self::encodeValue($v);
        }
        return $fields;
    }

    /**
     * Write (create or update) a meal document in Firestore's 'montego_meals' collection.
     */
    public static function writeMeal(array $mealData, ?string $docId = null): ?string
    {
        static::$lastError = null;

        $sa = self::getServiceAccount();
        if (!$sa) {
            static::$lastError = 'Firestore service account file not found at '
                . (self::serviceAccountPath() ?: 'storage/firebase-service-account.json')
                . '. The meal was saved here but cannot reach the app until it is uploaded.';
            return null;
        }

        $projectId = $sa['project_id'] ?? env('FIREBASE_PROJECT_ID');
        if (!$projectId) {
            static::$lastError = 'Firestore project id is missing from the service account and FIREBASE_PROJECT_ID.';
            Log::error('Firestore project id not found in service account or FIREBASE_PROJECT_ID');
            return null;
        }

        $token = self::getAccessToken();
        if (!$token) {
            static::$lastError = 'Could not obtain a Google access token for Firestore. Check the service account private key and that outbound HTTPS to oauth2.googleapis.com is allowed.';
            return null;
        }

        $isNew = empty($docId);
        $docId = $docId ?: ('meal-' . Str::random(16));

        $fields = self::encodeFields($mealData);

        // customizationGroups/toppingOptions are always maps in the schema, even when empty.
        // encodeValue() cannot tell an empty "map" from an empty "list", so force it here.
        foreach (['customizationGroups', 'toppingOptions'] as $mapField) {
            if (array_key_exists($mapField, $mealData) && empty($mealData[$mapField])) {
                $fields[$mapField] = ['mapValue' => ['fields' => new \stdClass()]];
            }
        }
        $body = json_encode(['fields' => $fields]);

        $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/montego_meals/" . urlencode($docId);

        $opts = [
            'http' => [
                'method' => 'PATCH',
                'header' => "Content-Type: application/json\r\nAuthorization: Bearer {$token}\r\n",
                'content' => $body,
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ];

        $result = @file_get_contents($url, false, stream_context_create($opts));
        $status = self::lastHttpStatus($http_response_header ?? []);

        if ($result === false || $status >= 300) {
            static::$lastError = 'Firestore rejected the meal write (HTTP ' . $status . ').';
            Log::error('Failed to write meal to Firestore', [
                'docId' => $docId,
                'status' => $status,
                'response' => $result,
                'body' => $body,
            ]);
            return null;
        }

        Log::info('Wrote meal to Firestore', ['docId' => $docId, 'isNew' => $isNew]);
        return $docId;
    }

    /**
     * Delete a meal document from Firestore's 'montego_meals' collection.
     */
    public static function deleteMeal(string $docId): bool
    {
        $sa = self::getServiceAccount();
        if (!$sa) return false;

        $projectId = $sa['project_id'] ?? env('FIREBASE_PROJECT_ID');
        if (!$projectId) return false;

        $token = self::getAccessToken();
        if (!$token) return false;

        $url = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/montego_meals/" . urlencode($docId);

        $opts = [
            'http' => [
                'method' => 'DELETE',
                'header' => "Authorization: Bearer {$token}\r\n",
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ];

        $result = @file_get_contents($url, false, stream_context_create($opts));
        $status = self::lastHttpStatus($http_response_header ?? []);

        if ($result === false || $status >= 300) {
            Log::error('Failed to delete meal from Firestore', ['docId' => $docId, 'status' => $status]);
            return false;
        }

        Log::info('Deleted meal from Firestore', ['docId' => $docId]);
        return true;
    }

    protected static function lastHttpStatus(array $headers): int
    {
        if (empty($headers)) return 0;
        if (preg_match('#HTTP/\S+\s+(\d+)#', $headers[0], $m)) {
            return (int) $m[1];
        }
        return 0;
    }

    /**
     * One-shot diagnostic for the live server: proves whether meals can reach
     * the app at all. Writes a throwaway document to montego_meals, reads it
     * back, checks that createdAt is a real Timestamp, then deletes it.
     *
     * This exists because the publish path depends on files and outbound HTTPS
     * that cannot be checked from anywhere except the server itself.
     */
    public static function probe(): array
    {
        $steps = [];
        $ok = true;

        $path = self::serviceAccountPath();
        $hasFile = $path && file_exists($path);
        $steps[] = [
            'step' => 'Service account file',
            'ok' => $hasFile,
            'detail' => $hasFile ? $path : 'Not found at ' . ($path ?: 'storage/firebase-service-account.json'),
        ];

        if (!$hasFile) {
            return ['ok' => false, 'steps' => $steps, 'summary' => 'Meals cannot reach the app: the service account file is missing.'];
        }

        $sa = self::getServiceAccount();
        $projectId = $sa['project_id'] ?? env('FIREBASE_PROJECT_ID');
        $steps[] = [
            'step' => 'Project id',
            'ok' => (bool) $projectId,
            'detail' => $projectId ?: 'Missing from the service account and FIREBASE_PROJECT_ID',
        ];

        if (!$projectId) {
            return ['ok' => false, 'steps' => $steps, 'summary' => 'Meals cannot reach the app: no Firestore project id.'];
        }

        $mismatch = self::projectMismatch();
        $steps[] = [
            'step' => 'Service account writes to the app project',
            'ok' => $mismatch === null,
            'detail' => $mismatch
                ? "The service account belongs to '{$mismatch['service_account']}' but the app is configured for '{$mismatch['app']}'. Writes land in the wrong project, so new meals never reach the app."
                : "Yes, both are '{$projectId}'",
        ];

        if ($mismatch) {
            $ok = false;
        }

        $token = self::getAccessToken();
        $steps[] = [
            'step' => 'Google access token',
            'ok' => (bool) $token,
            'detail' => $token
                ? 'Obtained (the private key signs correctly and HTTPS to Google works)'
                : 'Failed. Check the private key and that outbound HTTPS to oauth2.googleapis.com is allowed.',
        ];

        if (!$token) {
            return ['ok' => false, 'steps' => $steps, 'summary' => 'Meals cannot reach the app: Google refused the credentials.'];
        }

        $base = "https://firestore.googleapis.com/v1/projects/{$projectId}/databases/(default)/documents/montego_meals";
        $docId = 'probe-' . Str::lower(Str::random(12));
        $url = $base . '/' . urlencode($docId);

        $body = json_encode(['fields' => [
            'name' => ['stringValue' => 'Connection probe'],
            'createdAt' => ['timestampValue' => now()->toAtomString()],
        ]]);

        [$status, $decoded] = self::httpJson('PATCH', $url, $token, $body);
        $steps[] = [
            'step' => 'Write a test meal',
            'ok' => $status >= 200 && $status < 300,
            'detail' => $status >= 200 && $status < 300 ? 'Accepted' : 'HTTP ' . $status . ' ' . self::shortError($decoded),
        ];

        if ($status < 200 || $status >= 300) {
            $ok = false;
        }

        if ($ok) {
            [$readStatus, $read] = self::httpJson('GET', $url, $token);
            $createdAt = $read['fields']['createdAt'] ?? null;
            $isTimestamp = is_array($createdAt) && array_key_exists('timestampValue', $createdAt);

            $steps[] = [
                'step' => 'Read it back',
                'ok' => $readStatus === 200,
                'detail' => $readStatus === 200 ? 'Document found' : 'HTTP ' . $readStatus,
            ];
            $steps[] = [
                'step' => 'createdAt field type',
                'ok' => $isTimestamp,
                'detail' => $isTimestamp
                    ? 'Timestamp (the app can sort by it)'
                    : 'Not a Timestamp (' . json_encode($createdAt) . '). The app will skip this meal in ordered queries.',
            ];

            if (!$isTimestamp) {
                $ok = false;
            }
        }

        [$delStatus] = self::httpJson('DELETE', $url, $token);
        $steps[] = [
            'step' => 'Delete the test meal',
            'ok' => $delStatus >= 200 && $delStatus < 300,
            'detail' => $delStatus >= 200 && $delStatus < 300 ? 'Cleaned up' : 'HTTP ' . $delStatus,
        ];

        // Newest first, no filter: this needs no composite index, so a failure
        // here is a real problem rather than a missing index.
        $visible = self::mealsVisibleToApp(10);
        $steps[] = [
            'step' => 'Menu documents, newest first',
            'ok' => $visible['ok'],
            'detail' => $visible['ok']
                ? (count($visible['ids']) . ' meal(s) returned' . ($visible['ids'] ? ': ' . implode(', ', array_slice($visible['ids'], 0, 5)) : ' (no meal has a createdAt yet)'))
                : 'Query failed: ' . $visible['error'],
        ];

        if (!$visible['ok']) {
            $ok = false;
        }

        // The same query with the availability filter. Firestore wants a
        // composite index for that combination, so a failure is reported here
        // but does not condemn the write.
        $filtered = self::mealsVisibleToApp(10, true);
        $steps[] = [
            'step' => 'Same query with the available filter',
            'ok' => $filtered['ok'],
            'detail' => $filtered['ok']
                ? (count($filtered['ids']) . ' meal(s) returned')
                : 'Query failed: ' . $filtered['error'],
        ];

        return [
            'ok' => $ok,
            'steps' => $steps,
            'visible_meal_ids' => $visible['ids'],
            'summary' => $ok
                ? 'Firestore is reachable from this server and the newest-first meal stream the app listens to returns ' . count($visible['ids']) . ' meal(s).'
                : 'Firestore is reachable but something above failed. See the step marked as failed.',
        ];
    }

    private static function shortError($decoded): string
    {
        if (is_array($decoded) && isset($decoded['error']['message'])) {
            return (string) $decoded['error']['message'];
        }

        return '';
    }

    private static function httpJson(string $method, string $url, string $token, ?string $body = null): array
    {
        $opts = [
            'http' => [
                'method' => $method,
                'header' => "Content-Type: application/json\r\nAuthorization: Bearer {$token}\r\n",
                'timeout' => 15,
                'ignore_errors' => true,
            ],
        ];

        if ($body !== null) {
            $opts['http']['content'] = $body;
        }

        $result = @file_get_contents($url, false, stream_context_create($opts));
        $status = self::lastHttpStatus($http_response_header ?? []);

        return [$status, json_decode((string) $result, true)];
    }
}
