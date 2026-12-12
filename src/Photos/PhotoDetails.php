<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Collections\GrowerCopyRepository;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Reports\Report;

/**
 * The details typed with a photo, the same on the upload form and the edit
 * form: caption, date taken, privacy and clone (D44, D60, D70). Checks them
 * into table columns, and turns a stored photo back into form values.
 *
 * Used by PhotoUploadService::upload() and PhotoService::update(), so both
 * apply one set of checks. What the request sends is read by PhotoInput.
 */
final class PhotoDetails
{
    public const CAPTION_MAX = 300;

    public function __construct(private readonly GrowerCopyRepository $copies)
    {
    }

    /**
     * Check the details typed with an upload or an edit.
     *
     * @param GrowerCopy|Report|Growout $parent what the photo is (to be) attached to
     * @param array<string, mixed>      $input
     * @param array<string, string>     $errors filled with a message for each problem
     * @return array<string, mixed> table columns; not to be used when $errors is filled
     */
    public function validated(GrowerCopy|Report|Growout $parent, array $input, array &$errors): array
    {
        $caption = is_string($input['caption'] ?? null) ? Text::oneLine($input['caption']) : '';
        if (mb_strlen($caption) > self::CAPTION_MAX) {
            $errors['caption'] = 'The caption can be at most ' . self::CAPTION_MAX . ' characters.';
        }

        $taken = null;
        try {
            $taken = PartialDate::fromFormArray($input['taken_date'] ?? null);
        } catch (\InvalidArgumentException $error) {
            $errors['taken_date'] = $error->getMessage();
        }

        // Only a photo of a grower copy can show one of that copy's clones (D60).
        $cloneId = null;
        $typedClone = is_scalar($input['clone_id'] ?? null) ? trim((string) $input['clone_id']) : '';
        if ($typedClone !== '') {
            $clone = $parent instanceof GrowerCopy && ctype_digit($typedClone) ? $this->copies->findClone((int) $typedClone) : null;
            if ($clone === null || $clone->growerCopyId !== $parent->id) {
                $errors['clone_id'] = 'Choose one of the clones listed in this record.';
            } else {
                $cloneId = $clone->id;
            }
        }

        return [
            'caption'           => $caption === '' ? null : $caption,
            'taken_date'        => $taken?->toStored(),
            'taken_date_approx' => (int) ($taken?->approximate ?? false),
            'is_public'         => (int) empty($input['is_private']),
            'clone_id'          => $cloneId,
        ];
    }

    /**
     * The form values for an existing photo (the opposite of validated()).
     *
     * @return array<string, mixed>
     */
    public static function toFormInput(Photo $photo): array
    {
        return [
            'caption'    => (string) $photo->caption,
            'taken_date' => $photo->takenDate?->toFormArray() ?? [],
            'is_private' => !$photo->isPublic,
            'clone_id'   => (string) $photo->cloneId,
            'reason'     => '',
        ];
    }
}
