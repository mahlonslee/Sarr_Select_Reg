<?php
/**
 * Admin > Varieties from names (D195): the variety the site reads from each
 * plant's name for a species share recorded without one. The Admin sets or
 * strikes each proposal; nothing is set without a tick. Then the names the
 * site could not read for certain, and the struck proposals.
 *
 * The proposals are one form, in a group per strength. Each group shows its
 * first rows, then "Show more" (R3-8), and ends with its own "Save these
 * choices" button, so an Admin never scrolls the whole list to save. The
 * button "Choose Set for every row shown" (js/choose-all.js) ticks Set on the
 * group's rows; each row can still be changed before saving. On a phone each
 * row is a block (.list-blocks, R3-10).
 *
 * @var \SarrSelectReg\Core\View $this
 * @var int $proposalCount every proposal, in all groups
 * @var list<array{strength: \SarrSelectReg\Plants\VarietyMatchStrength, rows: list<\SarrSelectReg\Plants\VarietyMatchRow>, more: \SarrSelectReg\Core\ShowMore}> $groups strongest first, each group's rows by plant
 * @var array{path: string, query: array<string, scalar>} $moreLink what the "Show more" links start from (partials/show-more.php)
 * @var list<\SarrSelectReg\Plants\VarietyMatchRow> $unclear by plant
 * @var list<array{key: string, plant_id: int, plant_code: string, plant_name: string, share: string, struck_by_name: string, struck_at: string}> $struck newest first
 */
use SarrSelectReg\Core\Text;
use SarrSelectReg\Plants\VarietyMatchService;

$plantLink = fn (string $path, string $code, string $name): string =>
    '<a href="' . $this->e($this->url($path)) . '">' . $this->e($code) . '</a>'
    . ($name === '' ? '' : '<br><span class="small">' . $this->e($name) . '</span>');
$choices = [VarietyMatchService::SET => 'Set', VarietyMatchService::STRIKE => 'Strike', '' => 'Leave for now'];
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
    <h2>Proposals (<?= $this->e(Text::number($proposalCount)) ?>)</h2>
    <?php if ($groups === []): ?>
        <p class="muted">No name names a variety that is not recorded yet.</p>
    <?php else: ?>
        <form method="post" action="<?= $this->e($this->url('/admin/variety-matches')) ?>" class="variety-matches">
            <?= $this->csrfField() ?>
            <?php foreach ($groups as ['strength' => $strength, 'rows' => $rows, 'more' => $more]): ?>
                <?php $section = $strength->sectionName(); ?>
                <div class="variety-matches__group" data-choose-all-group>
                    <h3 id="<?= $this->e($section) ?>"><?= $this->e($strength->label()) ?> (<?= $this->e(Text::number($more->total)) ?>)</h3>
                    <?php // Shown by js/choose-all.js; without the script each row is ticked by hand. ?>
                    <p hidden data-choose-all-show>
                        <button type="button" class="btn btn--small btn--outline" data-choose-all="<?= $this->e(VarietyMatchService::SET) ?>">
                            Choose Set for every row shown<span class="visually-hidden"> under "<?= $this->e($strength->label()) ?>"</span>
                        </button>
                    </p>
                    <div class="table-scroll">
                        <table class="table list-blocks">
                            <thead>
                                <tr><th scope="col">Plant</th><th scope="col">Share now</th><th scope="col">Proposed</th><th scope="col">Read from</th><th scope="col">Your choice</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($rows as $row): ?>
                                <?php $key = $row->key(); $match = $row->match(); ?>
                                <tr>
                                    <td class="list-blocks__title"><?= $plantLink($row->plantPath(), $row->plantCode(), $row->plantName) ?></td>
                                    <td data-label="Share now"><?= $this->e($row->share->label()) ?></td>
                                    <td data-label="Proposed"><strong><?= $this->e($match->proposedName()) ?></strong></td>
                                    <td data-label="Read from">"<?= $this->e($match->evidence) ?>"</td>
                                    <td class="variety-matches__choice">
                                        <?php foreach ($choices as $value => $words): ?>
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
                    <p class="variety-matches__save">
                        <button type="submit" class="btn">Save these choices</button>
                        <?php if ($more->hasMore()): ?>
                            <span class="muted small">Save before "Show more": it opens the page again without the choices.</span>
                        <?php endif; ?>
                    </p>
                    <?= $this->partial('partials/show-more', ['more' => $more, 'moreLink' => $moreLink, 'what' => 'proposals, ' . lcfirst($strength->label())]) ?>
                </div>
            <?php endforeach; ?>
        </form>
        <script src="<?= $this->e($this->asset('js/choose-all.js')) ?>" defer></script>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Names to settle by hand (<?= $this->e(Text::number(count($unclear))) ?>)</h2>
    <?php if ($unclear === []): ?>
        <p class="muted">None.</p>
    <?php else: ?>
        <p class="muted small">
            These names say something about a variety, but not one variety for the whole share. Set the
            variety on the plant's own form, under Makeup, if it is known; a share can be split into
            one row for each variety, such as Flava 50% and Flava var. Ornata 50%.
        </p>
        <div class="table-scroll">
            <table class="table list-blocks">
                <thead>
                    <tr><th scope="col">Plant</th><th scope="col">Share now</th><th scope="col">Why not proposed</th><th scope="col">Read from</th></tr>
                </thead>
                <tbody>
                <?php foreach ($unclear as $row): ?>
                    <tr>
                        <td class="list-blocks__title"><?= $plantLink($row->plantPath(), $row->plantCode(), $row->plantName) ?></td>
                        <td data-label="Share now"><?= $this->e($row->share->label()) ?></td>
                        <td data-label="Why not proposed"><?= $this->e((string) $row->problem()) ?></td>
                        <td data-label="Read from"><?= $this->e(implode(', ', array_map(static fn ($match): string => '"' . $match->evidence . '"', $row->matches))) ?></td>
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
            <table class="table list-blocks">
                <thead>
                    <tr><th scope="col">Plant</th><th scope="col">Proposal struck</th><th scope="col">Struck by</th><th scope="col"><span class="visually-hidden">Propose again</span></th></tr>
                </thead>
                <tbody>
                <?php foreach ($struck as $one): ?>
                    <tr>
                        <td class="list-blocks__title"><?= $plantLink('/plants/' . $one['plant_code'], $one['plant_code'], $one['plant_name']) ?></td>
                        <td data-label="Proposal struck"><?= $this->e($one['share']) ?></td>
                        <td data-label="Struck by"><?= $this->e($one['struck_by_name']) ?>, <?= $this->e($this->localDate($one['struck_at'])) ?></td>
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
