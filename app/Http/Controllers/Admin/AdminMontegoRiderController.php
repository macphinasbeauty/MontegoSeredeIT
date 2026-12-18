<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Server-side proxy for Montego Foods rider actions that live in the Node API.
 *
 * The admin page used to call the Node API straight from the browser with a
 * shared secret pasted into the Blade file, which meant anyone who viewed the
 * page source could delete riders. The secret now stays on the server and the
 * browser only talks to these authenticated routes.
 */
class AdminMontegoRiderController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'admin']);
    }

    /**
     * Permanently delete a rider (account, documents and data).
     */
    public function destroy(string $uid)
    {
        return $this->callNodeApi('riders/' . rawurlencode($uid) . '/delete');
    }

    private function callNodeApi(string $path)
    {
        $base = rtrim((string) config('services.montego_api.base_url'), '/');
        $secret = (string) config('services.montego_api.secret');

        if ($secret === '') {
            Log::warning('Montego API secret is not configured; rider action refused.', ['path' => $path]);

            return response()->json([
                'success' => false,
                'message' => 'The Montego API secret is not configured on the server, so this action cannot run.',
            ], 503);
        }

        try {
            $response = Http::withToken($secret)
                ->acceptJson()
                ->timeout(25)
                ->post($base . '/montego/' . ltrim($path, '/'));
        } catch (ConnectionException $e) {
            Log::error('Montego API unreachable', ['path' => $path, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Could not reach the Montego API. Try again in a moment.',
            ], 502);
        }

        $payload = $response->json();

        if (!is_array($payload)) {
            $payload = [
                'success' => $response->successful(),
                'message' => $response->successful() ? 'Done.' : 'The Montego API returned an unexpected response.',
            ];
        }

        return response()->json($payload, $response->status());
    }
}
