<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Collections\GrowerCopyRepository;
use SarrSelectReg\Core\Clock;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Crosses\GrowoutRepository;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Reports\Report;
use SarrSelectReg\Reports\ReportReader;
use SarrSelectReg\Reports\ReportRepository;
use SarrSelectReg\Users\MemberVisits;
use SarrSelectReg\Users\User;

/**
 * What a viewer may see of the photos and may do with them, and the photo
 * lists that do not depend on the page. Nothing here changes anything: every
 * method only reads.
 *
 * - What this person may do: canSee(), canChange(), canVote(), canAddTo(),
 *   canPinMain(), canPinAsMain(), and canStandFor() for a plant's main photo.
 * - One photo's file, for a viewer who may see it: fileFor(). What photos are
 *   attached to: parent().
 * - The lists, each leaving out what the viewer may not see and in the order
 *   of D73 (order()): visibleTo() and withReportPhotos(). The first photos
 *   of each record page's photo section are PhotoSectionReader's, which
 *   gives its lists to visibleTo().
 * - The photo that stands for a plant or a cross in a list (D48):
 *   mainOfPlant(), mainOfPlants(), topOfDirectionalCrosses(),
 *   topOfSeedCrosses(), topOfGrowouts(); the rule is mainAmong().
 *
 * The actions that change something (upload, update, remove, frame, vote,
 * pin, count a view) are in PhotoService, PhotoUploadService and
 * PhotoVoteService. They are given this class and ask it the same questions
 * inside their transactions, so a page and the action behind it cannot
 * answer differently. The class comment of PhotoService lists the rules with
 * their decisions.
 *
 * canSee() is the rule for who sees a photo; PhotoListRepository holds its
 * SQL form, which the lists use so that the database leaves out and counts
 * what a viewer may not see.
 */
final class PhotoReader
{
    public function __construct(
        private readonly PhotoRepository $photos,
        private readonly PhotoListRepository $lists,
        private readonly PhotoVoteRepository $votes,
        private readonly PhotoStorage $storage,
        private readonly GrowerCopyRepository $copies,
        private readonly GrowoutRepository $growouts,
        private readonly ReportRepository $reports,
        private readonly ReportReader $reportReader,
        private readonly MemberVisits $visits
    ) {
    }

    /**
     * May this person see the photo? Nobody, once it is taken down. While its
     * plant record is removed, Moderators and Admins only (D71). A photo of a report follows the report: a
     * draft is its author's alone, a private or struck-out report is for its
     * author, Moderators and Admins. A private photo is for its uploader,
     * Moderators and Admins. Everything else is for everyone (D44, D58).
     */
    public function canSee(?User $viewer, Photo $photo): bool
    {
        $moderates = $viewer !== null && $viewer->canModerate();
        if ($photo->isRemoved() || ($photo->plantRemoved && !$moderates)) {
            return false;
        }
        if ($photo->reportDraft) {
            return $viewer !== null && $viewer->id === $photo->reportAuthorId;
        }
        if ((!$photo->reportPublic || $photo->reportStruck) && !$moderates && $viewer?->id !== $photo->reportAuthorId) {
            return false;
        }

        return $photo->isPublic || $moderates || $viewer?->id === $photo->uploadedBy;
    }

    /**
     * May this person change the photo's details or take it down? Its
     * uploader, Moderators and Admins (D50); nobody while its plant record is removed.
     */
    public function canChange(?User $user, Photo $photo): bool
    {
        return $user !== null && !$photo->plantRemoved && $this->canSee($user, $photo)
            && ($user->id === $photo->uploadedBy || $user->canModerate());
    }

    /** May this person vote for the photo? A signed-in member who may see it and did not upload it. */
    public function canVote(?User $user, Photo $photo): bool
    {
        return $user !== null && $user->id !== $photo->uploadedBy && !$photo->plantRemoved && $this->canSee($user, $photo);
    }

    /** May this person see the record itself? Only a report may be hidden from them (ReportReader::canSee()). */
    public function canSeeParent(?User $user, GrowerCopy|Report|Growout $parent): bool
    {
        return !$parent instanceof Report || $this->reportReader->canSee($user, $parent);
    }

    /** May this person add photos to the grower copy, report or Growout? */
    public function canAddTo(?User $user, GrowerCopy|Report|Growout $parent): bool
    {
        return match (true) {
            $parent instanceof GrowerCopy => $this->reportReader->canWriteOnCopy($user, $parent),
            $parent instanceof Growout    => $this->reportReader->canWriteOnGrowout($user, $parent),
            // A report's photos are part of what its author wrote.
            default => $user !== null && $user->id === $parent->createdBy && $this->reportReader->canEdit($user, $parent),
        };
    }

    /** May this person choose the plant's main photo? Whoever added the plant, Moderators and Admins (D48). */
    public function canPinMain(?User $user, Plant $plant): bool
    {
        return $user !== null && !$plant->isRemoved() && ($user->id === $plant->createdBy || $user->canModerate());
    }

