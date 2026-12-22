<?php
/**
 * Home page (DECISIONS D149, D172), from top to bottom: what the site is and a
 * search box; "Your registry" for a signed-in member; "Newest and featured"
 * plants; the newest Growouts; and the registry card (plants at each stage,
 * then the totals).
 *
 * Everything but "Your registry" is the same for every visitor: only photos
 * that everyone may see are shown (Pages\HomeReader).
 *
 * Every count is written with a thousands separator (Core\Text::number()), and
 * each total in the registry card is a link to its list (D180). On a phone,
 * "Newest and featured" shows its first rows and a "Show more" link; a wider
 * screen shows them all (D180, see $newestMore). "Newest growouts" is a table on
 * a wider screen and one block per Growout on a phone, as the lists are
 * (.list-blocks, D181, D187).
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string                   $siteName
 * @var \SarrSelectReg\Users\User|null $currentUser the signed-in member, or null
 * @var array{plants: int, crosses: int, growouts: int, growers: int, stages: list<array{stage: \SarrSelectReg\Plants\Stage, plants: int}>} $totals
 * @var list<array{plant: \SarrSelectReg\Plants\Plant, featured: bool}> $plants the newest plants, then the featured ones (HomeReader::newestAndFeatured())
 * @var \SarrSelectReg\Core\ShowMore $newestMore how many of $plants a phone shows; the rest are drawn but hidden there
 * @var list<\SarrSelectReg\Crosses\Growout>      $newestGrowouts the newest Growouts
 * @var array<int, \SarrSelectReg\Photos\Photo>   $thumbs         plant id => main photo
 * @var array<int, \SarrSelectReg\Photos\Photo>   $growoutThumbs  Growout id => its top photo (PhotoReader::topOfGrowouts())
 * @var array{growing: int, openRequests: int}|null $member       the member's own numbers, or null for a visitor
 * @var int|null                 $reviewsWaiting stage requests and suggested corrections waiting for a decision (Moderators and Admins), or null
 */
use SarrSelectReg\Core\Text;

?>
<section class="card card--hero">
    <h1><?= $this->e($siteName) ?></h1>
    <p>
        A shared record of individual <em>Sarracenia</em> plants: the crosses they came from,
        the growers who keep them, and how each plant progresses from a single seedling to a
        Registered Cultivar through community review.
        <a href="<?= $this->e($this->url('/about')) ?>">How the registry works</a>
    </p>

    <form method="get" action="<?= $this->e($this->url('/plants')) ?>" class="inline-form home-search" role="search">
        <label class="visually-hidden" for="home-search">Search plants by name or ID</label>
        <?php // A short example that fits a phone's box; the full hint is the line under the box (D180). ?>
        <input type="search" name="q" id="home-search" placeholder="Name or ID" aria-describedby="home-search-hint"
               data-suggest="records" autocomplete="off">
        <button type="submit" class="btn">Search</button>
    </form>
    <p class="muted small home-search__hint" id="home-search-hint">A plant's name or ID, for example SARR-000017.</p>

    <?php if ($member === null): ?>
        <p class="home-join">
            <a class="btn" href="<?= $this->e($this->url('/register')) ?>">Register</a>
            <a class="btn btn--outline" href="<?= $this->e($this->url('/sign-in')) ?>">Sign in</a>
        </p>
    <?php endif; ?>
</section>

<?php if ($member !== null): ?>
    <section class="card">
        <h2>Your registry</h2>
        <ul class="home-totals">
            <li>
                <a href="<?= $this->e($this->url('/my/collection')) ?>">
                    <strong><?= $this->e(Text::number($member['growing'])) ?></strong>
                    <?= $member['growing'] === 1 ? 'plant' : 'plants' ?> in your collection
                </a>
            </li>
            <li>
                <a href="<?= $this->e($this->url('/my/requests')) ?>">
                    <strong><?= $this->e(Text::number($member['openRequests'])) ?></strong>
                    open <?= $member['openRequests'] === 1 ? 'request' : 'requests' ?> of yours
                </a>
            </li>
            <?php if ($reviewsWaiting !== null): ?>
                <li>
                    <a href="<?= $this->e($this->url('/reviews')) ?>">
                        <strong><?= $this->e(Text::number($reviewsWaiting)) ?></strong>
                        <?= $reviewsWaiting === 1 ? 'request' : 'requests' ?> waiting for review
                    </a>
                </li>
            <?php endif; ?>
        </ul>
    </section>
<?php endif; ?>

