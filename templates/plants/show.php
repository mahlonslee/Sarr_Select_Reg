<?php
/**
 * One Individual Plant Record, as a run of cards (D159, PLANT_PAGE_PLAN.md):
 * the header (photo, ID, name, stage and pills), Identity, Makeup beside
 * Traits, Origin and More details, each a partial in templates/plants/show/;
 * then Photos, Family, Notes and grow reports, Collections (also a partial,
 * after the photos and reports since D183), Used as a parent, Evidence, Stage
 * and Moderator tools; and the foot line (added by, last changed, history).
 *
 * @var \SarrSelectReg\Core\View       $this
 * @var \SarrSelectReg\Plants\Plant    $plant
 * @var array<string, list<array{section: ?string, label: string, value: string, is_public: bool}>> $cardRows its custom fields, sorted by the card that draws them (Plants\PlantCards::sortRows())
 * @var bool                           $canEdit
 * @var array{canSuggest: bool, open: list<\SarrSelectReg\Corrections\CorrectionSuggestion>, seesAll: bool} $correctionLink CorrectionReader::linkFor()
 * @var bool                           $needsReason  true for a Moderator or Admin on someone else's plant (D61)
 * @var list<\SarrSelectReg\Plants\StageChange> $stageHistory newest first
 * @var \SarrSelectReg\Plants\StageChange|null $placedDirectly the change that put it at its present stage without a request, for Cultivar and above (D113)
 * @var list<\SarrSelectReg\Plants\Stage> $stageTargets the stages this viewer may move the plant to by hand, lowest first (Stages\StageRules)
 * @var list<\SarrSelectReg\Plants\Plant> $sameNamed    other plants with the same name
 * @var list<\SarrSelectReg\Crosses\DirectionalCross> $childCrosses the first crosses with this plant linked as a parent
 * @var list<\SarrSelectReg\Plants\Plant> $childPlants  the first of its offspring: plants with this plant linked as a parent, on their own record or through their cross (D136)
 * @var \SarrSelectReg\Core\ShowMore   $moreCrosses  how many of those crosses are shown, and $morePlants of those plants
 * @var \SarrSelectReg\Core\ShowMore   $morePlants
 * @var \SarrSelectReg\Core\ShowMore   $morePhotos   how many of its photos are shown, and $moreReports of its reports
 * @var \SarrSelectReg\Core\ShowMore   $moreReports
 * @var array{path: string, query: array<string, scalar>} $moreLink what the "Show more" links start from (partials/show-more.php)
 * @var \SarrSelectReg\Plants\PlantMakeup $makeup its hybrid class and species shares (D159); may be empty
 * @var \SarrSelectReg\Plants\PlantTraits $traits its traits (D159); may have nothing recorded
 * @var bool                           $canModerate   may remove or merge the record (Moderators, Admins)
 * @var \SarrSelectReg\Plants\Plant|null $podParentPlant    the plant record the pod parent is linked to
 * @var \SarrSelectReg\Plants\Plant|null $pollenParentPlant the same for the pollen parent
 * @var array<int, \SarrSelectReg\Photos\Photo> $parentThumbs the main photos of those two records, by plant ID (D183)
 * @var array{count: int, backups: int, named: list<\SarrSelectReg\Collections\GrowerCopy>, more: \SarrSelectReg\Core\ShowMore, sources: array<int, ?string>, receipts: array<int, list<array<string, mixed>>>, columns: array<string, bool>} $holders growing copies, how many of them are not the adder's own (backups), the first of those whose holder this viewer is told (Moderators and Admins: all, D62), and how many of those there are (GrowerCopyReader::holdersOf())
 * @var bool                           $signedIn
 * @var array<string, mixed>           $evidence the evidence summary and the Cultivar guidelines (EvidenceService::summary())
 * @var \SarrSelectReg\Stages\StageRequest|null $openRequest the request for a higher stage now waiting for a decision (D82)
 * @var \SarrSelectReg\Stages\StageRequest|null $icpsSuggestion a Moderator's suggestion about the ICPS designation now waiting for an Admin (D100)
 * @var string|null                    $icpsLink the words of the link to the ICPS page: for an Admin who sets it, a Moderator who suggests; null for everyone else
 * @var \SarrSelectReg\Plants\Stage|null $requestTarget the stage a member can ask for now (Stages\StageRules), or null
 * @var list<\SarrSelectReg\Stages\StageRequest> $pastRequests its requests that are no longer open, newest first (D92)
 * @var array{count: int, canVote: bool, voted: bool} $interest votes of interest in the plant (PlantVoteService::summary())
 * @var list<array<string, mixed>>     $reports the newest notes and grow reports of its copies (ReportReader::latestForPlant())
 * @var \SarrSelectReg\Collections\GrowerCopy|null $myCopy the viewer's own copy of this plant, growing or ended
 * @var \SarrSelectReg\Collections\ReceivedAs $receivedAs the words of each "Received as" choice
 * @var \SarrSelectReg\Photos\Photo|null  $mainPhoto    its main photo (D48): the pinned one, or the most voted everyone may see, or null
 * @var bool                           $mainPinned   true when a main photo was pinned by hand
 * @var list<array<string, mixed>>     $family       the first relatives with a main photo (partials/family-thumbs.php)
 * @var \SarrSelectReg\Core\ShowMore   $moreFamily   how many of them are shown, and how many there are
 * @var list<array<string, mixed>>     $photos       the first photos of its copies and their reports (PhotoSectionReader::topOfPlant())
 */