    /**
     * May this person pin this photo as the plant's main photo, or remove its
     * pin? The photo must be one that can stand for the plant; a pin already
     * on it can always be removed.
     */
    public function canPinAsMain(?User $user, Plant $plant, Photo $photo): bool
    {
        return $this->canPinMain($user, $plant)
            && ($plant->mainPhotoId === $photo->id || $this->canStandFor($plant, $photo));
    }

    /** Only a photo of this plant that every visitor may see can be its main photo (D48). */
    public function canStandFor(Plant $plant, Photo $photo): bool
    {
        return $photo->plantId === $plant->id && $this->canSee(null, $photo);
    }

    /**
     * The bytes of a photo's display copy or thumbnail, for a viewer who may
     * see it; null otherwise, and when the photo was taken down.
     */
    public function fileFor(?User $viewer, Photo $photo, bool $thumb): ?string
    {
        return $this->canSee($viewer, $photo) ? $this->storage->read($photo->fileName, $thumb) : null;
    }

    /**
     * The photos this viewer may see, in the order of D73 (see order()), each
     * with what a page needs to show it: what the viewer may do with it,
     * whether it is new to the viewer (isNewTo()), whether the viewer voted for it, and the uploader's
     * name, which is null when the uploader is a copy's holder who does not
     * show their name (D40).
     *
     * @param list<Photo> $photos
     * @return list<array{photo: Photo, uploader: ?string, canChange: bool, canVote: bool, voted: bool, isNew: bool}>
     */
    public function visibleTo(?User $viewer, array $photos): array
    {
        return $this->items($viewer, $photos, $this->votedAmong($viewer, $photos));
    }

    /**
     * @param list<Photo> $photos
     * @return list<int> the ids of those the viewer voted for
     */
    private function votedAmong(?User $viewer, array $photos): array
    {
        return $viewer === null ? [] : $this->votes->votedBy($viewer->id, array_map(static fn (Photo $photo): int => $photo->id, $photos));
    }

    /**
     * visibleTo() once the viewer's votes are known.
     *
     * @param list<Photo> $photos
     * @param list<int>   $voted  from votedAmong()
     * @return list<array{photo: Photo, uploader: ?string, canChange: bool, canVote: bool, voted: bool, isNew: bool}>
     */
    private function items(?User $viewer, array $photos, array $voted): array
    {
        $seen = array_values(array_filter($photos, fn (Photo $photo): bool => $this->canSee($viewer, $photo)));
        $now = Clock::now();
        $newSince = $viewer === null || $seen === [] ? null : $this->visits->newSince($viewer->id);

        $items = [];
        foreach (self::order($seen, $now) as $photo) {
            $canChange = $this->canChange($viewer, $photo);
            $items[] = [
                'photo'     => $photo,
                'uploader'  => $photo->holderShown || $canChange ? $photo->uploaderName : null,
                'canChange' => $canChange,
                'canVote'   => $this->canVote($viewer, $photo),
                'voted'     => in_array($photo->id, $voted, true),
                'isNew'     => self::isNewTo($viewer, $photo, $newSince),
            ];
        }

        return $items;
    }

    /**
     * Is the photo marked "new" for this viewer (D182, Dan's answer to W3-15)?
     * Only for a signed-in member, and only when someone else added it after
     * the member's previous visit ended (Users\MemberVisits::newSince()). A
     * visitor is shown nothing as new. This is the tag only: the order of
     * D73 still puts a photo of the last Photo::NEW_DAYS days ahead (order()).
     *
     * @param string|null $newSince the end of the viewer's previous visit, UTC; null when they have none
     */
    public static function isNewTo(?User $viewer, Photo $photo, ?string $newSince): bool
    {
        return $viewer !== null && $newSince !== null
            && $photo->uploadedBy !== $viewer->id
            && $photo->createdAt > $newSince;
    }

    /**
     * Put photos in the order they are listed in (D73): most votes first;
     * among those without a vote, the new ones first; then most views; then
     * the newest upload.
     *
     * @param list<Photo> $photos
     * @param string      $now    the time now, UTC
     * @return list<Photo>
     */
    public static function order(array $photos, string $now): array
    {
        usort($photos, static function (Photo $a, Photo $b) use ($now): int {
            return [$b->votes, $b->votes === 0 && $b->isNew($now), $b->views, $b->id]
                <=> [$a->votes, $a->votes === 0 && $a->isNew($now), $a->views, $a->id];
        });

        return $photos;
    }

    /**
     * Add its photos to each entry of a report list (ReportReader::visibleTo()),
     * under 'photos', and under 'photoAddPath' where the viewer adds more, or null.
     *
     * @param list<array<string, mixed>> $reportItems
     * @return list<array<string, mixed>>
     */
    public function withReportPhotos(?User $viewer, array $reportItems): array
    {
        $ids = array_map(static fn (array $item): int => $item['report']->id, $reportItems);
        $byReport = $this->photos->forReports($ids);
        // One question to the database for all the reports, not one for each.
        $voted = $this->votedAmong($viewer, array_merge(...array_values($byReport)));
        foreach ($reportItems as &$item) {
            $report = $item['report'];
            $item['photos'] = $this->items($viewer, $byReport[$report->id] ?? [], $voted);
            $item['photoAddPath'] = $this->canAddTo($viewer, $report) ? '/reports/' . $report->id . '/photos/new' : null;
        }

        return $reportItems;
    }

