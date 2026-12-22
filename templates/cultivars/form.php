<?php
/**
 * Add or edit a cultivar's record (D249).
 *
 * The name and the ICPS registration are asked for while no plant here is the
 * cultivar, and only of an Admin. After that they are changed on the plant's
 * own pages, so this form links there.
 *
 * @var \SarrSelectReg\Core\View               $this
 * @var \SarrSelectReg\Cultivars\Cultivar|null $cultivar      null when adding
 * @var \SarrSelectReg\Plants\Plant|null       $plant         its confirmed plant
 * @var bool                                   $canChangeName true when the name and the ICPS registration are on this form
 * @var bool                                   $canSetIcps    true for an Admin
 * @var array<string, mixed>                   $old           CultivarService::toFormInput(), or what was submitted
 * @var array<string, string>                  $errors
 * @var string                                 $heading
 */

use SarrSelectReg\Crosses\ParentName;
use SarrSelectReg\Cultivars\CultivarService;
use SarrSelectReg\Plants\IcpsService;
use SarrSelectReg\Plants\PlantName;

$back = $cultivar?->path() ?? '/cultivars';
$crumbs = [['label' => 'Cultivars', 'path' => '/cultivars']];
if ($cultivar !== null) {
    $crumbs[] = ['label' => $cultivar->code(), 'path' => $cultivar->path()];
}
?>
<?= $this->partial('partials/breadcrumb', ['crumbs' => $crumbs]) ?>
<h1><?= $this->e($heading) ?></h1>
<?php if ($cultivar === null): ?>
    <p class="muted">
        For a cultivar that no plant on this site is yet, such as one registered with the ICPS. A plant that reaches
        Cultivar gets its record by itself.
    </p>
<?php endif; ?>

<section class="card">
    <?= $this->partial('partials/form-message', [
        'message' => $errors === [] ? null : ($errors['form'] ?? 'Please fix the problems marked below.'),
    ]) ?>
    <form method="post" action="<?= $this->e($this->url($cultivar === null ? '/cultivars/new' : $cultivar->path() . '/edit')) ?>" class="form-stack">
        <?= $this->csrfField() ?>
        <?php if ($canChangeName): ?>
            <?= $this->partial('partials/form-field', [
                'name' => 'name', 'label' => 'Name (required)', 'value' => (string) $old['name'], 'required' => true,
                'maxlength' => PlantName::PART_MAX, 'error' => $errors['name'] ?? null,
                'help' => 'The cultivar name alone, such as Adrian Slack, without quotation marks.',
            ]) ?>
            <fieldset class="form-field form-field__group">
                <legend>ICPS registration</legend>
                <label class="form-field__check">
                    <input type="checkbox" name="icps_registered" value="1" <?= !empty($old['icps_registered']) ? 'checked' : '' ?>>
                    Registered with the International Carnivorous Plant Society
                </label>
                <?= $this->partial('partials/form-field', [
                    'name' => 'icps_name', 'label' => 'Registered name', 'value' => (string) $old['icps_name'],
                    'maxlength' => ParentName::MAX_LENGTH, 'error' => $errors['icps_name'] ?? null,
                    'help' => 'As the ICPS registered it. Needed when the box is ticked; it may be the same as the name above.',
                ]) ?>
                <?= $this->partial('partials/form-field', [
                    'name' => 'icps_note', 'label' => 'Where the registration is published', 'value' => (string) $old['icps_note'],
                    'maxlength' => IcpsService::NOTE_MAX, 'error' => $errors['icps_note'] ?? null,
                ]) ?>
            </fieldset>
        <?php elseif ($cultivar !== null): ?>
            <p>
                Name: <strong><?= $this->e($cultivar->quotedName()) ?></strong>.
                <?php if ($plant !== null): ?>
                    It is the clone name of <a href="<?= $this->e($this->url($plant->path() . '/edit')) ?>"><?= $this->e($plant->code()) ?></a>;
                    change it there and it changes here too.
                    <?php if ($canSetIcps): ?>
                        The registration is on the plant's <a href="<?= $this->e($this->url($plant->path() . '/icps')) ?>">ICPS page</a>.
                    <?php endif; ?>
                <?php else: ?>
                    Only an Admin changes the name and the ICPS registration.
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'originator', 'label' => 'Originator (optional)', 'value' => (string) $old['originator'],
            'maxlength' => CultivarService::DETAILS['originator'], 'error' => $errors['originator'] ?? null,
            'help' => 'Who raised, selected or named it.',
        ]) ?>
        <?= $this->partial('partials/form-field', [
            'name' => 'published_in', 'label' => 'Name published in (optional)', 'value' => (string) $old['published_in'],
            'maxlength' => CultivarService::DETAILS['published_in'], 'error' => $errors['published_in'] ?? null,
            'help' => 'Where the name was first published, for example Carnivorous Plant Newsletter 29(4).',
        ]) ?>
        <fieldset class="form-field form-field__group<?= isset($errors['published_date']) ? ' has-error' : '' ?>">
            <legend>Date it was published (optional)</legend>
            <?= $this->partial('partials/partial-date-input', [
                'name' => 'published_date', 'id' => 'field-published_date', 'value' => (array) $old['published_date'],
                'error' => $errors['published_date'] ?? null, 'canBeApproximate' => false,
            ]) ?>
        </fieldset>
        <div class="form-field<?= isset($errors['note']) ? ' has-error' : '' ?>">
            <label for="field-note">Note (optional)</label>
            <textarea id="field-note" name="note" rows="4" <?= $this->fieldState('field-note', $errors['note'] ?? null) ?>
                      maxlength="<?= CultivarService::DETAILS['note'] ?>"><?= $this->e((string) $old['note']) ?></textarea>
            <?= $this->partial('partials/field-error', ['id' => 'field-note', 'error' => $errors['note'] ?? null]) ?>
        </div>
        <div class="button-row">
            <button type="submit" class="btn"><?= $cultivar === null ? 'Add cultivar' : 'Save' ?></button>
            <a class="btn btn--outline" href="<?= $this->e($this->url($back)) ?>">Cancel</a>
        </div>
    </form>
</section>
