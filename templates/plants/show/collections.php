<?php
/**
 * The Collections card of a plant's page: in how many collections it is held,
 * a table of the holders this viewer is told with how each received the
 * plant (D159), and the button to add it to one's own.
 *
 * One sentence gives the counts: in how many collections, how many of their
 * growers show their name and how many do not (D189). The table lists five
 * holders, and five more with each "Show more"
 * (GrowerCopyReader::HOLDERS_SHOWN). A column that is empty in every line
 * shown is left out ($holders['columns'], D183). On a phone each line is a
 * block, each value after its column's name (.holders-table in site.css).
 *
 * Who is named is decided by GrowerCopyReader::holdersOf(), not here: a
 * visitor is given only the holders who show their name (D40); Moderators and
 * Admins are given all, with the hidden ones marked (D62); a member is always
 * given their own line. Who reads a source is decided there too
 * (sourceShownTo()). The date is month and year, whatever was typed.
 *
 * @var \SarrSelectReg\Core\View    $this
 * @var \SarrSelectReg\Plants\Plant $plant
 * A holder's later receipts (D159, question f) are further lines under their
 * own, with the same source rule; a holder who is not named has no lines.
 *
 * @var array{count: int, backups: int, named: list<\SarrSelectReg\Collections\GrowerCopy>, more: \SarrSelectReg\Core\ShowMore, sources: array<int, ?string>, receipts: array<int, list<array{receipt: \SarrSelectReg\Collections\LaterReceipt, source: ?string}>>, columns: array<string, bool>} $holders growing copies, how many of them are not the adder's own (backups), the first of those whose holder this viewer is told, how many of those there are, their later receipts, and which columns have something in them (GrowerCopyReader::holdersOf())
 * @var \SarrSelectReg\Collections\GrowerCopy|null $myCopy the viewer's own copy of this plant, growing or ended
 * @var bool                        $signedIn
 * @var \SarrSelectReg\Collections\ReceivedAs $receivedAs the words of each "Received as" choice
 * @var array{path: string, query: array<string, scalar>} $moreLink what the "Show more" link starts from (partials/show-more.php)
 */

use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\Text;

// The columns after "Grower" that have something in them, with their headings (D183).
$columns = array_filter(
    ['received' => 'Received', 'received_as' => 'Received as', 'number' => 'Number', 'from' => 'From'],
    static fn (string $key): bool => $holders['columns'][$key],
    ARRAY_FILTER_USE_KEY
);

/**
 * The values of one line, a holder's own or a later receipt, by column, as
 * text; null where nothing is recorded.
 *
 * @return array<string, ?string>
 */
$valuesOf = static fn (?PartialDate $date, ?string $as, ?int $number, ?string $source): array => [
    'received'    => $date?->formatMonthYear(),
    'received_as' => $as !== null ? $receivedAs->label($as) : null,
    'number'      => $number !== null ? (string) $number : null,
    'from'        => $source,
];

/*
 * The counts in one sentence (D149 choice 13, D189): "Held in 201 collections:
 * 157 show their name, 44 do not." The holders who do not show their name are
 * those left out of the table for good, not the names still behind "Show
 * more", which says "Showing 5 of 157" itself. A Moderator or Admin is given
 * every name, so for them the sentence ends after the first count.
 */
$count = $holders['count'];
$named = $holders['more']->total;
$unnamed = $count - $named;
$heldIn = 'Held in ' . Text::number($count) . ($count === 1 ? ' collection' : ' collections');
$heldIn .= match (true) {
    $unnamed === 0 => '.',
    $named === 0   => $count === 1 ? ', by a member who does not show their name.' : ', by members who do not show their name.',
    default        => ': ' . Text::number($named) . ($named === 1 ? ' shows' : ' show') . ' their name, '
        . Text::number($unnamed) . ($unnamed === 1 ? ' does' : ' do') . ' not.',
};
?>
<section class="card" id="<?= $this->e($holders['more']->name) ?>">
    <div class="card__header">
        <h2>Collections</h2>
        <?php if ($myCopy !== null): ?>
            <a class="btn btn--outline" href="<?= $this->e($this->url($myCopy->path())) ?>">
                <?= $myCopy->isGrowing() ? 'In my collection' : 'My record (no longer held)' ?>
            </a>
        <?php elseif ($signedIn): ?>
            <form method="post" action="<?= $this->e($this->url($plant->path() . '/copies/new')) ?>" class="inline-form">
                <?= $this->csrfField() ?>
                <button type="submit" class="btn">I grow this plant</button>
            </form>
        <?php endif; ?>
    </div>
    <?php if ($holders['count'] === 0): ?>
        <p class="muted">Not recorded in any collection yet.</p>
    <?php else: ?>
        <p><?= $this->e($heldIn) ?></p>
        <?php if ($holders['named'] !== []): ?>
            <?php // Wide enough for every column on a computer; on a phone each line is a block (.holders-table). ?>
            <div class="table-scroll">
                <table class="table table--stack holders-table">
                    <thead>
                        <tr>
                            <th scope="col">Grower</th>
                            <?php foreach ($columns as $heading): ?><th scope="col"><?= $this->e($heading) ?></th><?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($holders['named'] as $held): ?>
                        <tr>
                            <td>
                                <a href="<?= $this->e($this->url($held->path())) ?>"><?= $this->e($held->holderName) ?></a><?= $held->showHolder ? '' : ' <span class="muted">(name not shown to others)</span>' ?>
                            </td>
                            <?= $this->partial('plants/show/collections-cells', [
                                'columns' => $columns,
                                'values'  => $valuesOf($held->acquiredDate, $held->receivedAs, $held->numberReceived, $holders['sources'][$held->id] ?? null),
                            ]) ?>
                        </tr>
                        <?php foreach ($holders['receipts'][$held->id] ?? [] as ['receipt' => $receipt, 'source' => $receiptSource]): ?>
                            <tr class="table__subline">
                                <td><span class="muted">Later receipt</span><span class="visually-hidden">, <?= $this->e($held->holderName) ?></span></td>
                                <?= $this->partial('plants/show/collections-cells', [
                                    'columns' => $columns,
                                    'values'  => $valuesOf($receipt->receivedDate, $receipt->receivedAs, $receipt->numberReceived, $receiptSource),
                                ]) ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?= $this->partial('partials/show-more', ['more' => $holders['more'], 'moreLink' => $moreLink, 'what' => 'growers']) ?>
    <?php endif; ?>
</section>
