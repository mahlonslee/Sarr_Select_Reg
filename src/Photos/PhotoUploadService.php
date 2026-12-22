<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Reports\Report;
use SarrSelectReg\Users\User;

/**
 * Adding photos to a grower copy, a note or grow report, or a Growout (D44-D47,
 * D69, D70, D72, D74): the checks of the files and of the dates typed for
 * each, the picture work, and saving the rows and files together.
 *
 * The rules of photos, with their decisions, are listed in the class comment
 * of PhotoService. Who may add photos is PhotoReader::canAddTo(), asked again
 * inside the transaction; the details typed with an upload are checked by
 * PhotoDetails, as for an edit.
 *
 * A member may add at most $dailyLimit photos in 24 hours ('photos.daily_limit'
 * in the config, D202): an upload that would pass it is refused before any
 * file is opened. Moderators and Admins have no limit. Photos taken down
 * since still count, as the work of adding them was done.
 */
final class PhotoUploadService
{
    private const ENTITY = 'photo';

    public const MAX_FILES = 10;
    public const MAX_BYTES = 20 * 1024 * 1024;

    private const DAY_SECONDS = 86400;

    public function __construct(
        private readonly Database $db,
        private readonly PhotoRepository $photos,
        private readonly PhotoStorage $storage,
        private readonly ImageResizer $resizer,
        private readonly ChangeLog $changeLog,
        private readonly PhotoReader $reader,
        private readonly PhotoDetails $details,
        private readonly int $dailyLimit = 0
    ) {
    }

    /**
     * How many more photos $user may add now, under the limit of photos a day
     * (D202); null when there is no limit for them.
     */
    public function photosLeftToday(User $user): ?int
    {
        if ($this->dailyLimit <= 0 || $user->canModerate()) {
            return null;
        }
        $added = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM photos WHERE uploaded_by = ? AND created_at >= ?',
            [$user->id, Clock::secondsAgo(self::DAY_SECONDS)]
        );

