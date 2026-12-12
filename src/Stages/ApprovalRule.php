<?php

declare(strict_types=1);

namespace SarrSelectReg\Stages;

/**
 * How many approvals a request for Registered Cultivar needs (DECISIONS
 * D86, D99). The rule is interim, which is why it is a setting an Admin can
 * change (Settings\Setting, Admin > Settings); StageRules applies it.
 *
 * The rule in force when an approval is given decides what that approval
 * does. Changing it leaves open requests as they are: a first approval
 * already given stays, and its giver still cannot approve a second time.
 */
final class ApprovalRule
{
    /** The most Moderator approvals a request can need: stage_requests keeps one first approval. */
    public const MOST_MODERATOR_APPROVALS = 2;

    /**
     * @param int  $moderatorApprovals how many different Moderators must approve: 1 or 2
     * @param bool $adminAlone         true when one Admin's approval is enough
     */
    public function __construct(
        public readonly int $moderatorApprovals = 2,
        public readonly bool $adminAlone = true
    ) {
    }

    /**
     * From the settings. A missing value takes the rule of D86 (two
     * Moderators, or an Admin alone); a number outside 1 to 2 is brought
     * inside it.
     *
     * @param array<string, mixed> $settings 'moderator_approvals' and 'admin_alone', as App reads them from Settings
     */
    public static function fromSettings(array $settings): self
    {
        $approvals = (int) ($settings['moderator_approvals'] ?? self::MOST_MODERATOR_APPROVALS);

        return new self(
            max(1, min(self::MOST_MODERATOR_APPROVALS, $approvals)),
            (bool) ($settings['admin_alone'] ?? true)
        );
    }
}
