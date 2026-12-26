<?php
/**
 * One cultivar's page (D249): its name and registration, what is published
 * about it, the plant that is the cultivar, and the plants received under its
 * name. Open to everyone; the Edit button and the form that confirms a plant
 * are for Moderators and Admins.
 *
 * @var \SarrSelectReg\Core\View                 $this
 * @var \SarrSelectReg\Cultivars\Cultivar        $cultivar
 * @var \SarrSelectReg\Plants\Plant|null         $plant        its confirmed plant, or null
 * @var list<\SarrSelectReg\Plants\PlantOtherName> $otherNames the other names of that plant, which are the cultivar's (D227)
 * @var list<\SarrSelectReg\Plants\Plant>        $earlier      plants that were its confirmed plant before
 * @var list<\SarrSelectReg\Plants\Plant>        $labelled     the first plants labelled as it
 * @var \SarrSelectReg\Core\ShowMore             $moreLabelled how many of them are shown
 * @var array{path: string, query: array<string, scalar>} $moreLink
 * @var array<int, \SarrSelectReg\Photos\Photo>  $thumbs       plant id => its main photo
 * @var bool                                     $canEdit
 * @var bool                                     $canConfirm   true for a Moderator or Admin, while it is an ICPS cultivar without a plant
 * @var array{plant_code: string, reason: string} $old         the confirm form, after a refusal
 * @var array<string, string>                    $errors
 */

use SarrSelectReg\Audit\LoggedKind;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Cultivars\CultivarService;
use SarrSelectReg\Plants\Plant;

?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => [['label' => 'Cultivars', 'path' => '/cultivars']]]) ?>

<section class="card">
    <div class="card__header">
        <h1><?= $this->e($cultivar->quotedName()) ?> <span class="muted nowrap"><?= $this->e($cultivar->code()) ?></span></h1>
        <?php if ($canEdit): ?>
            <a class="btn btn--outline" href="<?= $this->e($this->url($cultivar->path() . '/edit')) ?>">Edit</a>
        <?php endif; ?>
    </div>
    <p><?= $this->partial('cultivars/registration-labels', ['cultivar' => $cultivar, 'plant' => $plant]) ?></p>
    <dl class="facts">
        <dt>ICPS registration</dt>
        <dd>
            <?php if ($cultivar->icpsRegistered): ?>
                Registered with the ICPS as <strong><?= $this->e((string) $cultivar->icpsName) ?></strong>.
                <?php if ($cultivar->icpsNote !== null): ?>Published: <?= $this->e($cultivar->icpsNote) ?><?php endif; ?>
            <?php else: ?>
                Not recorded as registered with the ICPS.
            <?php endif; ?>
        </dd>
        <?php if ($cultivar->originator !== null): ?>
            <dt>Originator</dt>
            <dd><?= $this->e($cultivar->originator) ?></dd>
        <?php endif; ?>
        <?php if ($cultivar->publication() !== null): ?>
            <dt>Name published in</dt>
            <dd><?= $this->e($cultivar->publication()) ?></dd>
        <?php endif; ?>
        <?php if ($otherNames !== []): ?>
            <dt>Also known as</dt>
            <dd><?php foreach ($otherNames as $index => $name): ?><?= $index > 0 ? '; ' : '' ?><?= $this->e($name->name) ?> <span class="muted small">(<?= $this->e($name->about()) ?>)</span><?php endforeach; ?></dd>
        <?php endif; ?>
        <?php if ($cultivar->note !== null): ?>
            <dt>Note</dt>
            <dd class="preserve-lines"><?= $this->e($cultivar->note) ?></dd>
        <?php endif; ?>
    </dl>
</section>

<section class="card">
    <h2>The plant</h2>
    <?php if ($plant !== null): ?>
        <?= $this->partial('cultivars/plant-line', ['plant' => $plant, 'photo' => $thumbs[$plant->id] ?? null]) ?>
        <p class="muted">
            A cultivar here is one clone, so it has one plant record. Everyone who grows that clone holds it as a
            collection record of this plant.
        </p>
    <?php else: ?>
        <p>No plant is confirmed as this cultivar on this site yet.</p>
    <?php endif; ?>
    <?php if ($earlier !== []): ?>
        <p>
            Was its plant before:
            <?php foreach ($earlier as $index => $one): ?><?= $index > 0 ? ', ' : '' ?><a href="<?= $this->e($this->url($one->path())) ?>"><?= $this->e($one->code()) ?></a>
                <span class="muted">(<?= $one->isRemoved() ? 'its record was removed' : 'now: ' . $this->e($one->stage->label()) ?>)</span><?php endforeach; ?>
        </p>
    <?php endif; ?>

    <?php if ($canConfirm): ?>
        <h3>Confirm its plant</h3>
        <p class="muted">
            For a plant whose clone name is <?= $this->e($cultivar->name) ?> and that you are sure is this clone. It becomes a
            Registered Cultivar at once, because the cultivar is registered with the ICPS.
        </p>
        <?= $this->partial('partials/form-message', ['message' => $errors['form'] ?? null]) ?>
        <form method="post" action="<?= $this->e($this->url($cultivar->path() . '/confirm')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <?= $this->partial('partials/form-field', [
                'name' => 'plant_code', 'label' => 'ID of the plant (required)', 'value' => $old['plant_code'], 'required' => true, 'maxlength' => 20,
                'help' => 'For example SARR-000012 (SARR-12 also works).', 'error' => $errors['plant_code'] ?? null,
                'suggestions' => array_map(static fn (Plant $one): string => $one->code(), $labelled),
            ]) ?>
            <?= $this->partial('partials/form-field', [
                'name' => 'reason', 'label' => 'How you know it is this clone (required)', 'value' => $old['reason'], 'required' => true,
                'maxlength' => CultivarService::REASON_MAX, 'error' => $errors['reason'] ?? null,
                'help' => 'Kept in the plant\'s stage history, which everyone can read.',
            ]) ?>
            <button type="submit" class="btn">Confirm this plant</button>
        </form>
    <?php endif; ?>
</section>

<section class="card" id="<?= $this->e($moreLabelled->name) ?>">
    <h2>Labelled as this<?= $moreLabelled->total > 0 ? ' (' . $this->e(Text::number($moreLabelled->total)) . ')' : '' ?></h2>
    <p class="muted">
        Plants received under this name. The label says what the plant was called, not that it is this clone.
        A seedling of a cultivar does not take its name.
    </p>
    <?php if ($labelled === []): ?>
        <p>No plant is labelled as this cultivar.</p>
    <?php else: ?>
        <?php foreach ($labelled as $one): ?>
            <?= $this->partial('cultivars/plant-line', ['plant' => $one, 'photo' => $thumbs[$one->id] ?? null]) ?>
        <?php endforeach; ?>
        <?= $this->partial('partials/show-more', ['more' => $moreLabelled, 'moreLink' => $moreLink, 'what' => 'labelled plants']) ?>
    <?php endif; ?>
</section>

<div class="record-foot">
    <p class="muted small">
        Added by <?= $this->partial('partials/grower-name', ['id' => $cultivar->createdBy, 'name' => $cultivar->createdByName]) ?>, <?= $this->e($this->localDate($cultivar->createdAt)) ?><?php if ($cultivar->updatedAt !== null): ?>
            · last changed by <?= $this->e((string) $cultivar->updatedByName) ?>, <?= $this->e($this->localDate($cultivar->updatedAt)) ?>
        <?php endif; ?>
    </p>
    <?= $this->partial('partials/history-link', ['kind' => LoggedKind::Cultivar, 'id' => $cultivar->id]) ?>
</div>
