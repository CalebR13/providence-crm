<?php

namespace App\Services;

use App\Models\IntegrationCredential;
use App\Models\IntegrationIdempotencyKey;
use App\Support\IntegrationApiResponse;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IntegrationIdempotencyService
{
    public function handle(Request $request, string $operation, Closure $callback): JsonResponse
    {
        $key = $request->header('Idempotency-Key');

        if (! is_string($key) || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,199}$/', $key)) {
            return IntegrationApiResponse::error(
                $request,
                400,
                'invalid_idempotency_key',
                'Idempotency-Key is required and must be 8-200 safe characters.'
            );
        }

        /** @var IntegrationCredential $credential */
        $credential = $request->attributes->get('integration_credential');
        $keyHash = hash('sha256', $key);
        $requestHash = hash('sha256', $request->getContent());

        return DB::transaction(function () use ($credential, $operation, $keyHash, $requestHash, $callback): JsonResponse {
            IntegrationCredential::query()->whereKey($credential->id)->lockForUpdate()->firstOrFail();

            $existing = IntegrationIdempotencyKey::query()
                ->where('integration_credential_id', $credential->id)
                ->where('operation', $operation)
                ->where('key_hash', $keyHash)
                ->first();

            if ($existing) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    $request = request();

                    return IntegrationApiResponse::error(
                        $request,
                        409,
                        'idempotency_conflict',
                        'This Idempotency-Key was already used with a different request body.'
                    );
                }

                $body = $existing->response_body;
                $body['request_id'] = IntegrationApiResponse::requestId(request());
                $response = response()->json($body, $existing->response_status);
                $response->headers->set('Idempotency-Replayed', 'true');
                $revision = data_get($existing->response_body, 'data.source_revision');
                if (is_string($revision)) {
                    $response->headers->set('ETag', '"'.$revision.'"');
                }

                return $response;
            }

            /** @var JsonResponse $response */
            $response = $callback();

            if ($response->isSuccessful()) {
                IntegrationIdempotencyKey::query()->create([
                    'integration_credential_id' => $credential->id,
                    'operation' => $operation,
                    'key_hash' => $keyHash,
                    'request_hash' => $requestHash,
                    'response_status' => $response->getStatusCode(),
                    'response_body' => $response->getData(true),
                ]);
            }

            return $response;
        });
    }
}