use SarrSelectReg\Plants\PlantCards;
use SarrSelectReg\Plants\PlantRemovalService;
use SarrSelectReg\Plants\PlantStageService;
use SarrSelectReg\Plants\Stage;

?>
<p class="breadcrumb">
    <?php if ($plant->isFromGrowout()): ?>
        <a href="<?= $this->e($this->url('/crosses')) ?>">Crosses</a> ›
        <a href="<?= $this->e($this->url('/crosses/' . $plant->directionalCrossCode())) ?>"><?= $this->e($plant->directionalCrossCode()) ?></a> ›
        <a href="<?= $this->e($this->url('/seed-crosses/' . $plant->seedCrossCode())) ?>"><?= $this->e($plant->seedCrossCode()) ?></a> ›
        <a href="<?= $this->e($this->url('/growouts/' . $plant->growoutCode())) ?>"><?= $this->e($plant->growoutCode()) ?></a> ›
    <?php else: ?>
        <a href="<?= $this->e($this->url('/plants')) ?>">Plants</a> ›
    <?php endif; ?>
</p>

<?= $this->partial('plants/show/header', [
    'plant' => $plant, 'mainPhoto' => $mainPhoto, 'hybridClass' => $makeup->class,
    'traitPills' => $traits->pills(), 'canEdit' => $canEdit,
]) ?>

<?= $this->partial('plants/show/identity', ['plant' => $plant, 'sameNamed' => $sameNamed, 'rows' => $cardRows[PlantCards::IDENTITY]]) ?>

<?php // Makeup and Traits stand side by side on a wide screen; one alone takes the full width (.card-pair). ?>
<div class="card-pair">
    <?= $this->partial('plants/show/makeup', [
        'plant' => $plant, 'makeup' => $makeup, 'rows' => $cardRows[PlantCards::MAKEUP], 'canEdit' => $canEdit,
    ]) ?>
    <?= $this->partial('plants/show/traits', [
        'plant' => $plant, 'traits' => $traits, 'rows' => $cardRows[PlantCards::TRAITS], 'canEdit' => $canEdit,
    ]) ?>
</div>

<?= $this->partial('plants/show/origin', [
    'plant' => $plant, 'podParentPlant' => $podParentPlant, 'pollenParentPlant' => $pollenParentPlant,
    'parentThumbs' => $parentThumbs, 'rows' => $cardRows[PlantCards::ORIGIN], 'canEdit' => $canEdit, 'needsReason' => $needsReason,
]) ?>

<?= $this->partial('plants/show/more-details', ['rows' => $cardRows[PlantCards::MORE_DETAILS]]) ?>

