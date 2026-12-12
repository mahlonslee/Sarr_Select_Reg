<?php
/**
 * The main photos of a plant's relatives, each linked to that plant's page
 * (D47). Draws nothing when no relative has a photo everyone may see.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var list<array{plant: \SarrSelectReg\Plants\Plant, photo: \SarrSelectReg\Photos\Photo, relation: string}> $family
 *      the first of them (Plants\PlantFamily::strip())
 * @var \SarrSelectReg\Core\ShowMore $more how many relatives are shown, and how many there are
 * @var array{path: string, query: array<string, scalar>} $moreLink what the "Show more" link starts from (partials/show-more.php)
 */
?>
<?php if ($family !== []): ?>
    <section class="card" id="<?= $this->e($more->name) ?>">
        <h2>Family</h2>
        <p class="muted">The main photos of this plant’s recorded relatives.</p>
        <ul class="photo-strip">
            <?php foreach ($family as ['plant' => $relative, 'photo' => $photo, 'relation' => $relation]): ?>
                <li class="photo-strip__item">
                    <figure>
                        <a href="<?= $this->e($this->url($relative->path())) ?>">
                            <img src="<?= $this->e($this->url($photo->thumbPath(), $photo->thumbQuery())) ?>" alt="<?= $this->e($photo->altText()) ?>"
                                 width="<?= $photo->thumbSide() ?>" height="<?= $photo->thumbSide() ?>" loading="lazy">
                        </a>
                        <figcaption class="small">
                            <a href="<?= $this->e($this->url($relative->path())) ?>"><?= $this->e($relative->code()) ?></a>
                            <?= $relative->name !== null ? $this->e($relative->name) : '' ?>
                            <span class="muted">· <?= $this->e($relation) ?></span>
                        </figcaption>
                    </figure>
                </li>
            <?php endforeach; ?>
        </ul>
        <?= $this->partial('partials/show-more', ['more' => $more, 'moreLink' => $moreLink, 'what' => 'relatives']) ?>
    </section>
<?php endif; ?>
