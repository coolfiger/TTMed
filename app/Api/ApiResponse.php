<?php

namespace App\Api;

use Illuminate\Http\JsonResponse;

class ApiResponse
{
    public const HEADERS = ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache', 'X-Content-Type-Options' => 'nosniff'];

    public static function error(string $code, string $message, int $status, array $headers = []): JsonResponse
    {
        $ctx = app(ApiContext::class);
        return response()->json(['error' => ['code' => $code, 'message' => $message], 'request_id' => $ctx->requestId], $status,
            $headers + self::HEADERS + ['X-Request-Id' => $ctx->requestId]);
    }

    public static function ok(array $body, int $status = 200): JsonResponse
    {
        $ctx = app(ApiContext::class);
        return response()->json($body, $status, self::HEADERS + ['X-Request-Id' => $ctx->requestId], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