    /** A plant's main photo (D48), or null when it has no photo everyone may see. */
    public function mainOfPlant(int $plantId): ?Photo
    {
        return $this->mainOfPlants([$plantId])[$plantId] ?? null;
    }

    /**
     * The main photo of each of these plants (D48): the pinned one, while
     * everyone may still see it; otherwise the one with the most votes, the
     * newest among equals. The rule is mainAmong(); the database applies it
     * (PhotoListRepository::mainOfPlants()), so one row comes back for each plant.
     *
     * @param list<int> $plantIds
     * @return array<int, Photo> plant id => photo; a plant with no photo everyone may see is left out
     */
    public function mainOfPlants(array $plantIds): array
    {
        return $this->lists->mainOfPlants($plantIds);
    }

    /**
     * The parents' thumbnails for each row of a list (D176): the main photo
     * (D48) of the pod and the pollen parent's plant record, for every row
     * in one query. A side with no record, or whose record has no photo
     * everyone may see, gets null.
     *
     * @param array<int, array{0: ?int, 1: ?int}> $parentIds row key => [pod plant id, pollen plant id],
     *                                                        as DirectionalCross::parentPlantIds() or Plant::parentPlantIds()
     * @return array<int, array{pod: ?Photo, pollen: ?Photo}> row key => the two photos
     */
    public function mainOfParents(array $parentIds): array
    {
        // Every linked parent once: many rows can share a parent.
        $plantIds = [];
        foreach ($parentIds as $pair) {
            foreach ($pair as $plantId) {
                if ($plantId !== null) {
                    $plantIds[$plantId] = $plantId;
                }
            }
        }
        $main = $this->mainOfPlants(array_values($plantIds));

        $photos = [];
        foreach ($parentIds as $key => [$podId, $pollenId]) {
            $photos[$key] = [
                'pod'    => $podId === null ? null : ($main[$podId] ?? null),
                'pollen' => $pollenId === null ? null : ($main[$pollenId] ?? null),
            ];
        }

        return $photos;
    }

    /**
     * The photo that stands for each of these Directional Crosses in a list:
     * the most voted of all that descend from it and that everyone may see.
     *
     * @param list<int> $crossIds
     * @return array<int, Photo> cross id => photo
     */
    public function topOfDirectionalCrosses(array $crossIds): array
    {
        return $this->lists->mainOfDirectionalCrosses($crossIds);
    }

    /**
     * The same for Seed Crosses, as in the Seed Crosses table of a
     * Directional Cross's page.
     *
     * @param list<int> $seedCrossIds
     * @return array<int, Photo> Seed Cross id => photo
     */
    public function topOfSeedCrosses(array $seedCrossIds): array
    {
        return $this->lists->mainOfSeedCrosses($seedCrossIds);
    }

    /**
     * The same for Growouts (their own photos and their plants'), as in the
     * Growouts table of a Seed Cross's page.
     *
     * @param list<int> $growoutIds
     * @return array<int, Photo> Growout id => photo
     */
    public function topOfGrowouts(array $growoutIds): array
    {
        return $this->lists->mainOfGrowouts($growoutIds);
    }

    /**
     * Which of these photos stands for their plant or cross (D48): the pinned
     * one when it is among them, otherwise the one with the most votes, the
     * newest upload among equals. Give it only photos every visitor may see.
     *
     * This is the rule. The lists use its SQL form, PhotoListRepository::MAIN_FIRST;
     * tests/Photos/MainPhotoTest.php holds the two together.
     *
     * @param list<Photo> $photos   in any order
     * @param int|null    $pinnedId the photo to prefer when it is among them
     */
    public static function mainAmong(array $photos, ?int $pinnedId): ?Photo
    {
        $best = null;
        foreach ($photos as $photo) {
            if ($photo->id === $pinnedId) {
                return $photo;
            }
            if ($best === null || [$photo->votes, $photo->id] > [$best->votes, $best->id]) {
                $best = $photo;
            }
        }

        return $best;
    }

    /**
     * The grower copy, report or Growout with that id.
     *
     * @throws HttpException 404
     */
    public function parent(PhotoSubject $subject, int $id): GrowerCopy|Report|Growout
    {
        $parent = match ($subject) {
            PhotoSubject::GrowerCopy => $this->copies->find($id),
            PhotoSubject::Report     => $this->reports->find($id),
            PhotoSubject::Growout    => $this->growouts->find($id),
        };

        return $parent ?? throw self::parentNotFound();
    }

    /** The answer for a record that does not exist, or that the member may not know of. */
    public static function parentNotFound(): HttpException
    {
        return HttpException::notFound('The record these photos belong to does not exist.');
    }
}