<?php
// The Photos card's line about the main photo (D48) must be true in each case: a main photo
// at the top, pinned or most voted; photos but none every visitor may see, so no main photo;
// or no photos yet.
if ($mainPhoto !== null) {
    $mainLine = ($mainPinned ? 'The main photo above was pinned by hand.' : 'The main photo above is the one with the most votes.')
        . ' Open a photo to vote for it.';
} elseif ($photos !== []) {
    $mainLine = 'It has no main photo yet: only a photo every visitor may see can be the main photo. Open a photo to vote for it.';
} else {
    $mainLine = 'The photo with the most votes becomes its main photo, at the top of this page.';
}
?>
<?= $this->partial('partials/photo-strip', [
    'items' => $photos, 'heading' => 'Photos', 'linkCopy' => true, 'more' => $morePhotos, 'moreLink' => $moreLink,
    'intro' => 'From the growers who hold this plant, the most voted first. Each grower adds theirs on their own record of it. '
        . $mainLine,
]) ?>

<?= $this->partial('partials/family-thumbs', ['family' => $family, 'more' => $moreFamily, 'moreLink' => $moreLink]) ?>

<?= $this->partial('partials/report-list', [
    'items' => $reports, 'heading' => 'Notes and grow reports', 'linkCopy' => true, 'more' => $moreReports, 'moreLink' => $moreLink,
    'intro' => 'From the growers who hold this plant. Each grower adds theirs on their own record of it.',
]) ?>

<?php // Below the photos and reports: on a widely grown plant it is a long list (D183). ?>
<?= $this->partial('plants/show/collections', [
    'plant' => $plant, 'holders' => $holders, 'myCopy' => $myCopy, 'signedIn' => $signedIn, 'moreLink' => $moreLink,
    'receivedAs' => $receivedAs,
]) ?>

