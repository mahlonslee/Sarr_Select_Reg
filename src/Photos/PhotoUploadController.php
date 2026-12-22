<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Collections\GrowerCopy;
use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Reports\Report;
use SarrSelectReg\Users\User;

/**
 * Adding photos to a grower copy, a Growout, or a note or grow report: the
 * upload form and what it sends. Up to PhotoUploadService::MAX_FILES at once.
 *
 *   /copies/{id}/photos/new       add photos to a grower copy (its holder)
 *   /growouts/{code}/photos/new   add photos to a Growout (whoever may edit it)
 *   /reports/{id}/photos/new      add photos to a note or grow report (its author)
 *
 * The photos' own pages and files are in PhotoController. The rules live in
 * PhotoUploadService (the upload) and PhotoReader (what a photo belongs to).
 */
final class PhotoUploadController extends Controller
{
    /** @param array<string, string> $params id: the copy's number */
    public function newForCopy(Request $request, array $params): Response
    {
        return $this->uploadForm($request, PhotoSubject::GrowerCopy, PhotoInput::number($params));
    }

    /** @param array<string, string> $params id: the copy's number */
    public function uploadToCopy(Request $request, array $params): Response
    {
        return $this->upload($request, PhotoSubject::GrowerCopy, PhotoInput::number($params));
    }

    /** @param array<string, string> $params code: the Growout's ID */
    public function newForGrowout(Request $request, array $params): Response
    {
        return $this->uploadForm($request, PhotoSubject::Growout, self::growoutNumber($params));
    }

    /** @param array<string, string> $params code: the Growout's ID */
    public function uploadToGrowout(Request $request, array $params): Response
    {
        return $this->upload($request, PhotoSubject::Growout, self::growoutNumber($params));
    }

    /** @param array<string, string> $params id: the report's number */
    public function newForReport(Request $request, array $params): Response
    {
        return $this->uploadForm($request, PhotoSubject::Report, PhotoInput::number($params));
    }

    /** @param array<string, string> $params id: the report's number */
    public function uploadToReport(Request $request, array $params): Response
    {
        return $this->upload($request, PhotoSubject::Report, PhotoInput::number($params));
    }

    private function uploadForm(Request $request, PhotoSubject $subject, ?int $subjectId): Response
    {
        $user = $this->requireUser($request);
        $parent = $this->parentFrom($subject, $subjectId);
        $this->app->photoUploadService()->guardAddable($user, $parent);

        return $this->uploadPage($subject, $parent, ['watermark' => $user->watermarkPhotos], [], $user);
    }

    private function upload(Request $request, PhotoSubject $subject, ?int $subjectId): Response
    {
        $user = $this->requireUser($request);
        $parent = $this->parentFrom($subject, $subjectId);
        $pageDates = $request->postValue('photo_dates');
        $input = PhotoInput::details($request) + [
            'watermark'   => $request->checked('watermark'),
            'photo_dates' => is_array($pageDates) ? $pageDates : [],
        ];

        // Shrinking ten large photos takes longer than PHP's usual limit for one page.
        set_time_limit(180);
        // The member's other pages need not wait for it.
        $this->app->session()->release();
        try {
            $result = $this->app->photoUploadService()->upload($user, $subject, $parent->id, $request->uploads('photos'), $input);
        } catch (ValidationException $error) {
            return $this->uploadPage($subject, $parent, $input, $error->errors(), $user);
        }

        $this->flash()->success($result['saved'] === 1 ? 'Added the photo.' : "Added {$result['saved']} photos.");
        if ($result['problems'] !== []) {
            // The usable photos are saved; the others are named with what is wrong (D69).
            $this->flash()->warning('Not added: ' . implode(' ', $result['problems']));
        }

        return $this->redirect(self::pageOf($parent));
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     */
    private function uploadPage(PhotoSubject $subject, GrowerCopy|Report|Growout $parent, array $input, array $errors, User $user): Response
    {
        $uploads = $this->app->photoUploadService();

        return $this->render('photos/upload', [
            'action'     => self::uploadPath($subject, $parent),
            'backPath'   => self::pageOf($parent),
            'about'      => self::describe($parent),
            // A collection record's pages share one breadcrumb (templates/photos/upload.php, R2-19).
            'copy'       => $parent instanceof GrowerCopy ? $parent : null,
            // Only a grower copy with clones listed offers "which clone is this?" (D60).
            'clones'     => $parent instanceof GrowerCopy ? $this->app->growerCopyRepository()->clones($parent->id) : [],
            'input'      => $input + ['caption' => '', 'taken_date' => [], 'is_private' => false, 'clone_id' => '', 'watermark' => false],
            'errors'     => $errors,
            'maxFiles'   => PhotoUploadService::MAX_FILES,
            'maxBytes'   => PhotoUploadService::MAX_BYTES,
            // The limit of photos a day (D202); null for Moderators and Admins, or with no limit.
            'leftToday'  => $uploads->photosLeftToday($user),
            'dailyLimit' => $uploads->dailyLimit(),
        ], 'Add photos', $errors === [] ? 200 : 422);
    }

    private function parentFrom(PhotoSubject $subject, ?int $id): GrowerCopy|Report|Growout
    {
        if ($id === null) {
            throw HttpException::notFound('The record these photos belong to does not exist.');
        }

        return $this->app->photoReader()->parent($subject, $id);
    }

    /** @param array<string, string> $params */
    private static function growoutNumber(array $params): ?int
    {
        return RecordCode::parse(Growout::CODE_PREFIX, $params['code'] ?? '');
    }

    /** The page the photos will be shown on. */
    private static function pageOf(GrowerCopy|Report|Growout $parent): string
    {
        return $parent instanceof Report ? $parent->parentPath() : $parent->path();
    }

    private static function uploadPath(PhotoSubject $subject, GrowerCopy|Report|Growout $parent): string
    {
        return match ($subject) {
            PhotoSubject::Report => '/reports/' . $parent->id . '/photos/new',
            default              => $parent->path() . '/photos/new',
        };
    }

    /** What the photos are being added to, for the page's heading. */
    private static function describe(GrowerCopy|Report|Growout $parent): string
    {
        return match (true) {
            $parent instanceof GrowerCopy => $parent->plantCode() . ($parent->plantName !== null ? ' · ' . $parent->plantName : ''),
            $parent instanceof Growout    => 'growout ' . $parent->code(),
            default                       => 'the ' . strtolower($parent->kind->label()) . ' of ' . $parent->period(),
        };
    }
}
