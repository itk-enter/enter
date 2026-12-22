<?php

declare(strict_types=1);

namespace App\Contribution;

use Symfony\Component\HttpFoundation\Response;

/**
 * The application did not store a post. The exception has the HTTP status of
 * the answer, and the errors of the post, if there are some.
 */
final class EntityNotReceivedException extends \RuntimeException
{
    /**
     * @param list<array{path: string, message: string}> $errors the errors, with the JSON Pointer of the value of each one
     */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $errors = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * A post that does not fit the rules: 422 with the errors.
     *
     * @param list<array{path: string, message: string}> $errors
     */
    public static function notValid(array $errors): self
    {
        return new self(Response::HTTP_UNPROCESSABLE_ENTITY, 'The post is not valid.', $errors);
    }

    /**
     * A post with one error.
     */
    public static function error(string $path, string $message): self
    {
        return self::notValid([['path' => $path, 'message' => $message]]);
    }
}