<?php // The id is where the "Show more" link brings the reader back to (partials/show-more.php). ?>
<section class="card" id="<?= $this->e($newestMore->name) ?>">
    <h2>Newest and featured</h2>
    <?php if ($plants === []): ?>
        <p class="muted">No photos to feature right now.</p>
    <?php else: ?>
        <ul class="home-plants">
            <?php foreach ($plants as $index => $entry): ?>
                <?php
                $plant = $entry['plant'];
                // Past the rows a phone shows: hidden there until "Show more" is followed (site.css, phone block).
                $pastPhone = $index >= $newestMore->shown();
                ?>
                <li<?= $pastPhone ? ' class="home-plants__more"' : '' ?>>
                    <?= $this->partial('partials/list-thumb', ['photo' => $thumbs[$plant->id] ?? null]) ?>
                    <div>
                        <a href="<?= $this->e($this->url($plant->path())) ?>"><?= $this->e($plant->name ?? $plant->code()) ?></a>
                        <?php if ($plant->name !== null): ?>
                            <span class="muted small"><?= $this->e($plant->code()) ?></span>
                        <?php endif; ?>
                        <br><?= $this->partial('partials/stage-pill', ['plant' => $plant]) ?>
                        <span class="home-mark<?= $entry['featured'] ? ' home-mark--featured' : '' ?>"><?= $entry['featured'] ? 'Featured' : 'New' ?></span>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php // Shown on a phone only: a wider screen already shows every row. ?>
        <div class="home-plants__show-more">
            <?= $this->partial('partials/show-more', [
                'more' => $newestMore, 'moreLink' => ['path' => '/', 'query' => []], 'what' => 'newest and featured plants',
            ]) ?>
        </div>
        <p class="muted small">
            New: the latest plants added with a photo everyone may see.
            Featured: plants whose photos have the most votes or that are grown in the most collections.
        </p>
    <?php endif; ?>
    <p><a href="<?= $this->e($this->url('/plants')) ?>">All plants</a></p>
</section>

<section class="card">
    <h2>Newest growouts</h2>
    <?php if ($newestGrowouts === []): ?>
        <p class="muted">No growout yet.</p>
    <?php else: ?>
        <div class="table-scroll">
            <?php // On a phone each cell names its column (data-label), since the headings are hidden there. ?>
            <table class="table list-blocks list-blocks--thumb home-growouts">
                <thead>
                <tr><th scope="col" class="table__thumb"><span class="visually-hidden">Photo</span></th><th scope="col">ID</th><th scope="col">Grower</th><th scope="col">Sown</th><th scope="col">Added</th></tr>
                </thead>
                <tbody>
                <?php foreach ($newestGrowouts as $growout): ?>
                    <tr>
                        <td class="table__thumb"><?= $this->partial('partials/list-thumb', ['photo' => $growoutThumbs[$growout->id] ?? null]) ?></td>
                        <td class="nowrap list-blocks__title"><a href="<?= $this->e($this->url($growout->path())) ?>"><?= $this->e($growout->code()) ?></a></td>
                        <td data-label="Grower"><?= $this->partial('partials/grower-name', ['id' => $growout->growerUserId, 'name' => $growout->grower()]) ?></td>
                        <td class="nowrap" data-label="Sown"><?= $this->e($growout->sownDate->format()) ?></td>
                        <td class="nowrap" data-label="Added"><?= $this->e($this->localDate($growout->createdAt)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <p><a href="<?= $this->e($this->url('/crosses')) ?>">All crosses</a></p>
</section>

<section class="card">
    <h2>The registry so far</h2>
    <h3>Plants at each stage</h3>
    <ul class="home-stages">
        <?php foreach ($totals['stages'] as $row): ?>
            <li>
                <a class="stage-pill stage-pill--<?= $row['stage']->rank() ?>"
                   href="<?= $this->e($this->url('/plants', ['stage' => $row['stage']->value])) ?>"><?= $this->e($row['stage']->label()) ?>:
                    <?= $this->e(Text::number($row['plants'])) ?></a>
            </li>
        <?php endforeach; ?>
    </ul>

    <h3>Records</h3>
    <?php
    // Each total links to the list it counts. Growouts have no list of their own: they are
    // found under their crosses, so they link to the Crosses list (D180).
    $records = [
        ['count' => $totals['plants'], 'one' => 'plant', 'many' => 'plants', 'path' => '/plants'],
        ['count' => $totals['crosses'], 'one' => 'cross', 'many' => 'crosses', 'path' => '/crosses'],
        ['count' => $totals['growouts'], 'one' => 'growout', 'many' => 'growouts', 'path' => '/crosses'],
        ['count' => $totals['growers'], 'one' => 'grower', 'many' => 'growers', 'path' => '/growers'],
    ];
    ?>
    <ul class="home-totals">
        <?php foreach ($records as $record): ?>
            <li>
                <a href="<?= $this->e($this->url($record['path'])) ?>"><strong><?= $this->e(Text::number($record['count'])) ?></strong>
                    <?= $record['count'] === 1 ? $record['one'] : $record['many'] ?></a>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
