<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

/** A generation the form suggests, and why (GenerationHints). The grower decides; nothing is filled in. */
final class GenerationHint
{
    /** @param string $sentence the whole suggestion: "Big Red is an F1 and this is its self, so this looks like an F2." */
    public function __construct(
        public readonly RecordedGeneration $suggested,
        public readonly string $sentence
    ) {
    }
}