        return max(0, $this->dailyLimit - $added);
    }

    /** The limit of photos a member may add in 24 hours; 0 = none (D202). */
    public function dailyLimit(): int
    {
        return max(0, $this->dailyLimit);
    }

    /**
     * Add photos to a grower copy, a report or a Growout.
     *
     * @param list<array{name: string, path: string, error: int, size: int}> $files as Request::uploads() returns them
     * @param array<string, mixed> $input caption, taken_date[], is_private, watermark, clone_id: shared by every file;
     *        photo_dates[]: for each file in order, that photo's own date box ('YYYY', 'YYYY-MM', 'YYYY-MM-DD'
     *        or ''), which the upload page fills with the day the camera recorded; absent without JavaScript
     * @return array{saved: int, problems: list<string>} how many photos were added, and a line for each file that could not be used
     * @throws ValidationException when nothing could be saved
     * @throws HttpException
     */
    public function upload(User $actor, PhotoSubject $subject, int $subjectId, array $files, array $input): array
    {
        $parent = $this->reader->parent($subject, $subjectId);
        $this->guardAddable($actor, $parent);

        $errors = [];
        $columns = $this->details->validated($parent, $input, $errors);
        $errors += self::checkFiles($files);
        $errors += $this->checkDailyLimit($actor, count($files));
        $ownDates = self::readOwnDates($input['photo_dates'] ?? null, $errors);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $watermark = !empty($input['watermark']) ? $actor->displayName : null;

        // The images are worked on before the transaction: it takes seconds, and
        // nothing else should wait for the database that long.
        $stored = [];
        $problems = [];
        try {
            foreach ($files as $index => $file) {
                $problem = self::problemWith($file);
                if ($problem === null) {
                    try {
                        $image = $this->resizer->process($file['path'], $watermark);
                    } catch (\InvalidArgumentException $error) {
                        $problem = $error->getMessage();
                    }
                }
                if ($problem !== null) {
                    $problems[] = '"' . $file['name'] . '" ' . $problem;
                    continue;
                }
                $name = $this->storage->newName();
                $this->storage->store($name, $image['display'], $image['thumb']);
                $row = ['file_name' => $name, 'width' => $image['width'], 'height' => $image['height']];
                // The photo's own date box wins over the date for all of them (D70, D74).
                $ownDate = $ownDates[$index] ?? null;
                if ($ownDates === null && $columns['taken_date'] === null) {
                    // The form came without the boxes (no JavaScript): the camera's date, read here.
                    $ownDate = $image['taken'];
                }
                if ($ownDate !== null) {
                    $row['taken_date'] = $ownDate;
                    $row['taken_date_approx'] = 0;
                }
                $stored[] = $row;
                unset($image);
            }
            if ($stored === []) {
                throw new ValidationException(['photos' => implode(' ', $problems) . ' No photos were saved.']);
            }

            $this->db->transaction(function () use ($actor, $subject, $subjectId, $columns, $stored, $watermark): void {
                // Again, on the record as it is now.
                $parent = $this->reader->parent($subject, $subjectId);
                $this->guardAddable($actor, $parent);
                foreach ($stored as $file) {
                    $id = $this->photos->create($file + $columns + [
                        'entity_type' => $subject->value,
                        'entity_id'   => $subjectId,
                        'watermarked' => (int) ($watermark !== null),
                        // Kept, so a thumbnail made anew later carries the same name (D78).
                        'watermark_name' => $watermark,
                    ], $actor->id);
                    $this->changeLog->record($actor->id, 'create', self::ENTITY, $id, null, null, null, 'Photo on ' . self::describe($parent));
                }
            });
        } catch (\Throwable $error) {
            // Nothing was saved, so no file may stay behind.
            foreach ($stored as $file) {
                $this->storage->delete($file['file_name']);
            }
            throw $error;
        }

        return ['saved' => count($stored), 'problems' => $problems];
    }

    /** @throws HttpException 403, or 404 for a report this member may not read */
    public function guardAddable(?User $user, GrowerCopy|Report|Growout $parent): void
    {
        if (!$this->reader->canSeeParent($user, $parent)) {
            // As for a number never used, so that someone has a private note there is not told.
            throw PhotoReader::parentNotFound();
        }
        if (!$this->reader->canAddTo($user, $parent)) {
            throw match (true) {
                $parent instanceof GrowerCopy => HttpException::forbidden('Only the member who holds this plant can add photos to it.')
                    ->withBackLink($parent->path(), 'the collection record'),
                $parent instanceof Growout    => HttpException::forbidden('Only the person who added this growout, Moderators and Admins can add photos to it.')
                    ->withBackLink($parent->path(), $parent->code()),
                default                       => HttpException::forbidden('Only the person who wrote this can add photos to it.'),
            };
        }
    }

    /** True for a day written 'YYYY-MM-DD' that exists and is not before 1990 or after tomorrow. */
    public static function isRealDay(mixed $text): bool
    {
        return is_string($text) && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $text, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            && $text >= '1990-01-01' && $text <= gmdate('Y-m-d', time() + 86400);
    }

    /**
     * Read the photos' own date boxes.
     *
     * @param mixed                 $typed  the submitted photo_dates[] list
     * @param array<string, string> $errors gets a message under 'photo_dates' for a box that holds no date
     * @return list<?string>|null each photo's date as stored, null for an empty box; null when the form had no such boxes
     */
    private static function readOwnDates(mixed $typed, array &$errors): ?array
    {
        if (!is_array($typed) || $typed === []) {
            return null;
        }
        $dates = [];
        foreach (array_values($typed) as $index => $text) {
            $text = is_string($text) ? trim($text) : '';
            $parts = [];
            if ($text !== '' && preg_match('/\A(\d{4})(?:-(\d{1,2})(?:-(\d{1,2}))?)?\z/', $text, $parts) !== 1) {
                $errors['photo_dates'] = 'The date of photo ' . ($index + 1) . ' is not written as a date. Write 2026, 2026-05 or 2026-05-12, or leave it empty.';
                $dates[] = null;
                continue;
            }
            try {
                $dates[] = PartialDate::fromInput($parts[1] ?? '', $parts[2] ?? '', $parts[3] ?? '', false)?->toStored();
            } catch (\InvalidArgumentException $error) {
                $errors['photo_dates'] = 'The date of photo ' . ($index + 1) . ': ' . $error->getMessage();
                $dates[] = null;
            }
        }

        return $dates;
    }

    /**
     * Check how many files arrived, before any is opened.
     *
     * @param list<array{name: string, path: string, error: int, size: int}> $files
     * @return array<string, string> empty, or one message under 'photos'
     */
    private static function checkFiles(array $files): array
    {
        if ($files === []) {
            return ['photos' => 'Choose at least one photo.'];
        }
        if (count($files) > self::MAX_FILES) {
            // Without the number chosen: PHP passes on one more than the limit, however many were sent (public/.user.ini).
            return ['photos' => 'At most ' . self::MAX_FILES . ' photos can be added at once, and you chose more. No photos were saved.'];
        }

        return [];
    }

    /**
     * Check that $count more photos stay within the member's limit a day (D202).
     *
     * @return array<string, string> empty, or one message under 'photos'
     */
    private function checkDailyLimit(User $actor, int $count): array
    {
        $left = $this->photosLeftToday($actor);
        if ($left === null || $count <= $left) {
            return [];
        }
        if ($left === 0) {
            return ['photos' => 'You have added ' . $this->dailyLimit . ' photos in the last 24 hours, the most a member can add in a day. Please add these later.'];
        }

        return ['photos' => 'You can add ' . $left . ' more ' . ($left === 1 ? 'photo' : 'photos') . ' today (at most ' . $this->dailyLimit
            . ' in 24 hours). You chose ' . $count . '. Choose fewer, or add the rest later.'];
    }

    /**
     * What is wrong with one file as it arrived, to follow its name in a
     * message; null when it can be opened.
     *
     * @param array{name: string, path: string, error: int, size: int} $file
     */
    private static function problemWith(array $file): ?string
    {
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > self::MAX_BYTES) {
            return 'is larger than ' . (int) (self::MAX_BYTES / 1024 / 1024) . ' MB.';
        }
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] < 1) {
            return 'did not arrive complete. Please try again.';
        }

        return null;
    }

    /** What a photo is attached to, for the change log: "SARR-000017 (copy 4)", "GO-000004", "report 12". */
    private static function describe(GrowerCopy|Report|Growout $parent): string
    {
        return match (true) {
            $parent instanceof GrowerCopy => $parent->plantCode() . ' (copy ' . $parent->id . ')',
            $parent instanceof Growout    => $parent->code(),
            default                       => 'report ' . $parent->id,
        };
    }
}
