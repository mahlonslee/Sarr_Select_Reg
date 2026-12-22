<?php

declare(strict_types=1);

/**
 * Every web address the site answers, in one place.
 *
 * Each line maps an HTTP method and a URL pattern to a controller method.
 * A part in braces, such as {code}, is captured and passed to the controller
 * in $params (for example /plants/{code} gives $params['code']).
 *
 * To add a page: add a route here, add the controller method, add a template.
 * See docs/ARCHITECTURE.md, "Adding a page".
 */

use SarrSelectReg\Admin\AdminController;
use SarrSelectReg\Audit\ChangeLogController;
use SarrSelectReg\Backups\BackupAdminController;
use SarrSelectReg\Collections\CollectionController;
use SarrSelectReg\Collections\LaterReceiptController;
use SarrSelectReg\Core\Router;
use SarrSelectReg\Corrections\CorrectionController;
use SarrSelectReg\Crosses\DirectionalCrossController;
use SarrSelectReg\Crosses\GrowoutController;
use SarrSelectReg\Crosses\SearchSuggestController;
use SarrSelectReg\Crosses\SeedCrossController;
use SarrSelectReg\Cultivars\CultivarController;
use SarrSelectReg\Fields\FieldAdminController;
use SarrSelectReg\Fields\OptionListAdminController;
use SarrSelectReg\Growers\GrowerController;
use SarrSelectReg\GrowerSheets\SheetImportController;
use SarrSelectReg\Pages\PageController;
use SarrSelectReg\Photos\PhotoController;
use SarrSelectReg\Photos\PhotoUploadController;
use SarrSelectReg\Plants\ClassificationController;
use SarrSelectReg\Plants\ClassificationNameAdminController;
use SarrSelectReg\Plants\IcpsController;
use SarrSelectReg\Plants\PedigreeController;
use SarrSelectReg\Plants\PlantActionController;
use SarrSelectReg\Plants\PlantController;
use SarrSelectReg\Plants\PlantFormController;
use SarrSelectReg\Plants\VarietyMatchAdminController;
use SarrSelectReg\Reports\ReportController;
use SarrSelectReg\Settings\SettingsAdminController;
use SarrSelectReg\Stages\PlantVoteController;
use SarrSelectReg\Stages\StageRequestController;
use SarrSelectReg\Users\AccountController;
use SarrSelectReg\Users\UserAdminController;

