<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntegrationApiResponse
{
    public static function success(
        Request $request,
        mixed $data,
        int $status = 200,
        array $meta = [],
        ?string $contractVersion = null
    ): JsonResponse {
        $body = [
            'contract_version' => $contractVersion ?? self::contractVersion($request),
            'request_id' => self::requestId($request),
            'data' => $data,
        ];

        if ($meta !== []) {
            $body['meta'] = $meta;
        }

        return response()->json($body, $status);
    }

    public static function error(
        Request $request,
        int $status,
        string $code,
        string $message,
        array $details = [],
        ?string $contractVersion = null
    ): JsonResponse {
        $error = [
            'code' => $code,
            'message' => $message,
        ];

        if ($details !== []) {
            $error['details'] = $details;
        }

        return response()->json([
            'contract_version' => $contractVersion ?? self::contractVersion($request),
            'request_id' => self::requestId($request),
            'error' => $error,
        ], $status);
    }

    public static function requestId(Request $request): string
    {
        return (string) $request->attributes->get('integration_request_id', 'unknown');
    }

    private static function contractVersion(Request $request): string
    {
        if ($request->is('api/integrations/old-paths/*')) {
            return (string) config('integrations.old_paths.contract_version');
        }

        return (string) config('integrations.maverick_academic_people.contract_version');
    }
}
