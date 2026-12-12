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
 * @var \SarrSelectReg\Core\View $this
 * @var string                   $siteName
 * @var \SarrSelectReg\Users\User|null $currentUser the signed-in member, or null
 * @var array{plants: int, crosses: int, growouts: int, growers: int, stages: list<array{stage: \SarrSelectReg\Plants\Stage, plants: int}>} $totals
 * @var list<array{plant: \SarrSelectReg\Plants\Plant, featured: bool}> $plants the newest plants, then the featured ones (HomeReader::newestAndFeatured())
 * @var list<\SarrSelectReg\Crosses\Growout>      $newestGrowouts the newest Growouts
 * @var array<int, \SarrSelectReg\Photos\Photo>   $thumbs         plant id => main photo
 * @var array<int, \SarrSelectReg\Photos\Photo>   $growoutThumbs  Growout id => its top photo (PhotoReader::topOfGrowouts())
 * @var array{growing: int, openRequests: int}|null $member       the member's own numbers, or null for a visitor
 * @var int|null                 $reviewsWaiting stage requests and suggested corrections waiting for a decision (Moderators and Admins), or null
 */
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
        <input type="search" name="q" id="home-search" placeholder="A plant's name or ID, e.g. SARR-000017"
               data-suggest="records" autocomplete="off">
        <button type="submit" class="btn">Search</button>
    </form>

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
                    <strong><?= $this->e((string) $member['growing']) ?></strong>
                    <?= $member['growing'] === 1 ? 'plant' : 'plants' ?> in your collection
                </a>
            </li>
            <li>
                <a href="<?= $this->e($this->url('/my/requests')) ?>">
                    <strong><?= $this->e((string) $member['openRequests']) ?></strong>
                    open <?= $member['openRequests'] === 1 ? 'request' : 'requests' ?> of yours
                </a>
            </li>
            <?php if ($reviewsWaiting !== null): ?>
                <li>
                    <a href="<?= $this->e($this->url('/reviews')) ?>">
                        <strong><?= $this->e((string) $reviewsWaiting) ?></strong>
                        <?= $reviewsWaiting === 1 ? 'request' : 'requests' ?> waiting for review
                    </a>
                </li>
            <?php endif; ?>
        </ul>
    </section>
<?php endif; ?>

<section class="card">
    <h2>Newest and featured</h2>
    <?php if ($plants === []): ?>
        <p class="muted">No plant with a public photo yet.</p>
    <?php else: ?>
        <ul class="home-plants">
            <?php foreach ($plants as $entry): ?>
                <?php $plant = $entry['plant']; ?>
                <li>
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
            <table class="table">
                <thead>
                <tr><th class="table__thumb"><span class="visually-hidden">Photo</span></th><th>ID</th><th>Grower</th><th>Sown</th><th>Added</th></tr>
                </thead>
                <tbody>
                <?php foreach ($newestGrowouts as $growout): ?>
                    <tr>
                        <td class="table__thumb"><?= $this->partial('partials/list-thumb', ['photo' => $growoutThumbs[$growout->id] ?? null]) ?></td>
                        <td class="nowrap"><a href="<?= $this->e($this->url($growout->path())) ?>"><?= $this->e($growout->code()) ?></a></td>
                        <td><?= $this->partial('partials/grower-name', ['id' => $growout->growerUserId, 'name' => $growout->grower()]) ?></td>
                        <td class="nowrap"><?= $this->e($growout->sownDate->format()) ?></td>
                        <td class="nowrap"><?= $this->e($this->localDate($growout->createdAt)) ?></td>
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
                    <?= $this->e((string) $row['plants']) ?></a>
            </li>
        <?php endforeach; ?>
    </ul>

    <h3>Records</h3>
    <ul class="home-totals">
        <li><a href="<?= $this->e($this->url('/plants')) ?>"><strong><?= $this->e((string) $totals['plants']) ?></strong> <?= $totals['plants'] === 1 ? 'plant' : 'plants' ?></a></li>
        <li><a href="<?= $this->e($this->url('/crosses')) ?>"><strong><?= $this->e((string) $totals['crosses']) ?></strong> <?= $totals['crosses'] === 1 ? 'cross' : 'crosses' ?></a></li>
        <li><strong><?= $this->e((string) $totals['growouts']) ?></strong> <?= $totals['growouts'] === 1 ? 'growout' : 'growouts' ?></li>
        <li><strong><?= $this->e((string) $totals['growers']) ?></strong> <?= $totals['growers'] === 1 ? 'grower' : 'growers' ?></li>
    </ul>
</section>
