<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Thrown to stop a request and send the browser somewhere else, for example
 * to the sign-in page when a signed-out visitor opens a members-only page.
 * App::handle() turns it into a redirect Response.
 */
final class RedirectException extends \RuntimeException
{
    /** @param string $path a path inside the site, e.g. '/sign-in?next=%2Faccount' */
    public function __construct(private readonly string $path)
    {
        parent::__construct('Redirect to ' . $path);
    }

    public function path(): string
    {
        return $this->path;
    }
}
