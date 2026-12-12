<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Thrown to stop a request with an HTTP error status, such as 404 Not Found
 * or 403 Forbidden. App::handle() catches it and shows a friendly error page.
 *
 * Example: throw HttpException::notFound('No plant has the ID SARR-000123.');
 */
final class HttpException extends \RuntimeException
{
    public function __construct(
        private readonly int $status,
        string $message,
        private readonly array $headers = []
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message = 'That page does not exist.'): self
    {
        return new self(404, $message);
    }

    public static function forbidden(string $message = 'You do not have permission to do that.'): self
    {
        return new self(403, $message);
    }

    public static function badRequest(string $message): self
    {
        return new self(400, $message);
    }

    /** @param list<string> $allowedMethods */
    public static function methodNotAllowed(array $allowedMethods): self
    {
        return new self(405, 'That action is not available here.', ['Allow' => implode(', ', $allowedMethods)]);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }
}
