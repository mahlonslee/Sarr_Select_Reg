<?php

declare(strict_types=1);

namespace SarrSelectReg\Growers;

/**
 * Says which members' names may link to a page of their own
 * (/growers/<number>): the listed ones, and nobody else.
 *
 * A name that linked to a page answering "not found" would be a dead link,
 * and would tell a visitor nothing they should know; so a name is a link
 * only while its member is on the Growers list. The partial
 * templates/partials/grower-name.php asks here for every name it draws.
 *
 * Each member is asked about once in a request, however often a page shows
 * their name; a page that shows no member's name never asks.
 */
final class GrowerLinks
{
    /** @var array<int, bool> member's number => whether they are listed, for those asked about so far */
    private array $listed = [];

    public function __construct(private readonly GrowerRepository $growers)
    {
    }

    /** The address of the member's own page, or null when they are not listed. */
    public function pathFor(int $userId): ?string
    {
        $this->listed[$userId] ??= $this->growers->isListed($userId);

        return $this->listed[$userId] ? GrowerListing::pathOf($userId) : null;
    }
}
