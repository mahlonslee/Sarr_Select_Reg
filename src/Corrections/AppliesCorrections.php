<?php

declare(strict_types=1);

namespace SarrSelectReg\Corrections;

use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;

/**
 * "Make this change" on the four record edit forms (DECISIONS D162 (5a);
 * docs/SUGGEST_CORRECTION_PLAN.md, build step 3): the record's own edit form
 * opened with `?suggestion=<id>`.
 *
 * - The form shows the suggestion above it (partials/correction-banner) and
 *   posts back to the same `?suggestion=<id>`.
 * - A Moderator or Admin changing someone else's record finds the reason box
 *   filled in with "Correction suggested by <name>", to keep or change (D61).
 * - Saving a change accepts the suggestion in the same transaction as the
 *   record (CorrectionToApply, CorrectionService::markApplied()). Saving
 *   nothing leaves it open, and the member is taken to its page, where
 *   "Already corrected" and "Decline" are.
 * - A suggestion for another record, one that has ended, or one this person
 *   may not decide is refused (CorrectionReader::guardApplicable()).
 *
 * Used by PlantFormController, DirectionalCrossController, SeedCrossController
 * and GrowoutController; `$this` is always a Core\Controller.
 */
trait AppliesCorrections
{
    /**
     * The suggestion the address names with `?suggestion=`, or null when it names none.
     *
     * @throws HttpException when it may not be applied to this record by this person
     */
    private function correctionFor(Request $request, CorrectionTarget $target, int $recordId): ?CorrectionSuggestion
    {
        return $this->app->correctionReader()->forEditForm($this->currentUser(), $request->query('suggestion'), $target, $recordId);
    }

    /**
     * The form's first values with the Moderator's reason filled in (D162 (5a)).
     * The reason box is drawn only for someone who must give one, so for the
     * record's creator this value is never shown or read.
     *
     * @param array<string, mixed> $old
     * @return array<string, mixed>
     */
    private static function withSuggestedReason(array $old, ?CorrectionSuggestion $correction): array
    {
        if ($correction !== null && trim((string) ($old['reason'] ?? '')) === '') {
            $old['reason'] = 'Correction suggested by ' . $correction->suggestedByName;
        }

        return $old;
    }

    /** What the record's service is given to accept the suggestion with its save. */
    private function correctionToApply(?CorrectionSuggestion $correction): ?CorrectionToApply
    {
        return $correction === null ? null : $this->app->correctionService()->toApply($correction->id);
    }

    /**
     * After the form was saved: say what happened, and go to the record, or,
     * when nothing changed and a suggestion is still open, to its page.
     */
    private function afterSave(string $code, string $path, bool $changed, ?CorrectionSuggestion $correction): Response
    {
        if ($correction === null) {
            $this->flash()->success($changed ? "Saved {$code}." : 'No changes to save.');

            return $this->redirect($path);
        }
        if (!$changed) {
            $this->flash()->warning(
                "No changes to save, so suggested correction {$correction->id} is still open. "
                . 'If the record already says the right thing, press "Already corrected".'
            );

            return $this->redirect($correction->path());
        }
        $this->flash()->success("Saved {$code}. Suggested correction {$correction->id} is accepted.");

        return $this->redirect($path);
    }
}