<?php if ($childCrosses !== [] || $childPlants !== []): ?>
<section class="card">
    <h2>Used as a parent</h2>
    <?php if ($childCrosses !== []): ?>
    <ul id="<?= $this->e($moreCrosses->name) ?>">
        <?php foreach ($childCrosses as $cross): ?>
            <li>
                <a href="<?= $this->e($this->url($cross->path())) ?>"><?= $this->e($cross->code()) ?></a>
                <?= $this->e($cross->title()) ?>
                <span class="muted">(<?= $cross->isSelf ? 'self-pollinated' : ($cross->podParentPlantId === $plant->id && $cross->pollenParentPlantId === $plant->id
                    ? 'both parents' : ($cross->podParentPlantId === $plant->id ? 'pod parent' : 'pollen parent')) ?>)</span>
            </li>
        <?php endforeach; ?>
    </ul>
    <?= $this->partial('partials/show-more', ['more' => $moreCrosses, 'moreLink' => $moreLink]) ?>
    <?php endif; ?>
    <?php if ($childPlants !== []): ?>
    <ul id="<?= $this->e($morePlants->name) ?>">
        <?php foreach ($childPlants as $child): ?>
            <li>
                <a href="<?= $this->e($this->url($child->path())) ?>"><?= $this->e($child->code()) ?></a>
                <?= $this->e((string) ($child->name ?? $child->parentsTitle())) ?>
                <?php // A plant from a Growout has the link through its cross, so say which (D136). ?>
                <span class="muted">(<?= $this->e($child->parentRoleOf($plant->id)) ?><?php if ($child->isFromGrowout()): ?>, through <a href="<?= $this->e($this->url('/crosses/' . $child->directionalCrossCode())) ?>"><?= $this->e($child->directionalCrossCode()) ?></a><?php endif; ?>)</span>
            </li>
        <?php endforeach; ?>
    </ul>
    <?= $this->partial('partials/show-more', ['more' => $morePlants, 'moreLink' => $moreLink]) ?>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
    <h2>Evidence</h2>
    <p class="muted">What is on record about how widely this plant is grown and how well it is documented. Only what everyone may see is counted.</p>
    <?= $this->partial('partials/evidence-summary', ['evidence' => $evidence]) ?>

    <h3>Interest</h3>
    <p>
        <?php if ($interest['count'] === 0): ?>
            <span class="muted">No member has voted their interest in this plant yet.</span>
        <?php else: ?>
            <?= $this->e((string) $interest['count']) ?> <?= $interest['count'] === 1 ? 'member has' : 'members have' ?> voted their interest in this plant.
        <?php endif; ?>
    </p>
    <?php if ($interest['canVote']): ?>
        <form method="post" action="<?= $this->e($this->url($plant->path() . '/vote')) ?>">
            <?= $this->csrfField() ?>
            <input type="hidden" name="vote" value="<?= $interest['voted'] ? '0' : '1' ?>">
            <button type="submit" class="btn<?= $interest['voted'] ? ' btn--outline' : '' ?>">
                <?= $interest['voted'] ? 'Take my vote back' : 'I am interested in this plant' ?>
            </button>
        </form>
    <?php elseif (!$signedIn): ?>
        <p class="muted">Sign in to vote your interest in this plant.</p>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Stage</h2>
    <p>
        <?= $this->partial('partials/stage-pill', ['plant' => $plant]) ?>
    </p>
    <?php if ($plant->icpsRegistered): ?>
        <p>
            Registered with the ICPS as <strong><?= $this->e((string) $plant->icpsName) ?></strong>.
            <?php if ($plant->icpsNote !== null): ?>Published: <?= $this->e($plant->icpsNote) ?><?php endif; ?>
        </p>
    <?php endif; ?>
    <?php if ($icpsSuggestion !== null): ?>
        <p>
            <?= $this->e($icpsSuggestion->requestedByName) ?> suggested a change to the ICPS designation on
            <?= $this->e($this->localDate($icpsSuggestion->createdAt)) ?>. An Admin decides.
            <a href="<?= $this->e($this->url($icpsSuggestion->path())) ?>">Read request <?= $this->e((string) $icpsSuggestion->id) ?></a>
        </p>
    <?php endif; ?>
    <?php if ($icpsLink !== null && !$plant->isRemoved()): ?>
        <p><a class="btn btn--outline" href="<?= $this->e($this->url($plant->path() . '/icps')) ?>"><?= $this->e($icpsLink) ?></a></p>
    <?php endif; ?>
    <?php if ($placedDirectly !== null): ?>
        <p class="muted">
            Placed at <?= $this->e($plant->stage->label()) ?> directly by <?= $this->e($placedDirectly->changedByName) ?>
            on <?= $this->e($this->localDate($placedDirectly->changedAt)) ?>, without a request.
        </p>
    <?php endif; ?>
    <?php if ($stageHistory === []): ?>
        <p class="muted">The stage has not changed since this plant was added.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr><th>When</th><th>From</th><th>To</th><th>Note</th><th>By</th></tr>
                </thead>
                <tbody>
                <?php foreach ($stageHistory as $change): ?>
                    <tr>
                        <td class="nowrap"><?= $this->e($this->localDate($change->changedAt)) ?></td>
                        <td><?= $this->e($change->from->label()) ?></td>
                        <td><?= $this->e($change->to->label()) ?></td>
                        <td>
                            <?php if ($change->requestId !== null): ?>
                                <a href="<?= $this->e($this->url('/requests/' . $change->requestId)) ?>">Request <?= $this->e((string) $change->requestId) ?></a> approved
                            <?php else: ?>
                                <?= $this->e($change->note) ?>
                            <?php endif; ?>
                        </td>
                        <td><?= $this->e($change->changedByName) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($plant->stage->rank() >= Stage::Select->rank()): ?>
        <?php if ($holders['backups'] === 0): ?>
            <p class="muted">
                Not yet backed up in another grower's collection. A plant worth keeping is safest when a second
                grower holds it too, and it shows how the plant does in other conditions.
            </p>
        <?php else: ?>
            <p>Backed up in <?= $this->e((string) $holders['backups']) ?> other <?= $holders['backups'] === 1 ? 'collection' : 'collections' ?>.</p>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($openRequest !== null): ?>
        <h3>Request in progress</h3>
        <p>
            <?= $this->e($openRequest->requestedByName) ?> asked for this plant to become a
            <strong><?= $this->e($openRequest->asksFor()) ?></strong> on <?= $this->e($this->localDate($openRequest->createdAt)) ?>.
            <?= $openRequest->awaitsSecondApproval() ? 'It has one approval and waits for a second.' : 'A Moderator or Admin decides.' ?>
            <a href="<?= $this->e($this->url($openRequest->path())) ?>">Read request <?= $this->e((string) $openRequest->id) ?></a>
        </p>
    <?php elseif ($requestTarget !== null): ?>
        <h3>The next stage: <?= $this->e($requestTarget->label()) ?></h3>
        <p class="muted">
            <?= $this->e($requestTarget->meaning()) ?> It is reached by a request, which any member can make
            and a Moderator or Admin decides.
        </p>
        <?php if ($signedIn): ?>
            <p><a class="btn btn--outline" href="<?= $this->e($this->url($plant->path() . '/requests/new')) ?>">Ask for <?= $this->e($requestTarget->label()) ?></a></p>
        <?php else: ?>
            <p class="muted">Sign in to ask for it.</p>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($pastRequests !== []): ?>
        <h3>Earlier requests</h3>
        <?= $this->partial('partials/request-table', ['requests' => $pastRequests]) ?>
    <?php endif; ?>

    <?php if ($stageTargets !== []): ?>
        <?php $only =count($stageTargets) === 1 ? $stageTargets[0] : null; ?>
        <h3>Change the stage</h3>
        <dl class="facts">
            <?php foreach ($stageTargets as $target): ?>
                <dt><?= $this->e($target->label()) ?></dt>
                <dd class="muted"><?= $this->e($target->meaning()) ?></dd>
            <?php endforeach; ?>
        </dl>
        <form method="post" action="<?= $this->e($this->url($plant->path() . '/stage')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <?php if ($only !== null): ?>
                <input type="hidden" name="stage" value="<?= $this->e($only->value) ?>">
            <?php else: ?>
                <div class="form-field">
                    <label for="field-stage">Move to</label>
                    <select name="stage" id="field-stage" required>
                        <option value="">Choose a stage</option>
                        <?php foreach ($stageTargets as $target): ?>
                            <option value="<?= $this->e($target->value) ?>">
                                <?= $this->e($target->label()) ?><?= $target->rank() < $plant->stage->rank() ? ' (set back)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <?= $this->partial('partials/form-field', [
                'name' => 'note', 'label' => 'Note (required)', 'required' => true,
                'maxlength' => PlantStageService::NOTE_MAX,
                'help' => 'Why the stage is changing, for example "darkest veining in the batch". It is kept in the stage history'
                    . ($needsReason ? ' and is your reason for changing someone else\'s record.' : '.'),
            ]) ?>
            <button type="submit" class="btn">
                <?= $only === null ? 'Change the stage' : ($only->rank() > $plant->stage->rank() ? 'Mark as ' . $this->e($only->label()) : 'Set back to ' . $this->e($only->label())) ?>
            </button>
        </form>
    <?php endif; ?>
