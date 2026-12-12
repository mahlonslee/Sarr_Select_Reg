<?php

declare(strict_types=1);

namespace SarrSelectReg\Integrity;

/**
 * The result of one check of IntegrityCheck: what was checked, and the
 * problems it found, each a sentence that can be printed as it is.
 */
final class IntegrityFinding
{
    /**
     * @param string       $title    what was checked, e.g. "Photo files on disk"
     * @param list<string> $problems empty when the check found nothing wrong
     */
    public function __construct(
        public readonly string $title,
        public readonly array $problems,
    ) {
    }

    public function isClean(): bool
    {
        return $this->problems === [];
    }
}
