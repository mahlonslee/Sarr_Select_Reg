<?php

declare(strict_types=1);

namespace SarrSelectReg\Photos;

use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\PageMeta;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Crosses\Growout;
use SarrSelectReg\Plants\Plant;

/**
 * Photos. They are listed on the page of the grower copy or Growout they
 * belong to (a plant's page shows those of its copies, a cross's page those
 * of its Growouts and plants), through templates/partials/photo-strip.php,
 * and each has a page of its own with its votes.
 *
 *   /photos/{id}                  the picture itself, a JPEG file
 *   /photos/{id}/thumb            its thumbnail, a JPEG file
 *   /photos/{id}/view             the photo's page: the picture large, details, votes; counts a view
 *   /photos/{id}/vote             vote for it, or take the vote back with vote=0 (POST only, signed-in members)
 *   /photos/{id}/main             pin it as its plant's main photo, or remove the pin (POST only)
 *   /photos/{id}/edit             caption, date, privacy, clone (its uploader, Moderators, Admins)
 *   /photos/{id}/frame            choose the square its thumbnail shows (POST only, same people)
 *   /photos/{id}/remove           take it down (POST only, same people)
 *
 * Adding photos is in PhotoUploadController.
 *
 * The picture files are not in the public folder. They are sent from here, so
 * that a private photo stays private even to someone who knows its address.
 *
 * The rules live in PhotoService and PhotoVoteService (the actions; the
 * details typed are checked by PhotoDetails) and PhotoReader (who may see and
 * do what, and the lists).
 */
final class PhotoController extends Controller
{
    /** How long a browser may keep a picture before asking again, in seconds. Never shared between people. */
    private const CACHE_SECONDS = 3600;

    /** @param array<string, string> $params */
    public function image(Request $request, array $params): Response
    {
        return $this->file($request, $params, false);
    }

    /** @param array<string, string> $params */
    public function thumb(Request $request, array $params): Response
    {
        return $this->file($request, $params, true);
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $photo = $this->photoFrom($params);
        $response = $this->showPage($photo, []);
        // After the page is made, so a private or removed photo (404 above) is never counted.
        $this->app->photoVoteService()->recordView($this->currentUser(), $photo, $request->clientIp(), $request->header('User-Agent'));

        return $response;
    }

    /** @param array<string, string> $params */
    public function vote(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $photo = $this->photoFrom($params);
        // The button sends vote=0 to take the vote back; anything else gives it.
        $voted = $this->app->photoVoteService()->setVote($user, $photo->id, $request->post('vote') !== '0');
        $this->flash()->success($voted ? 'Your vote is counted.' : 'Your vote was taken back.');

        return $this->redirect($photo->viewPath());
    }

    /** @param array<string, string> $params */
    public function pinMain(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $photo = $this->photoFrom($params);
        // The same answer for a photo this member may not see as for one that does not exist.
        if ($photo->plantId === null || !$this->app->photoReader()->canSee($user, $photo)) {
            throw HttpException::notFound('There is no photo at that address.');
        }
        $pin = $request->post('pin') === '1';

        try {
            $this->app->photoService()->pinMain($user, $photo->plantId, $pin ? $photo->id : null, $request->post('reason'));
        } catch (ValidationException $error) {
            return $this->showPage($photo, $error->errors());
        }

        $this->flash()->success($pin ? 'This photo is now the plant’s main photo.' : 'The pin was removed: the plant shows its most voted photo.');

        return $this->redirect('/plants/' . $photo->plantCode());
    }

    /** @param array<string, string> $params */
    public function frame(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $photo = $this->photoFrom($params);
        $input = [
            'frame_x'    => $request->post('frame_x'),
            'frame_y'    => $request->post('frame_y'),
            'frame_zoom' => $request->post('frame_zoom'),
            'reason'     => $request->post('reason'),
        ];

        try {
            $this->app->photoService()->frame($user, $photo->id, $input);
        } catch (ValidationException $error) {
            // As with "take down": this form's reason box has its own name on the page.
            $errors = $error->errors();
            $errors['frame_reason'] = $errors['reason'] ?? null;
            unset($errors['reason']);

            return $this->editPage($photo, PhotoDetails::toFormInput($photo), array_filter($errors));
        }

        $this->flash()->success('The thumbnail was made anew.');

        return $this->redirect($photo->editPath());
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $photo = $this->photoFrom($params);
        $this->app->photoService()->guardChangeable($user, $photo);

        return $this->editPage($photo, PhotoDetails::toFormInput($photo), []);
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $photo = $this->photoFrom($params);
        $input = PhotoInput::details($request);

        try {
            $changed = $this->app->photoService()->update($user, $photo->id, $input);
        } catch (ValidationException $error) {
            return $this->editPage($photo, $input, $error->errors());
        }

        $this->flash()->success($changed ? 'Saved the photo’s details.' : 'No changes to save.');

        return $this->redirect($photo->parentPath());
    }