</section>

<?php if ($canModerate): ?>
<section class="card">
    <h2>Moderator tools</h2>
    <p class="muted">Nothing is deleted. Both actions are recorded with your name and the reason.</p>

    <h3>Merge into another record</h3>
    <p class="muted">
        For two records of the same plant. This record is hidden and its address forwards to the record you name.
        Parent links that point here move to that record. This record's name and its parts, makeup (hybrid class and
        species shares), traits, stage history and custom fields are not copied, so check the other record first. A merge cannot be undone with Restore.
    </p>
    <form method="post" action="<?= $this->e($this->url($plant->path() . '/merge')) ?>" class="form-stack">
        <?= $this->csrfField() ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'into_code', 'label' => 'ID of the record to keep', 'required' => true, 'maxlength' => 20,
            'help' => 'For example SARR-000012 (SARR-12 also works).',
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'reason', 'id' => 'field-merge-reason', 'label' => 'Reason (required)', 'required' => true,
            'maxlength' => PlantRemovalService::REASON_MAX,
        ]) ?>
        <button type="submit" class="btn btn--outline">Merge into that record</button>
    </form>

    <h3>Remove this record</h3>
    <p class="muted">
        For a record made by mistake. It is hidden from the lists and its address says it was removed.
        A Moderator can restore it from that page.
    </p>
    <form method="post" action="<?= $this->e($this->url($plant->path() . '/remove')) ?>" class="form-stack">
        <?= $this->csrfField() ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'reason', 'id' => 'field-remove-reason', 'label' => 'Reason (required)', 'required' => true,
            'maxlength' => PlantRemovalService::REASON_MAX,
        ]) ?>
        <button type="submit" class="btn btn--danger">Remove this record</button>
    </form>
</section>
<?php endif; ?>

<?= $this->partial('partials/correction-link', ['target' => \SarrSelectReg\Corrections\CorrectionTarget::Plant, 'id' => $plant->id, 'link' => $correctionLink]) ?>

<?= $this->partial('plants/show/foot', ['plant' => $plant]) ?>