return static function (Router $router): void {
    // Public information pages.
    $router->get('/', [PageController::class, 'home']);
    $router->get('/about', [PageController::class, 'about']);
    $router->get('/privacy', [PageController::class, 'privacy']);

    // Signing in and out, registering.
    $router->get('/sign-in', [AccountController::class, 'signInForm']);
    $router->post('/sign-in', [AccountController::class, 'signIn']);
    $router->post('/sign-out', [AccountController::class, 'signOut']);
    $router->get('/register', [AccountController::class, 'registerForm']);
    $router->post('/register', [AccountController::class, 'register']);
    $router->get('/register/received', [AccountController::class, 'registrationReceived']);

    // My account.
    $router->get('/account', [AccountController::class, 'account']);
    $router->post('/account/profile', [AccountController::class, 'updateProfile']);
    $router->post('/account/time-zone', [AccountController::class, 'updateTimeZone']);
    $router->post('/account/password', [AccountController::class, 'changePassword']);
    $router->post('/account/photos', [AccountController::class, 'updatePhotoDefaults']);
    $router->post('/account/growers-listing', [AccountController::class, 'updateGrowersListing']);
    // Where a member holding a temporary password is sent until they have chosen their own (App::handle()).
    $router->get(AccountController::NEW_PASSWORD_PATH, [AccountController::class, 'newPasswordForm']);
    $router->post(AccountController::NEW_PASSWORD_PATH, [AccountController::class, 'chooseNewPassword']);

    // Growers: the members with something public under their name. Open to everyone.
    // {number} is the member's number; the page is "not found" unless the member is listed.
    $router->get('/growers', [GrowerController::class, 'index']);
    $router->get('/growers/{number}', [GrowerController::class, 'show']);

    // Suggestions under the search boxes (Home, Plants, Crosses), as JSON for search-suggest.js.
    $router->get('/search/suggest', [SearchSuggestController::class, 'suggest']);

    // Directional Crosses. {code} is a cross ID such as DC-000004.
    // /crosses/new must come before /crosses/{code}, or "new" would be read as an ID.
    $router->get('/crosses', [DirectionalCrossController::class, 'index']);
    $router->get('/crosses/new', [DirectionalCrossController::class, 'newForm']);
    $router->post('/crosses/new', [DirectionalCrossController::class, 'create']);
    $router->get('/crosses/{code}', [DirectionalCrossController::class, 'show']);
    $router->get('/crosses/{code}/edit', [DirectionalCrossController::class, 'editForm']);
    $router->post('/crosses/{code}/edit', [DirectionalCrossController::class, 'update']);
    $router->post('/crosses/{code}/reciprocal', [DirectionalCrossController::class, 'linkReciprocal']);
    $router->post('/crosses/{code}/reciprocal/remove', [DirectionalCrossController::class, 'unlinkReciprocal']);
    $router->post('/crosses/{code}/parents', [DirectionalCrossController::class, 'linkParent']);

    // Seed Crosses. New ones are added from their Directional Cross's page.
    $router->get('/crosses/{code}/seed-crosses/new', [SeedCrossController::class, 'newForm']);
    $router->post('/crosses/{code}/seed-crosses/new', [SeedCrossController::class, 'create']);
    $router->get('/seed-crosses/{code}', [SeedCrossController::class, 'show']);
    $router->get('/seed-crosses/{code}/edit', [SeedCrossController::class, 'editForm']);
    $router->post('/seed-crosses/{code}/edit', [SeedCrossController::class, 'update']);

    // Growouts. New ones are added from their Seed Cross's page. Losses are added from the growout's page.
    $router->get('/seed-crosses/{code}/growouts/new', [GrowoutController::class, 'newForm']);
    $router->post('/seed-crosses/{code}/growouts/new', [GrowoutController::class, 'create']);
    $router->get('/growouts/{code}', [GrowoutController::class, 'show']);
    $router->get('/growouts/{code}/edit', [GrowoutController::class, 'editForm']);
    $router->post('/growouts/{code}/edit', [GrowoutController::class, 'update']);
    $router->post('/growouts/{code}/losses', [GrowoutController::class, 'addLoss']);
    $router->post('/growouts/{code}/losses/{loss_id}/strike', [GrowoutController::class, 'strikeLoss']);

    // Individual Plant Records. {code} is a plant ID such as SARR-000017.
    // /plants/new must come before /plants/{code}, or "new" would be read as an ID.
    // A plant is picked out of a Growout from that Growout's page.
    $router->get('/plants', [PlantController::class, 'index']);
    // Browse by classification (D194): its own address, so the menu does not mark Plants as well.
    $router->get('/classification', [ClassificationController::class, 'index']);
    $router->get('/plants/new', [PlantFormController::class, 'newForm']);
    $router->post('/plants/new', [PlantFormController::class, 'create']);
    $router->get('/plants/{code}', [PlantController::class, 'show']);
    $router->get('/plants/{code}/pedigree', [PedigreeController::class, 'show']);
    $router->get('/plants/{code}/edit', [PlantFormController::class, 'editForm']);
    $router->post('/plants/{code}/edit', [PlantFormController::class, 'update']);
    $router->post('/plants/{code}/stage', [PlantActionController::class, 'changeStage']);
    $router->get('/plants/{code}/icps', [IcpsController::class, 'form']);
    $router->post('/plants/{code}/icps', [IcpsController::class, 'save']);
    $router->post('/plants/{code}/icps/suggest', [IcpsController::class, 'suggest']);
    $router->post('/plants/{code}/vote', [PlantVoteController::class, 'vote']);
    $router->get('/plants/{code}/requests/new', [StageRequestController::class, 'newForm']);
    $router->post('/plants/{code}/requests/new', [StageRequestController::class, 'create']);
    $router->get('/requests/{id}', [StageRequestController::class, 'show']);
    $router->post('/requests/{id}/withdraw', [StageRequestController::class, 'withdraw']);
    $router->post('/requests/{id}/decide', [StageRequestController::class, 'decide']);
    $router->post('/requests/{id}/take-back', [StageRequestController::class, 'takeBack']);
    $router->get('/reviews', [StageRequestController::class, 'queue']);
    $router->get('/my/requests', [StageRequestController::class, 'mine']);

    // Cultivars: one record for each cultivar name. {code} is a cultivar ID such as CV-000012.
    // /cultivars/new must come before /cultivars/{code}, or "new" would be read as an ID.
    $router->get('/cultivars', [CultivarController::class, 'index']);
    $router->get('/cultivars/new', [CultivarController::class, 'newForm']);
    $router->post('/cultivars/new', [CultivarController::class, 'create']);
    $router->get('/cultivars/{code}', [CultivarController::class, 'show']);
    $router->get('/cultivars/{code}/edit', [CultivarController::class, 'editForm']);
    $router->post('/cultivars/{code}/edit', [CultivarController::class, 'update']);
    $router->post('/cultivars/{code}/confirm', [CultivarController::class, 'confirm']);

    // Suggested corrections to a Plant or a cross level the member cannot edit (D162).
    // The record is named in the address: /corrections/new?kind=plant&id=17. The review
    // queue's section of open suggestions is part of /reviews above.
    $router->get('/corrections/new', [CorrectionController::class, 'newForm']);
    $router->post('/corrections/new', [CorrectionController::class, 'create']);
    $router->get('/corrections/{id}', [CorrectionController::class, 'show']);
    $router->post('/corrections/{id}/withdraw', [CorrectionController::class, 'withdraw']);
    $router->post('/corrections/{id}/accept', [CorrectionController::class, 'accept']);
    $router->post('/corrections/{id}/decline', [CorrectionController::class, 'decline']);
    $router->post('/corrections/{id}/close', [CorrectionController::class, 'close']);
    $router->get('/my/suggestions', [CorrectionController::class, 'mine']);
    $router->post('/plants/{code}/parents', [PlantActionController::class, 'linkParent']);
    $router->post('/plants/{code}/remove', [PlantActionController::class, 'remove']);
    $router->post('/plants/{code}/restore', [PlantActionController::class, 'restore']);
    $router->post('/plants/{code}/merge', [PlantActionController::class, 'merge']);
    $router->get('/growouts/{code}/plants/new', [PlantFormController::class, 'pickForm']);
    $router->post('/growouts/{code}/plants/new', [PlantFormController::class, 'pick']);

    // Grower copies: who grows which plant. {id} is the copy's number; a copy has no
    // public ID of its own. A copy is added from the plant's page.
    $router->get('/my/collection', [CollectionController::class, 'mine']);
    $router->post('/plants/{code}/copies/new', [CollectionController::class, 'add']);

    // Importing a spreadsheet into one's own collection (D233), one page a step. Nothing is
    // made before the last: upload, match the columns, check the rows, confirm.
    $router->get('/my/collection/import', [SheetImportController::class, 'uploadForm']);
    $router->post('/my/collection/import', [SheetImportController::class, 'upload']);
    $router->post('/my/collection/import/cancel', [SheetImportController::class, 'cancel']);
    $router->post('/my/collection/import/sheet', [SheetImportController::class, 'useSheet']);
    $router->get('/my/collection/import/columns', [SheetImportController::class, 'columnsForm']);
    $router->post('/my/collection/import/columns', [SheetImportController::class, 'matchColumns']);
    $router->get('/my/collection/import/check', [SheetImportController::class, 'checkForm']);
    $router->post('/my/collection/import/check', [SheetImportController::class, 'choose']);
    $router->get('/my/collection/import/confirm', [SheetImportController::class, 'confirmForm']);
    $router->post('/my/collection/import/confirm', [SheetImportController::class, 'import']);

    $router->get('/copies/{id}', [CollectionController::class, 'show']);
    $router->get('/copies/{id}/edit', [CollectionController::class, 'editForm']);
    $router->post('/copies/{id}/edit', [CollectionController::class, 'update']);
    $router->post('/copies/{id}/end', [CollectionController::class, 'end']);
    $router->post('/copies/{id}/reopen', [CollectionController::class, 'reopen']);
    $router->post('/copies/{id}/clones', [CollectionController::class, 'addClone']);
    $router->post('/copies/{id}/clones/{clone_id}/edit', [CollectionController::class, 'relabelClone']);
    $router->post('/copies/{id}/clones/{clone_id}/end', [CollectionController::class, 'endClone']);
    $router->post('/copies/{id}/clones/{clone_id}/reopen', [CollectionController::class, 'reopenClone']);
    // Later receipts of the same plant, listed on the copy's page (D159, question f).
    $router->get('/copies/{id}/receipts/new', [LaterReceiptController::class, 'newForm']);
    $router->post('/copies/{id}/receipts/new', [LaterReceiptController::class, 'create']);
    $router->get('/copies/{id}/receipts/{receipt_id}/edit', [LaterReceiptController::class, 'editForm']);
    $router->post('/copies/{id}/receipts/{receipt_id}/edit', [LaterReceiptController::class, 'update']);
    $router->post('/copies/{id}/receipts/{receipt_id}/remove', [LaterReceiptController::class, 'remove']);

    // Notes and grow reports. They are listed on the page of the grower copy or Growout
    // they are about; {id} after /reports is the report's number.
    $router->get('/copies/{id}/reports/new', [ReportController::class, 'newForCopy']);
    $router->post('/copies/{id}/reports/new', [ReportController::class, 'createForCopy']);
    $router->get('/growouts/{code}/reports/new', [ReportController::class, 'newForGrowout']);
    $router->post('/growouts/{code}/reports/new', [ReportController::class, 'createForGrowout']);
    $router->get('/reports/{id}/edit', [ReportController::class, 'editForm']);
    $router->post('/reports/{id}/edit', [ReportController::class, 'update']);
    $router->post('/reports/{id}/kind', [ReportController::class, 'changeKind']);
    $router->post('/reports/{id}/strike', [ReportController::class, 'strike']);

    // Photos. They are shown on the page of the grower copy or Growout they belong to;
    // {id} after /photos is the photo's number. /photos/{id} and /photos/{id}/thumb are
    // the picture files themselves, sent only to those who may see the photo.
    $router->get('/copies/{id}/photos/new', [PhotoUploadController::class, 'newForCopy']);
    $router->post('/copies/{id}/photos/new', [PhotoUploadController::class, 'uploadToCopy']);
    $router->get('/growouts/{code}/photos/new', [PhotoUploadController::class, 'newForGrowout']);
    $router->post('/growouts/{code}/photos/new', [PhotoUploadController::class, 'uploadToGrowout']);
    $router->get('/reports/{id}/photos/new', [PhotoUploadController::class, 'newForReport']);
    $router->post('/reports/{id}/photos/new', [PhotoUploadController::class, 'uploadToReport']);
    $router->get('/photos/{id}', [PhotoController::class, 'image']);
    $router->get('/photos/{id}/thumb', [PhotoController::class, 'thumb']);
    $router->get('/photos/{id}/view', [PhotoController::class, 'show']);
    $router->post('/photos/{id}/vote', [PhotoController::class, 'vote']);
    $router->post('/photos/{id}/main', [PhotoController::class, 'pinMain']);
    $router->post('/photos/{id}/frame', [PhotoController::class, 'frame']);
    $router->get('/photos/{id}/edit', [PhotoController::class, 'editForm']);
    $router->post('/photos/{id}/edit', [PhotoController::class, 'update']);
    $router->post('/photos/{id}/remove', [PhotoController::class, 'remove']);

    // Admin home: links to every admin page.
    $router->get('/admin', [AdminController::class, 'index']);

    // Admin: user accounts.
    $router->get('/admin/users', [UserAdminController::class, 'index']);
    $router->post('/admin/users/{id}/role', [UserAdminController::class, 'changeRole']);
    $router->post('/admin/users/{id}/block', [UserAdminController::class, 'block']);
    $router->post('/admin/users/{id}/unblock', [UserAdminController::class, 'unblock']);
    $router->post('/admin/users/{id}/approve', [UserAdminController::class, 'approve']);
    $router->post('/admin/users/{id}/decline', [UserAdminController::class, 'decline']);
    $router->post('/admin/users/{id}/temporary-password', [UserAdminController::class, 'temporaryPassword']);
    $router->post('/admin/users/{id}/close', [UserAdminController::class, 'close']);

    // Admin: the change log, every entry. The history of one record is for
    // Moderators too, so it is not under /admin; {kind} is the kind of record
    // as Audit\LoggedKind spells it in an address, e.g. /history/plant/17.
    $router->get('/admin/change-log', [ChangeLogController::class, 'index']);
    $router->get('/history/{kind}/{id}', [ChangeLogController::class, 'history']);

    // Admin: backups of the database and the photos. The page makes, lists
    // and verifies; nothing here downloads, deletes or restores one (D141).
    $router->get('/admin/backups', [BackupAdminController::class, 'index']);
    $router->post('/admin/backups', [BackupAdminController::class, 'make']);
    $router->post('/admin/backups/verify', [BackupAdminController::class, 'verify']);

    // Admin: the settings an Admin can change without touching a file
    // (Settings\Setting lists them). "reset" puts one back to its default.
    $router->get('/admin/settings', [SettingsAdminController::class, 'index']);
    $router->post('/admin/settings', [SettingsAdminController::class, 'save']);
    $router->post('/admin/settings/reset', [SettingsAdminController::class, 'reset']);

    // Admin: custom fields. {type} is a record type slug, e.g. directional-cross.
    $router->get('/admin/fields', [FieldAdminController::class, 'index']);
    $router->get('/admin/fields/{type}', [FieldAdminController::class, 'recordType']);
    $router->get('/admin/fields/{type}/new', [FieldAdminController::class, 'newForm']);
    $router->post('/admin/fields/{type}/new', [FieldAdminController::class, 'create']);
    $router->get('/admin/fields/{type}/preview', [FieldAdminController::class, 'preview']);
    $router->post('/admin/fields/{type}/preview', [FieldAdminController::class, 'checkPreview']);
    $router->get('/admin/field/{id}', [FieldAdminController::class, 'editForm']);
    $router->post('/admin/field/{id}', [FieldAdminController::class, 'update']);
    $router->post('/admin/field/{id}/move', [FieldAdminController::class, 'move']);
    $router->post('/admin/field/{id}/retire', [FieldAdminController::class, 'retire']);
    $router->post('/admin/field/{id}/restore', [FieldAdminController::class, 'restore']);
    $router->post('/admin/field/{id}/delete', [FieldAdminController::class, 'delete']);

    // Admin: dropdown lists and their choices.
    $router->get('/admin/lists', [OptionListAdminController::class, 'index']);
    $router->post('/admin/lists', [OptionListAdminController::class, 'create']);
    $router->get('/admin/lists/{id}', [OptionListAdminController::class, 'show']);
    $router->post('/admin/lists/{id}', [OptionListAdminController::class, 'update']);
    $router->post('/admin/lists/{id}/items', [OptionListAdminController::class, 'addItems']);
    $router->post('/admin/lists/{id}/sort-alpha', [OptionListAdminController::class, 'sortAlphabetically']);
    $router->post('/admin/lists/{id}/retire', [OptionListAdminController::class, 'retire']);
    $router->post('/admin/lists/{id}/restore', [OptionListAdminController::class, 'restore']);
    $router->post('/admin/lists/{id}/delete', [OptionListAdminController::class, 'delete']);
    $router->post('/admin/list-items/{id}', [OptionListAdminController::class, 'updateItem']);
    $router->post('/admin/list-items/{id}/move', [OptionListAdminController::class, 'moveItem']);
    $router->post('/admin/list-items/{id}/retire', [OptionListAdminController::class, 'retireItem']);
    $router->post('/admin/list-items/{id}/restore', [OptionListAdminController::class, 'restoreItem']);
    $router->post('/admin/list-items/{id}/delete', [OptionListAdminController::class, 'deleteItem']);

    // Admin: what others call the species, varieties and hybrids (D228).
    $router->get('/admin/classification-names', [ClassificationNameAdminController::class, 'index']);
    $router->post('/admin/classification-names', [ClassificationNameAdminController::class, 'create']);
    $router->get('/admin/classification-names/{id}', [ClassificationNameAdminController::class, 'editForm']);
    $router->post('/admin/classification-names/{id}', [ClassificationNameAdminController::class, 'update']);
    $router->post('/admin/classification-names/{id}/remove', [ClassificationNameAdminController::class, 'remove']);

    // Admin: varieties read from plant names, for an Admin to tick or strike
    // (D195). Nothing is set without a tick.
    $router->get('/admin/variety-matches', [VarietyMatchAdminController::class, 'index']);
    $router->post('/admin/variety-matches', [VarietyMatchAdminController::class, 'decide']);
    $router->post('/admin/variety-matches/unstrike', [VarietyMatchAdminController::class, 'unstrike']);
};
