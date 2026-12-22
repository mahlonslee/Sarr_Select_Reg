<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Users\User;

/**
 * Rules for photos (DECISIONS D44-D50, D60):
 *
 * - Photos are attached to grower copies, to notes and grow reports, and to
 *   Growouts, and to nothing else (D47).
 * - Whoever may write a note on a grower copy or a Growout may add photos to
 *   it. Photos are added to a note or grow report by its author.
 * - Up to MAX_FILES files at once, each at most MAX_BYTES (both constants
 *   of PhotoUploadService), each a JPEG, PNG or WebP image of at most 50
 *   megapixels (D46). The files that can be used are saved; each one that
 *   cannot is named with the reason (D69).
 * - The date a photo was taken is optional. The upload page reads the date
 *   the camera recorded from each photo and puts it in that photo's own date
 *   box, to be kept, changed or emptied. A photo whose box is empty gets the
 *   date typed for the whole upload, if any (D70, D74).
 * - The site keeps a display copy and a thumbnail, not the original
 *   (ImageResizer). The uploader may have their name drawn into both as a
 *   watermark; that cannot be undone or added later (D46, D72).
 * - A photo is public unless marked private (D44). A private one is seen by
 *   its uploader, Moderators and Admins. A photo of a report is seen only by
 *   those who may read that report (D58). While its plant record is removed
 *   (D27) a photo is seen by Moderators and Admins only, and cannot be
 *   changed or taken down (D71).
 * - A photo of a grower copy can be marked as showing one of the clones
 *   listed in that copy (D60).
 * - The uploader, Moderators and Admins can change a photo's caption, date,
 *   privacy and clone, and can take it down (D50). A Moderator or Admin gives
 *   a reason, which goes in the change log (D61).
 * - Taking a photo down deletes its two files for good. The row stays,
 *   saying who uploaded it and who removed it. It is the one thing on the
 *   site that is really deleted (D50).
 * - The thumbnail is a square of the picture: the centre square until its
 *   uploader (or a Moderator or Admin, with a reason) frames it (D51).
 * - Signed-in members vote for photos they may see, one vote per member per
 *   photo, and can take the vote back; nobody votes for their own (D49).
 * - A photo's page counts a view once per visitor per day; its uploader and
 *   known bots are not counted (D73, D135; the rules are in PhotoViewCounter).
 * - Photos are listed by most votes, then most views, then newest. A photo
 *   uploaded in the last Photo::NEW_DAYS days that has no vote yet goes ahead
 *   of the older ones without a vote, so that it gets seen (D73).
 * - A plant's main photo is the most voted photo that everyone may see (the
 *   newest, among equals). The person who added the plant, Moderators and
 *   Admins can pin another such photo of the plant instead (D48).
 * - Every change goes in the change log, except votes and view counts.
 *
 *
 * This class holds the actions that change a photo once it is there, or a
 * plant's main photo: update, take down, frame, pin, and rebuilding the
 * thumbnails. Adding photos is PhotoUploadService; votes and views are
 * PhotoVoteService; the details typed with a photo are checked by
 * PhotoDetails. What only reads is in PhotoReader: who may see, change,
 * vote for, add or pin a photo, and the lists the pages show. These classes
 * are given the reader and ask it those questions inside their transactions,
 * so a page and the action behind it cannot answer differently.
 */
final class PhotoService
{
    private const ENTITY = 'photo';

    public function __construct(
        private readonly Database $db,
        private readonly PhotoRepository $photos,
        private readonly PhotoStorage $storage,
        private readonly ImageResizer $resizer,
        private readonly PlantRepository $plants,
        private readonly ChangeLog $changeLog,
        private readonly PhotoReader $reader,
        private readonly PhotoDetails $details
    ) {
    }

