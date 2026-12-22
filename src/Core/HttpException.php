<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Thrown to stop a request with an HTTP error status, such as 404 Not Found
 * or 403 Forbidden. App::handle() catches it and shows a friendly error page.
 *
 * Example: throw HttpException::notFound('No plant has the ID SARR-000123.');
 *
 * When the page knows the record the visitor came from, it adds a way back:
 * throw HttpException::forbidden('…')->withBackLink($growout->path(), $growout->code());
 * The error page then offers "Back to GO-000001" beside "Go to the Home page".
 */
final class HttpException extends \RuntimeException
{
    /** @param array<string, string> $headers more headers for the answer, such as 'Allow' */
    public function __construct(
        private readonly int $status,
        string $message,
        private readonly array $headers = [],
        private readonly ?string $backPath = null,
        private readonly ?string $backLabel = null
    ) {
        parent::__construct($message);
    }

    /**
     * The same error, with a link on its page back to the record the visitor
     * came from.
     *
     * @param string $path  the record's page, as for View::url() ('/growouts/GO-000001')
     * @param string $label what the link names ('GO-000001'): the page reads "Back to GO-000001"
     */
    public function withBackLink(string $path, string $label): self
    {
        return new self($this->status, $this->getMessage(), $this->headers, $path, $label);
    }

    /** @return array{path: string, label: string}|null the link back, or null when none was given */
    public function backLink(): ?array
    {
        return $this->backPath === null ? null : ['path' => $this->backPath, 'label' => (string) $this->backLabel];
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