    /** @param array<string, string> $params */
    public function remove(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $photo = $this->photoFrom($params);

        try {
            $this->app->photoService()->remove($user, $photo->id, $request->post('reason'));
        } catch (ValidationException $error) {
            // The reason box of the "take down" form is named differently on the page, so its
            // message does not land on the reason box of the details form.
            $errors = $error->errors();
            $errors['remove_reason'] = $errors['reason'] ?? null;
            unset($errors['reason']);

            return $this->editPage($photo, PhotoDetails::toFormInput($photo), array_filter($errors));
        }

        $this->flash()->success('The photo was taken down and its files were deleted.');

        return $this->redirect($photo->parentPath());
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     */
    private function editPage(Photo $photo, array $input, array $errors): Response
    {
        $user = $this->currentUser();

        return $this->render('photos/edit', [
            'photo'       => $photo,
            'clones'      => $photo->subject === PhotoSubject::GrowerCopy ? $this->app->growerCopyRepository()->clones($photo->subjectId) : [],
            'input'       => $input,
            'errors'      => $errors,
            // Anyone but the uploader gives a reason with each change (D61).
            'needsReason' => ModeratorReason::isNeeded($user, $photo->uploadedBy),
        ], 'Photo details', $errors === [] ? 200 : 422);
    }

    /** @param array<string, string> $errors from pinning */
    private function showPage(Photo $photo, array $errors): Response
    {
        $user = $this->currentUser();
        $photos = $this->app->photoReader();
        $item = $photos->visibleTo($user, [$photo])[0]
            // The same answer whether it is private, taken down or never existed.
            ?? throw HttpException::notFound('There is no photo at that address.');
        $plant = $photo->plantId === null ? null : $this->app->plantRepository()->find($photo->plantId);

        return $this->render('photos/show', [
            'item'        => $item,
            'plant'       => $plant,
            'signedIn'    => $user !== null,
            'canPin'      => $plant !== null && $photos->canPinAsMain($user, $plant, $photo),
            'isPinned'    => $plant !== null && $plant->mainPhotoId === $photo->id,
            'needsReason' => $plant !== null && ModeratorReason::isNeeded($user, $plant->createdBy),
            'errors'      => $errors,
        ], 'Photo', $errors === [] ? 200 : 422, $errors === [] ? $this->metaOf($photo, $plant) : PageMeta::closed());
    }

    /**
     * What a photo's own page tells search engines and link previews (D161
     * point 4, amending D154 point 2). A photo every visitor may see is a
     * public page, with the photo as its picture; any other photo's page stays
     * closed. The question is asked for a visitor, not for the viewer, so the
     * tags are the same whoever is signed in.
     *
     * The sentence names only what the page shows everyone: the plant (its ID,
     * name and stage) or the Growout. Never the caption or the uploader's name
     * (D154 point 3).
     */
    private function metaOf(Photo $photo, ?Plant $plant): PageMeta
    {
        if (!$this->app->photoReader()->canSee(null, $photo)) {
            return PageMeta::closed();
        }

        $sentence = $plant !== null
            ? 'A photo of ' . $plant->code() . ($plant->name !== null ? " {$plant->name}" : '')
                . ", a Sarracenia on record as {$plant->stage->label()}."
            : 'A photo from Growout ' . RecordCode::format(Growout::CODE_PREFIX, (int) $photo->growoutId)
                . ', a sowing of Sarracenia seed on the registry.';

        return PageMeta::open($sentence, $photo->path());
    }

    /**
     * A picture file, with how long a browser may keep it (DECISIONS D127).
     *
     * A photo every visitor may see is kept for an hour. Any other photo (a
     * private one, or one of a private report) is kept too, but the browser
     * must ask before each use: it sends back the file's mark (ETag), and gets
     * "unchanged" (304) only while this person may still see the photo. So a
     * photo is not shown from a browser's memory after the viewer lost the
     * right to see it.
     *
     * @param array<string, string> $params
     */
    private function file(Request $request, array $params, bool $thumb): Response
    {
        $photo = $this->photoFrom($params);
        $photos = $this->app->photoReader();
        $bytes = $photos->fileFor($this->currentUser(), $photo, $thumb);
        if ($bytes === null) {
            // The same answer whether it is private, taken down or never existed.
            throw HttpException::notFound('There is no photo at that address.');
        }

        if ($photos->canSee(null, $photo)) {
            return new Response($bytes, 200, [
                'Content-Type'   => 'image/jpeg',
                'Content-Length' => (string) strlen($bytes),
                // "private": kept by this person's browser only, never by a shared cache.
                'Cache-Control'  => 'private, max-age=' . self::CACHE_SECONDS,
                // PHP's session adds "never keep this" headers to every page; these two replace them.
                'Expires'        => gmdate('D, d M Y H:i:s', time() + self::CACHE_SECONDS) . ' GMT',
                'Pragma'         => 'private',
            ]);
        }

        $mark = '"' . sha1($bytes) . '"';
        $headers = [
            // "no-cache" does not mean "do not keep": it means "ask before each use".
            'Cache-Control' => 'private, no-cache',
            'ETag'          => $mark,
            'Expires'       => '0',
            'Pragma'        => 'private',
        ];
        if ($request->header('If-None-Match') === $mark) {
            return new Response('', 304, $headers);
        }

        return new Response($bytes, 200, $headers + [
            'Content-Type'   => 'image/jpeg',
            'Content-Length' => (string) strlen($bytes),
        ]);
    }

    /** @param array<string, string> $params */
    private function photoFrom(array $params): Photo
    {
        $id = PhotoInput::number($params);
        $photo = $id === null ? null : $this->app->photoRepository()->find($id);

        return $photo ?? throw HttpException::notFound('There is no photo at that address.');
    }
}
