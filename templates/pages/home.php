<?php
/**
 * Home page (DECISIONS D149): what the site is, a search box, the totals, a
 * featured plant and the newest records. A signed-in member also sees a
 * "Your registry" card with their own numbers.
 *
 * Everything below "Your registry" is the same for every visitor: only
 * photos that everyone may see are shown (Pages\HomeReader).
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string                   $siteName
 * @var \SarrSelectReg\Users\User|null $currentUser the signed-in member, or null
 * @var array{plants: int, crosses: int, growouts: int, growers: int, stages: list<array{stage: \SarrSelectReg\Plants\Stage, plants: int}>} $totals
 * @var \SarrSelectReg\Plants\Plant|null          $featured       today's featured plant, or null when none qualifies
 * @var list<\SarrSelectReg\Plants\Plant>         $newestPlants   the newest plants with a public photo
 * @var list<\SarrSelectReg\Crosses\Growout>      $newestGrowouts the newest Growouts
 * @var array<int, \SarrSelectReg\Photos\Photo>   $thumbs         plant id => main photo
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
        <input type="search" name="q" id="home-search" placeholder="A plant's name or ID, e.g. SARR-000017">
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
    <h2>The registry so far</h2>
    <ul class="home-totals">
        <li><a href="<?= $this->e($this->url('/plants')) ?>"><strong><?= $this->e((string) $totals['plants']) ?></strong> <?= $totals['plants'] === 1 ? 'plant' : 'plants' ?></a></li>
        <li><a href="<?= $this->e($this->url('/crosses')) ?>"><strong><?= $this->e((string) $totals['crosses']) ?></strong> <?= $totals['crosses'] === 1 ? 'cross' : 'crosses' ?></a></li>
        <li><strong><?= $this->e((string) $totals['growouts']) ?></strong> <?= $totals['growouts'] === 1 ? 'growout' : 'growouts' ?></li>
        <li><strong><?= $this->e((string) $totals['growers']) ?></strong> <?= $totals['growers'] === 1 ? 'grower' : 'growers' ?></li>
    </ul>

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
</section>

<?php if ($featured !== null && isset($thumbs[$featured->id])): ?>
    <?php $photo = $thumbs[$featured->id]; ?>
    <section class="card home-featured">
        <a class="home-featured__photo" href="<?= $this->e($this->url($featured->path())) ?>">
            <img src="<?= $this->e($this->url($photo->thumbPath(), $photo->thumbQuery())) ?>"
                 alt="Photo of <?= $this->e($featured->name ?? $featured->code()) ?>" width="160" height="160">
        </a>
        <div>
            <h2>Featured plant</h2>
            <p>
                <a href="<?= $this->e($this->url($featured->path())) ?>"><?= $this->e($featured->name ?? $featured->code()) ?></a>
                <?php if ($featured->name !== null): ?>
                    <span class="muted"><?= $this->e($featured->code()) ?></span>
                <?php endif; ?>
            </p>
            <?php if ($featured->hasParents()): ?>
                <p><?= $this->e($featured->parentsTitle()) ?></p>
            <?php endif; ?>
            <p><?= $this->partial('partials/stage-pill', ['plant' => $featured]) ?></p>
            <p class="muted small">A different plant from the Select stage or above is shown here each day.</p>
        </div>
    </section>
<?php endif; ?>

<section class="card">
    <h2>Newest plants</h2>
    <?php if ($newestPlants === []): ?>
        <p class="muted">No plant with a public photo yet.</p>
    <?php else: ?>
        <ul class="home-plants">
            <?php foreach ($newestPlants as $plant): ?>
                <li>
                    <?= $this->partial('partials/list-thumb', ['photo' => $thumbs[$plant->id] ?? null]) ?>
                    <div>
                        <a href="<?= $this->e($this->url($plant->path())) ?>"><?= $this->e($plant->name ?? $plant->code()) ?></a>
                        <?php if ($plant->name !== null): ?>
                            <span class="muted small"><?= $this->e($plant->code()) ?></span>
                        <?php endif; ?>
                        <br><?= $this->partial('partials/stage-pill', ['plant' => $plant]) ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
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
                <tr><th>ID</th><th>Grower</th><th>Sown</th><th>Added</th></tr>
                </thead>
                <tbody>
                <?php foreach ($newestGrowouts as $growout): ?>
                    <tr>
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