    /**
     * Change a photo's caption, date, privacy and clone. The picture itself
     * cannot be changed: take it down and upload another.
     *
     * @param array<string, mixed> $input caption, taken_date[], is_private, clone_id, reason
     * @return bool true when anything changed
     * @throws ValidationException|HttpException
     */
    public function update(User $actor, int $photoId, array $input): bool
    {
        return $this->db->transaction(function () use ($actor, $photoId, $input): bool {
            $photo = $this->existing($photoId);
            $this->guardChangeable($actor, $photo);
            $reasonErrors = [];
            $reason = ModeratorReason::read($actor, $photo->uploadedBy, $input['reason'] ?? '', $reasonErrors);
            $columns = ModeratorReason::check($reasonErrors, function () use ($photo, $input): array {
                $errors = [];
                $columns = $this->details->validated($this->reader->parent($photo->subject, $photo->subjectId), $input, $errors);
                if ($errors !== []) {
                    throw new ValidationException($errors);
                }

                return $columns;
            });

            $before = [
                'caption'           => $photo->caption,
                'taken_date'        => $photo->takenDate?->toStored(),
                'taken_date_approx' => (int) ($photo->takenDate?->approximate ?? false),
                'is_public'         => (int) $photo->isPublic,
                'clone_id'          => $photo->cloneId,
            ];
            $changes = array_filter(
                $columns,
                static fn (mixed $value, string $column): bool => $value !== $before[$column],
                ARRAY_FILTER_USE_BOTH
            );
            if ($changes === []) {
                return false;
            }
            $this->photos->update($photo->id, $changes);
            foreach ($changes as $column => $new) {
                $old = $before[$column];
                $this->changeLog->record($actor->id, 'edit', self::ENTITY, $photo->id, $column, $old === null ? null : (string) $old, $new === null ? null : (string) $new);
            }
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $photo->id, $reason);

            return true;
        });
    }

    /**
     * Take a photo down (D50): its files are deleted for good, its row stays.
     *
     * @param mixed $reason the typed reason; required from a Moderator or Admin (D61)
     * @throws ValidationException|HttpException
     */
    public function remove(User $actor, int $photoId, mixed $reason): Photo
    {
        $photo = $this->db->transaction(function () use ($actor, $photoId, $reason): Photo {
            $photo = $this->existing($photoId);
            $this->guardChangeable($actor, $photo);
            $errors = [];
            $reason = ModeratorReason::read($actor, $photo->uploadedBy, $reason, $errors);
            if ($errors !== []) {
                throw new ValidationException($errors);
            }
            $this->photos->markRemoved($photo->id, $actor->id);
            $this->changeLog->record($actor->id, 'remove', self::ENTITY, $photo->id, null, null, null, 'Taken down; its files were deleted');
            $this->unpinIfMain($actor, $photo);
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $photo->id, $reason);

            return $photo;
        });
        // After the row says so: a file is never missing while its row still shows it.
        $this->storage->delete($photo->fileName);

        return $photo;
    }

    /**
     * Choose the square of the picture its thumbnail shows (D51), and make
     * the thumbnail anew.
     *
     * @param array<string, mixed> $input frame_x, frame_y (0 to 1: the centre of the square), frame_zoom (1 to 4), reason
     * @throws ValidationException|HttpException
     */
    public function frame(User $actor, int $photoId, array $input): void
    {
        $photo = $this->existing($photoId);
        $this->guardChangeable($actor, $photo);
        $errors = [];
        $reason = ModeratorReason::read($actor, $photo->uploadedBy, $input['reason'] ?? '', $errors);
        $number = static fn (string $key): ?float => is_numeric($input[$key] ?? null) ? (float) $input[$key] : null;
        [$x, $y, $zoom] = [$number('frame_x'), $number('frame_y'), $number('frame_zoom')];
        if ($x === null || $y === null || $zoom === null || $x < 0 || $x > 1 || $y < 0 || $y > 1 || $zoom < 1 || $zoom > 4) {
            $errors['frame'] = 'Choose the square again: its place or size was not understood.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        // The picture work is slow, so it is done before the transaction: nobody else's
        // save waits for it (as in upload()).
        $display = $this->storage->read($photo->fileName, false)
            ?? throw new ValidationException(['frame' => 'The picture file is missing, so no thumbnail can be made.']);
        $thumb = $this->resizer->squareThumb($display, $x, $y, $zoom, $photo->watermarkName);

        $this->db->transaction(function () use ($actor, $photoId, $x, $y, $zoom, $reason): void {
            // Read again: it may have been taken down, or its plant removed, meanwhile.
            $photo = $this->existing($photoId);
            $this->guardChangeable($actor, $photo);
            $this->photos->update($photo->id, ['frame_x' => round($x, 4), 'frame_y' => round($y, 4), 'frame_zoom' => round($zoom, 3)]);
            $this->changeLog->record(
                $actor->id, 'edit', self::ENTITY, $photo->id, 'frame',
                $photo->frameX === null ? null : "{$photo->frameX}, {$photo->frameY}, zoom {$photo->frameZoom}",
                round($x, 4) . ', ' . round($y, 4) . ', zoom ' . round($zoom, 3)
            );
            ModeratorReason::log($this->changeLog, $actor, self::ENTITY, $photo->id, $reason);
        });
        // After the row is saved, so the file never shows a square the row does not record.
        $this->storage->replaceThumb($photo->fileName, $thumb);
    }

    /**
     * Make every stored photo's thumbnail anew from its display copy, keeping
     * the square each was framed to. For tools/rebuild-thumbnails.php, after
     * a change to how thumbnails are made. Changes no row and logs nothing.
     *
     * @return array{made: int, missing: list<int>} how many were made, and the photos whose display copy is not on disk
     */
    public function rebuildThumbnails(): array
    {
        $made = 0;
        $missing = [];
        foreach ($this->photos->allStored() as $photo) {
            $display = $this->storage->read($photo->fileName, false);
            if ($display === null) {
                $missing[] = $photo->id;
                continue;
            }
            $this->storage->replaceThumb($photo->fileName, $this->resizer->squareThumb(
                $display,
                $photo->frameX ?? 0.5,
                $photo->frameY ?? 0.5,
                $photo->frameZoom ?? 1.0,
                $photo->watermarkName
            ));
            $made++;
        }

        return ['made' => $made, 'missing' => $missing];
    }

    /**
     * Pin one of a plant's photos as its main photo, or go back to "the most
     * voted" (D48). For the person who added the plant, Moderators and Admins.
     *
     * @param int|null $photoId the photo to pin, or null to pin none
     * @param mixed    $reason  required from a Moderator or Admin on someone else's plant (D61)
     * @throws ValidationException|HttpException
     */
    public function pinMain(User $actor, int $plantId, ?int $photoId, mixed $reason): void
    {
        $this->db->transaction(function () use ($actor, $plantId, $photoId, $reason): void {
            $plant = $this->plants->find($plantId) ?? throw HttpException::notFound('That plant record does not exist.');
            if (!$this->reader->canPinMain($actor, $plant)) {
                throw HttpException::forbidden('Only the person who added this plant, Moderators and Admins can choose its main photo.')
                    ->withBackLink($plant->path(), $plant->code());
            }
            $errors = [];
            $reason = ModeratorReason::read($actor, $plant->createdBy, $reason, $errors);
            if ($photoId !== null) {
                $photo = $this->photos->find($photoId);
                if ($photo === null || !$this->reader->canStandFor($plant, $photo)) {
                    $errors['main_photo'] = 'Choose one of this plant\'s photos that everyone can see.';
                }
            }
            if ($errors !== []) {
                throw new ValidationException($errors);
            }
            if ($photoId === $plant->mainPhotoId) {
                return;
            }
            $this->plants->update($plant->id, ['main_photo_id' => $photoId], $actor->id);
            $this->changeLog->record(
                $actor->id, 'edit', 'plant', $plant->id, 'main_photo_id',
                $plant->mainPhotoId === null ? null : (string) $plant->mainPhotoId,
                $photoId === null ? null : (string) $photoId
            );
            ModeratorReason::log($this->changeLog, $actor, 'plant', $plant->id, $reason);
        });
    }

    /** A photo that is taken down stops being its plant's pinned main photo. Call inside a transaction. */
    private function unpinIfMain(User $actor, Photo $photo): void
    {
        $plant = $photo->plantId === null ? null : $this->plants->find($photo->plantId);
        if ($plant === null || $plant->mainPhotoId !== $photo->id) {
            return;
        }
        $this->plants->update($plant->id, ['main_photo_id' => null], $actor->id);
        $this->changeLog->record($actor->id, 'edit', 'plant', $plant->id, 'main_photo_id', (string) $photo->id, null, 'The pinned photo was taken down');
    }

    /** @throws HttpException 404 when the viewer may not even see it, 403 when they may not change it */
    public function guardChangeable(?User $user, Photo $photo): void
    {
        if (!$this->reader->canSee($user, $photo)) {
            throw HttpException::notFound('There is no photo at that address.');
        }
        if (!$this->reader->canChange($user, $photo)) {
            throw HttpException::forbidden('Only the person who uploaded this photo, Moderators and Admins can change it or take it down.')
                ->withBackLink($photo->viewPath(), 'the photo');
        }
    }

    private function existing(int $id): Photo
    {
        return $this->photos->find($id) ?? throw HttpException::notFound('There is no photo at that address.');
    }
}
