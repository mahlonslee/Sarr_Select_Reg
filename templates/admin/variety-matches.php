<?php
/**
 * Admin > Varieties from names (D195): the variety the site reads from each
 * plant's name for a species share recorded without one. The Admin sets or
 * strikes each proposal; nothing is set without a tick. Then the names the
 * site could not read for certain, and the struck proposals.
 *
 * @var \SarrSelectReg\Core\View                          $this
 * @var list<\SarrSelectReg\Plants\VarietyMatchRow>       $proposals strongest first, then by plant
 * @var list<\SarrSelectReg\Plants\VarietyMatchRow>       $unclear   by plant
 * @var list<array{key: string, plant_id: int, plant_code: string, plant_name: string, share: string, struck_by_name: string, struck_at: string}> $struck newest first
 */
use SarrSelectReg\Core\Text;
use SarrSelectReg\Plants\VarietyMatchRow;
use SarrSelectReg\Plants\VarietyMatchService;
use SarrSelectReg\Plants\VarietyMatchStrength;

/** @var array<int, list<VarietyMatchRow>> $byStrength strength value => its proposals */
$byStrength = [];
foreach ($proposals as $row) {
    $byStrength[$row->match()->strength->value][] = $row;
}
ksort($byStrength);
$plantLink = fn (string $path, string $code, string $name): string =>
    '<a href="' . $this->e($this->url($path)) . '">' . $this->e($code) . '</a>'
    . ($name === '' ? '' : '<br><span class="small">' . $this->e($name) . '</span>');
?>
<?= $this->partial('partials/admin-nav') ?>
<h1>Varieties from names</h1>

<section class="card">
    <p>
        For each species share recorded without a variety, the site reads the plant's name and
        proposes the variety it names, such as Flava var. Rubricorpora for "Flava Rubricorpora".
        Choose <strong>Set</strong> for the right ones and <strong>Strike</strong> for the wrong ones,
        then press "Save these choices". <strong>Nothing changes without a choice of Set</strong>;
        each variety set is in its plant's history.
    </p>
    <p class="muted small">
        A struck proposal is not made again; "Propose again" at the foot of the page brings it back.
        Rows left at "Leave for now" stay here. Only the species with varieties in the list are read
        (Admin &gt; Dropdown lists, "Sarracenia varieties").
    </p>
</section>

<section class="card">
    <h2>Proposals (<?= $this->e(Text::number(count($proposals))) ?>)</h2>
    <?php if ($proposals === []): ?>
        <p class="muted">No name names a variety that is not recorded yet.</p>
    <?php else: ?>
        <form method="post" action="<?= $this->e($this->url('/admin/variety-matches')) ?>" class="variety-matches">
            <?= $this->csrfField() ?>
            <?php foreach ($byStrength as $strengthValue => $group): ?>
                <h3><?= $this->e(VarietyMatchStrength::from($strengthValue)->label()) ?> (<?= $this->e(Text::number(count($group))) ?>)</h3>
                <div class="table-scroll">
                    <table class="table">
                        <thead>
                            <tr><th>Plant</th><th>Share now</th><th>Proposed</th><th>Read from</th><th>Your choice</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($group as $row): ?>
                            <?php $key = $row->key(); $match = $row->match(); ?>
                            <tr>
                                <td><?= $plantLink($row->plantPath(), $row->plantCode(), $row->plantName) ?></td>
                                <td><?= $this->e($row->share->label()) ?></td>
                                <td><strong><?= $this->e($match->proposedName()) ?></strong></td>
                                <td>"<?= $this->e($match->evidence) ?>"</td>
                                <td class="variety-matches__choice">
                                    <?php foreach ([VarietyMatchService::SET => 'Set', VarietyMatchService::STRIKE => 'Strike', '' => 'Leave for now'] as $value => $words): ?>
                                        <label>
                                            <input type="radio" name="choice[<?= $this->e($key) ?>]" value="<?= $this->e($value) ?>"
                                                <?= $value === '' ? 'checked' : '' ?>>
                                            <?= $this->e($words) ?><span class="visually-hidden"> <?= $this->e($match->proposedName() . ' for ' . $row->plantCode()) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endforeach; ?>
            <p><button type="submit" class="btn">Save these choices</button></p>
        </form>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Names to settle by hand (<?= $this->e(Text::number(count($unclear))) ?>)</h2>
    <?php if ($unclear === []): ?>
        <p class="muted">None.</p>
    <?php else: ?>
        <p class="muted small">
            These names say something about a variety, but not one variety the site can set. Set the
            variety on the plant's own form, under Makeup, if it is known.
        </p>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr><th>Plant</th><th>Share now</th><th>Why not proposed</th><th>Read from</th></tr>
                </thead>
                <tbody>
                <?php foreach ($unclear as $row): ?>
                    <tr>
                        <td><?= $plantLink($row->plantPath(), $row->plantCode(), $row->plantName) ?></td>
                        <td><?= $this->e($row->share->label()) ?></td>
                        <td><?= $this->e((string) $row->problem()) ?></td>
                        <td><?= $this->e(implode(', ', array_map(static fn ($match): string => '"' . $match->evidence . '"', $row->matches))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Struck (<?= $this->e(Text::number(count($struck))) ?>)</h2>
    <?php if ($struck === []): ?>
        <p class="muted">No proposal has been struck.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr><th>Plant</th><th>Proposal struck</th><th>Struck by</th><th><span class="visually-hidden">Propose again</span></th></tr>
                </thead>
                <tbody>
                <?php foreach ($struck as $one): ?>
                    <tr>
                        <td><?= $plantLink('/plants/' . $one['plant_code'], $one['plant_code'], $one['plant_name']) ?></td>
                        <td><?= $this->e($one['share']) ?></td>
                        <td><?= $this->e($one['struck_by_name']) ?>, <?= $this->e($this->localDate($one['struck_at'])) ?></td>
                        <td>
                            <form method="post" action="<?= $this->e($this->url('/admin/variety-matches/unstrike')) ?>" class="inline-form">
                                <?= $this->csrfField() ?>
                                <input type="hidden" name="key" value="<?= $this->e($one['key']) ?>">
                                <button type="submit" class="btn btn--small btn--outline">Propose again<span class="visually-hidden"> <?= $this->e($one['share'] . ' for ' . $one['plant_code']) ?></span></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
