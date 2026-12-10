<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Makes the error responses of the API, as "problem details" in
 * application/problem+json (RFC 9457).
 *
 * For example, ApiProblem::response(401, 'The API key is not valid.') gives
 *
 *     {"type": "about:blank", "title": "The API key is not valid.", "status": 401}
 */
final class ApiProblem
{
    public const string CONTENT_TYPE = 'application/problem+json';

    /**
     * @param array<string, mixed>  $details more members of the problem, for example "errors"
     * @param array<string, string> $headers more headers, for example "Retry-After"
     */
    public static function response(int $status, string $title, array $details = [], array $headers = []): JsonResponse
    {
        return new JsonResponse(
            ['type' => 'about:blank', 'title' => $title, 'status' => $status, ...$details],
            $status,
            ['Content-Type' => self::CONTENT_TYPE, ...$headers],
        );
    }
}
