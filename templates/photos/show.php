<?php
/**
 * One photo, large, with its details, its votes and the vote button. Opening
 * this page counts as a view of the photo (D73).
 *
 * @var \SarrSelectReg\Core\View      $this
 * @var array{photo: \SarrSelectReg\Photos\Photo, uploader: ?string, canChange: bool, canVote: bool, voted: bool, isNew: bool} $item from PhotoReader::visibleTo()
 * @var \SarrSelectReg\Plants\Plant|null $plant   the plant it shows, or null for a Growout's photo
 * @var bool                          $signedIn
 * @var bool                          $canPin       may make this photo the plant's main photo (D48)
 * @var bool                          $isPinned     it is the plant's pinned main photo now
 * @var bool                          $needsReason  true for a Moderator or Admin on someone else's plant (D61)
 * @var array<string, string>         $errors
 */
$photo = $item['photo'];
?>
<p class="breadcrumb">
    <?php if ($plant !== null): ?>
        <a href="<?= $this->e($this->url($plant->path())) ?>"><?= $this->e($plant->code()) ?><?= $plant->name !== null ? ' ' . $this->e($plant->name) : '' ?></a> ›
    <?php endif; ?>
    <a href="<?= $this->e($this->url($photo->parentPath())) ?>"><?= $plant !== null ? 'The grower’s record' : 'The Growout' ?></a> ›
</p>
<h1>Photo<?= $item['isNew'] ? ' <span class="photo-tag">new</span>' : '' ?></h1>

<section class="card">
    <figure class="photo-full">
        <a href="<?= $this->e($this->url($photo->path())) ?>" title="Open the picture by itself">
            <img src="<?= $this->e($this->url($photo->path())) ?>" alt="<?= $this->e($photo->altText()) ?>"
                 width="<?= $photo->width ?>" height="<?= $photo->height ?>">
        </a>
        <?php if ($photo->caption !== null): ?>
            <figcaption><?= $this->e($photo->caption) ?></figcaption>
        <?php endif; ?>
    </figure>

    <dl class="facts">
        <dt>By</dt>
        <dd><?= $item['uploader'] !== null ? $this->e($item['uploader']) : 'a member who does not show their name' ?></dd>
        <?php if ($photo->takenDate !== null): ?>
            <dt>Taken</dt>
            <dd><?= $this->e($photo->takenDate->format()) ?></dd>
        <?php endif; ?>
        <?php if ($photo->cloneLabel !== null): ?>
            <dt>Clone</dt>
            <dd><?= $this->e($photo->cloneLabel) ?></dd>
        <?php endif; ?>
        <dt>Added</dt>
        <dd><?= $this->e($this->localDate($photo->createdAt)) ?><?= $photo->isPublic ? '' : ' · private' ?></dd>
        <dt>Votes</dt>
        <dd><?= $photo->votes ?></dd>
        <dt>Views</dt>
        <dd><?= $photo->views ?></dd>
    </dl>

    <div class="button-row">
        <?php if ($item['canVote']): ?>
            <form method="post" action="<?= $this->e($this->url('/photos/' . $photo->id . '/vote')) ?>">
                <?= $this->csrfField() ?>
                <input type="hidden" name="vote" value="<?= $item['voted'] ? '0' : '1' ?>">
                <button type="submit" class="btn<?= $item['voted'] ? ' btn--outline' : '' ?>">
                    <?= $item['voted'] ? 'Take my vote back' : 'Vote for this photo' ?>
                </button>
            </form>
        <?php elseif (!$signedIn): ?>
            <span class="muted">Sign in to vote for this photo.</span>
        <?php endif; ?>
        <?php if ($item['canChange']): ?>
            <a class="btn btn--outline" href="<?= $this->e($this->url($photo->editPath())) ?>">Edit details or thumbnail</a>
        <?php endif; ?>
    </div>
</section>

<?php if ($canPin): ?>
    <section class="card">
        <h2>Main photo of <?= $this->e($plant->code()) ?></h2>
        <p class="muted">
            <?php if ($isPinned): ?>
                This photo is pinned as the plant’s main photo. Without a pin, the photo with the most votes is shown.
            <?php else: ?>
                The plant’s page shows the photo with the most votes. Pin this one to show it instead.
            <?php endif; ?>
        </p>
        <form method="post" action="<?= $this->e($this->url('/photos/' . $photo->id . '/main')) ?>" class="form-stack">
            <?= $this->csrfField() ?>
            <input type="hidden" name="pin" value="<?= $isPinned ? '0' : '1' ?>">
            <?php if (isset($errors['main_photo'])): ?>
                <p class="form-field__error"><?= $this->e($errors['main_photo']) ?></p>
            <?php endif; ?>
            <?= $this->partial('partials/moderator-reason', ['needed' => $needsReason, 'error' => $errors['reason'] ?? null]) ?>
            <div><button type="submit" class="btn btn--outline"><?= $isPinned ? 'Remove the pin' : 'Pin as the main photo' ?></button></div>
        </form>
    </section>
<?php endif; ?>

<?= $this->partial('partials/history-link', ['kind' => \SarrSelectReg\Audit\LoggedKind::Photo, 'id' => $photo->id]) ?>
