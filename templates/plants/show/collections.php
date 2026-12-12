<?php
/**
 * The Collections card of a plant's page: in how many collections it is held,
 * a table of the holders this viewer is told with how each received the
 * plant (D159), and the button to add it to one's own.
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
 * @var array{count: int, backups: int, named: list<\SarrSelectReg\Collections\GrowerCopy>, more: \SarrSelectReg\Core\ShowMore, sources: array<int, ?string>, receipts: array<int, list<array{receipt: \SarrSelectReg\Collections\LaterReceipt, source: ?string}>>} $holders growing copies, how many of them are not the adder's own (backups), the first of those whose holder this viewer is told, how many of those there are, and their later receipts
 * @var \SarrSelectReg\Collections\GrowerCopy|null $myCopy the viewer's own copy of this plant, growing or ended
 * @var bool                        $signedIn
 * @var \SarrSelectReg\Collections\ReceivedAs $receivedAs the words of each "Received as" choice
 * @var array{path: string, query: array<string, scalar>} $moreLink what the "Show more" link starts from (partials/show-more.php)
 */


$notRecorded = '<span class="muted">Not recorded</span>';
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
    <?php // Those not named are the holders who keep their name off the page, not the names still to be shown. ?>
    <?php $unnamed = $holders['count'] - $holders['more']->total; ?>
    <?php if ($holders['count'] === 0): ?>
        <p class="muted">Not recorded in any collection yet.</p>
    <?php else: ?>
        <?php
        // One sentence for the three numbers, so they are not read against each other (D149 choice 13):
        // "Held in 200 collections; 169 show their name (20 listed here)." The second and third
        // parts are said only while the list below is cut short; a Moderator or Admin is given
        // every name, so for them there is no "show their name" part.
        $named = $holders['more']->total;
        $listed = $holders['more']->hasMore()
            ? ($unnamed > 0 ? '; ' . $named . ($named === 1 ? ' shows' : ' show') . ' their name' : '')
                . ' (' . $holders['more']->shown() . ' listed here)'
            : '';
        ?>
        <p>Held in <?= $this->e((string) $holders['count']) ?> <?= $holders['count'] === 1 ? 'collection' : 'collections' ?><?= $this->e($listed) ?>.</p>
        <?php if ($holders['named'] !== []): ?>
            <?php // Scrolls sideways inside the card on a narrow screen, like the stage history table. ?>
            <div class="table-scroll">
                <table class="table">
                    <thead>
                        <tr><th scope="col">Grower</th><th scope="col">Received</th><th scope="col">Received as</th><th scope="col">Number</th><th scope="col">From</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($holders['named'] as $held): ?>
                        <?php $source = $holders['sources'][$held->id] ?? null; ?>
                        <tr>
                            <td>
                                <a href="<?= $this->e($this->url($held->path())) ?>"><?= $this->e($held->holderName) ?></a><?= $held->showHolder ? '' : ' <span class="muted">(name not shown to others)</span>' ?>
                            </td>
                            <td><?= $held->acquiredDate !== null ? $this->e($held->acquiredDate->formatMonthYear()) : $notRecorded ?></td>
                            <td><?= $held->receivedAs !== null ? $this->e($receivedAs->label($held->receivedAs)) : $notRecorded ?></td>
                            <td><?= $held->numberReceived !== null ? $this->e((string) $held->numberReceived) : $notRecorded ?></td>
                            <td><?= $source !== null ? $this->e($source) : $notRecorded ?></td>
                        </tr>
                        <?php foreach ($holders['receipts'][$held->id] ?? [] as ['receipt' => $receipt, 'source' => $receiptSource]): ?>
                            <tr class="table__subline">
                                <td><span class="muted">Later receipt</span><span class="visually-hidden">, <?= $this->e($held->holderName) ?></span></td>
                                <td><?= $receipt->receivedDate !== null ? $this->e($receipt->receivedDate->formatMonthYear()) : $notRecorded ?></td>
                                <td><?= $receipt->receivedAs !== null ? $this->e($receivedAs->label($receipt->receivedAs)) : $notRecorded ?></td>
                                <td><?= $receipt->numberReceived !== null ? $this->e((string) $receipt->numberReceived) : $notRecorded ?></td>
                                <td><?= $receiptSource !== null ? $this->e($receiptSource) : $notRecorded ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php if ($unnamed > 0): ?>
            <p class="muted"><?= $holders['named'] !== [] ? 'And ' : '' ?><?= $this->e((string) $unnamed) ?> <?= $unnamed === 1 ? 'member who does' : 'members who do' ?> not show their name.</p>
        <?php endif; ?>
        <?= $this->partial('partials/show-more', ['more' => $holders['more'], 'moreLink' => $moreLink]) ?>
    <?php endif; ?>
</section>
