<?php

declare(strict_types=1);

namespace SarrSelectReg\Collections;

use SarrSelectReg\Audit\ModeratorReason;
use SarrSelectReg\Core\Controller;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\Request;
use SarrSelectReg\Core\Response;
use SarrSelectReg\Core\ValidationException;

/**
 * The later receipts of a collection record (D159, question f): more of the
 * same plant arriving after the first.
 *
 *   /copies/{id}/receipts/new                       add one (its holder, Moderators, Admins)
 *   /copies/{id}/receipts/{receipt_id}/edit         change one (same people)
 *   /copies/{id}/receipts/{receipt_id}/remove       take one off (POST only, same people)
 *
 * The receipts are listed on the record's page (CollectionController::show())
 * and on the plant's page. The rules live in LaterReceiptService.
 */
final class LaterReceiptController extends Controller
{
    /** @param array<string, string> $params */
    public function newForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);
        $this->app->growerCopyService()->guardManageable($user, $copy);

        return $this->formPage($copy, null, [], []);
    }

    /** @param array<string, string> $params */
    public function create(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);
        $input = self::input($request);

        try {
            $this->app->laterReceiptService()->add($user, $copy->id, $input);
        } catch (ValidationException $error) {
            return $this->formPage($copy, null, $input, $error->errors());
        }
        $this->flash()->success('Added the receipt.');

        return $this->redirect($copy->path() . '#receipts');
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);
        $this->app->growerCopyService()->guardManageable($user, $copy);
        $receipt = $this->app->laterReceiptService()->receiptOf($copy, self::receiptIdFrom($params));

        return $this->formPage($copy, $receipt, LaterReceiptService::toFormInput($receipt), []);
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);
        $service = $this->app->laterReceiptService();
        $receiptId = self::receiptIdFrom($params);
        $input = self::input($request);

        try {
            $changed = $service->update($user, $copy->id, $receiptId, $input);
        } catch (ValidationException $error) {
            return $this->formPage($copy, $service->receiptOf($copy, $receiptId), $input, $error->errors());
        }
        $this->flash()->success($changed ? 'Saved the receipt.' : 'No changes to save.');

        return $this->redirect($copy->path() . '#receipts');
    }

    /** @param array<string, string> $params */
    public function remove(Request $request, array $params): Response
    {
        $user = $this->requireUser($request);
        $copy = $this->copyFrom($params);

        try {
            $this->app->laterReceiptService()->remove($user, $copy->id, self::receiptIdFrom($params), $request->post('reason'));
            $this->flash()->success('Took the receipt off this record. It stays in the record\'s history.');
        } catch (ValidationException $error) {
            $this->flash()->error(implode(' ', $error->errors()));
        }

        return $this->redirect($copy->path() . '#receipts');
    }

    // ---- Helpers --------------------------------------------------------

    /**
     * The receipt form, empty for a new receipt.
     *
     * @param array<string, mixed>  $old    the values in form shape
     * @param array<string, string> $errors
     */
    private function formPage(GrowerCopy $copy, ?LaterReceipt $receipt, array $old, array $errors): Response
    {
        $user = $this->currentUser();
        $title = ($receipt === null ? 'Add a later receipt: ' : 'Change a later receipt: ') . $copy->plantCode();

        return $this->render('collections/receipt-form', [
            'copy'        => $copy,
            'receipt'     => $receipt,
            'members'     => $this->app->growerCopyReader()->possibleSources($copy),
            // The "Received as" choices (an Admin list), with the receipt's own if since retired.
            'receivedAsChoices' => $this->app->receivedAs()->choices($receipt?->receivedAs),
            // Only the holder chooses whether the source is shown, as on the record itself.
            'isHolder'    => $user?->id === $copy->userId,
            'needsReason' => ModeratorReason::isNeeded($user, $copy->userId),
            'old'         => $old,
            'errors'      => $errors,
        ], $title, $errors === [] ? 200 : 422);
    }

    /** @return array<string, mixed> the receipt form as submitted */
    private static function input(Request $request): array
    {
        $date = $request->postValue('received_date');

        return [
            'received_date'   => is_array($date) ? $date : [],
            'received_as'     => $request->post('received_as'),
            'number_received' => $request->post('number_received'),
            'from_user_id'    => $request->post('from_user_id'),
            'from_name'       => $request->post('from_name'),
            'show_source'     => $request->checked('show_source'),
            'reason'          => $request->post('reason'),
        ];
    }

    /** @param array<string, string> $params */
    private function copyFrom(array $params): GrowerCopy
    {
        $id = $params['id'] ?? '';
        $copy = ctype_digit($id) ? $this->app->growerCopyRepository()->find((int) $id) : null;

        return $copy ?? throw HttpException::notFound('There is no collection record at that address.');
    }

    /** @param array<string, string> $params */
    private static function receiptIdFrom(array $params): int
    {
        $id = $params['receipt_id'] ?? '';
        if (!ctype_digit($id)) {
            throw HttpException::notFound('That receipt is not listed in this collection record.');
        }

        return (int) $id;
    }
}
