<?php
/**
 * On a request and the form that makes one: what is on record about the
 * cultivar this plant would become (D247). Another plant may have been that
 * cultivar before, and the reviewer decides whether this is the same clone.
 * Draws nothing when there is nothing to say.
 *
 * @var \SarrSelectReg\Core\View    $this
 * @var \SarrSelectReg\Plants\Plant $plant
 * @var array{cultivar: ?\SarrSelectReg\Cultivars\Cultivar, plants: list<\SarrSelectReg\Plants\Plant>, label: ?\SarrSelectReg\Cultivars\Cultivar}|null $note CultivarReader::aboutProposal()
 */

use SarrSelectReg\Plants\Stage;

if ($note === null) {
    return;
}
['cultivar' => $cultivar, 'plants' => $plants, 'label' => $label] = $note;
$link = fn (\SarrSelectReg\Cultivars\Cultivar $one): string => '<a href="' . $this->e($this->url($one->path())) . '">' . $this->e($one->quotedName()) . '</a>';
?>
<section class="card">
    <h2>The cultivar's record</h2>
    <?php if ($cultivar !== null): ?>
        <p>
            There is a cultivar <?= $link($cultivar) ?> on record already (<?= $this->e($cultivar->code()) ?>).
            As a Cultivar, <?= $this->e($plant->code()) ?> would be its plant, so the two must be the same clone.
        </p>
        <?php foreach ($plants as $other): ?>
            <p>
                <a href="<?= $this->e($this->url($other->path())) ?>"><?= $this->e($other->code()) ?></a>
                <?php if ($other->isConfirmed() && !$other->isRemoved()): ?>
                    is its plant now.
                <?php else: ?>
                    was its plant before (<?= $other->isRemoved() ? 'its record was removed' : 'now: ' . $this->e($other->stage->label()) ?>).
                <?php endif; ?>
            </p>
        <?php endforeach; ?>
        <?php if ($cultivar->icpsRegistered): ?>
            <p>
                It is registered with the ICPS as <strong><?= $this->e((string) $cultivar->icpsName) ?></strong>, so its plant is a
                <?= $this->e(Stage::RegisteredCultivar->label()) ?> here at once.
            </p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($label !== null): ?>
        <p>
            <?= $this->e($plant->code()) ?> is labelled as another cultivar, <?= $link($label) ?> (<?= $this->e($label->code()) ?>).
            As the plant of its own cultivar it loses that label.
        </p>
    <?php endif; ?>
</section>
