<?php
/**
 * The evidence summary of a plant (D85) and the guidelines beside it, for a
 * Cultivar (D84) or for a Registered Cultivar (D184), whichever the summary
 * names: on the plant's page, on the page that asks for a stage, and on a
 * request, where it may be the summary kept from the day it was asked (D107).
 * A summary kept before D184 names none; its guidelines were the Cultivar ones.
 *
 * A kept summary is read as it was written that day. When a number is added
 * to EvidenceService::summary() later, older requests do not have it: every
 * number is therefore read through $number() below, which shows "not
 * recorded" for one that is missing instead of failing the whole page.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var array<string, mixed>     $evidence EvidenceService::summary(), now or as kept with a request
 * @var bool                     $kept     optional: true when the numbers are those kept with a request, not today's
 */
use SarrSelectReg\Core\Text;
use SarrSelectReg\Plants\Stage;

$kept ??= false;

/** One number of the summary, or null when this summary was kept before the number existed. */
$number = static fn (string $key): ?int => isset($evidence[$key]) && is_numeric($evidence[$key]) ? (int) $evidence[$key] : null;
/** The same, as text for the page, with a thousands separator ("2,608"). */
$shown = static fn (?int $value): string => $value === null ? 'not recorded' : Text::number($value);
/** A guideline's number as kept with the summary: separated when it is a number, else as it was. */
$guidelineNumber = static fn (mixed $value): string => is_int($value) || (is_string($value) && ctype_digit($value))
    ? Text::number((int) $value) : (string) ($value ?? '?');

$zones = $number('zones') ?? 0;
$growReports = $number('growReports');
$reportGrowers = $number('reportGrowers');
$firstYear = isset($evidence['firstYear']) ? (string) $evidence['firstYear'] : 'not recorded';
$guidelines = is_array($evidence['guidelines'] ?? null) ? $evidence['guidelines'] : [];
$guidelinesFor = Stage::tryFrom((string) ($evidence['guidelinesFor'] ?? '')) ?? Stage::Cultivar;
?>
<dl class="facts">
    <dt>Collections</dt>
    <dd>
        <?= $this->e($shown($number('collections'))) ?> growing it <?= $kept ? 'then' : 'now' ?><?php if ($zones > 0): ?>,
        in <?= $this->e(Text::number($zones)) ?> growing <?= $zones === 1 ? 'zone' : 'zones' ?><?php endif; ?>
    </dd>
    <dt>Grow reports</dt>
    <dd>
        <?= $this->e($shown($growReports)) ?><?php if ($growReports > 0 && $reportGrowers !== null): ?>,
        from <?= $this->e(Text::number($reportGrowers)) ?> <?= $reportGrowers === 1 ? 'grower' : 'growers' ?><?php endif; ?>
    </dd>
    <dt>Photos</dt>
    <dd><?= $this->e($shown($number('photos'))) ?></dd>
    <dt>Votes of interest</dt>
    <dd><?= $this->e($shown($number('votes'))) ?></dd>
    <dt>First recorded</dt>
    <dd><?= $this->e($firstYear) ?></dd>
</dl>
<?php if ($guidelines !== []): ?>
    <h3>Guidelines for a <?= $this->e($guidelinesFor->label()) ?></h3>
    <p class="muted">Advice for whoever reviews a request, not a rule: the reviewer decides.</p>
    <ul>
        <?php foreach ($guidelines as $guideline): ?>
            <li>
                <?= $this->e((string) ($guideline['label'] ?? '')) ?>:
                <strong><?= ($guideline['met'] ?? false) ? 'met' : 'not yet' ?></strong>
                <span class="muted">(<?= $this->e($guidelineNumber($guideline['have'] ?? null)) ?>; needs <?= $this->e($guidelineNumber($guideline['needed'] ?? null)) ?>)</span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
