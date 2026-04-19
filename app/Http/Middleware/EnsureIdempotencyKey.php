<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\IdempotencyKey;
use Illuminate\Support\Facades\Log;

class EnsureIdempotencyKey
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $key = $request->header('Idempotency-Key') ?? $request->input('idempotency_key');

            // ✅ Always return JSON 422 if missing
            if (!$key) {
                return response()->json(['message' => 'Idempotency key required'], 422);
            }

            // ✅ Try to find existing key record
            $record = IdempotencyKey::where('key', $key)->first();

            if ($record && $record->response_body) {
                // Return stored response body directly (idempotent)
                return response()->json($record->response_body, 200);
            }

            // ✅ If no record, create placeholder to reserve the key
            if (!$record) {
                IdempotencyKey::create([
                    'key' => $key,
                    'request_hash' => hash('sha256', json_encode($request->except(['idempotency_key']))),
                    'response_body' => null,
                ]);
            }

            // ✅ Continue request pipeline
            $response = $next($request);

            // After the response, optionally store it if success
            if ($response->isSuccessful() || $response->isRedirection()) {
                IdempotencyKey::updateOrCreate(
                    ['key' => $key],
                    [
                        'response_body' => json_decode($response->getContent(), true),
                        'request_hash' => hash('sha256', json_encode($request->except(['idempotency_key']))),
                    ]
                );
            }

            return $response;

        } catch (\Throwable $e) {
            Log::error('Idempotency middleware error: '.$e->getMessage());
            return response()->json(['message' => 'Internal middleware error'], 500);
        }
    }
}
