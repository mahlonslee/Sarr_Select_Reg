<?php
/**
 * Admin > Backups: every backup of the database and the photos, newest first,
 * with "Back up now" and a "Verify" button for each. Nothing here downloads,
 * deletes or restores a backup.
 *
 * @var \SarrSelectReg\Core\View                 $this
 * @var list<\SarrSelectReg\Backups\Backup>      $backups     newest first
 * @var list<string>                             $unfinished  names of backups started and not finished
 * @var string                                   $folder      where the backups are kept on the host
 * @var int                                      $keep        how many of the newest are kept; 0 = all
 * @var bool                                     $onTestCopy  true on the test copy, where no backup is made
 * @var int                                      $makeMinutes how long "Back up now" may run
 */
use SarrSelectReg\Backups\Backup;
use SarrSelectReg\Backups\ByteSize;

/** How many of a failed backup's problems are written out; the rest are counted. */
$problemsShown = 10;
?>
<?= $this->partial('partials/admin-nav') ?>
<h1>Backups</h1>
<p class="muted">
    A backup is a copy of the whole database and of every photo file, taken at one moment.
    Times are in your time zone.
</p>

<section class="card">
    <h2>Back up now</h2>
    <?php if ($onTestCopy): ?>
        <p class="flash flash--warning" role="note">
            This is the test copy of the site, so no backup can be made here: a backup must hold the
            real data. The backups listed below are the real site's.
        </p>
    <?php endif; ?>
    <p>
        The new backup is checked as soon as it is made.
        <?php if ($keep > 0): ?>
            When it is sound, the newest <?= (int) $keep ?> backups are kept and older ones are removed.
        <?php else: ?>
            Every backup is kept; none is removed.
        <?php endif; ?>
        Making one is written to the change log.
    </p>
    <form method="post" action="<?= $this->e($this->url('/admin/backups')) ?>">
        <?= $this->csrfField() ?>
        <button type="submit" class="btn">Back up now</button>
    </form>
    <p class="muted small">
        With many photos this can take a few minutes; wait for the page to come back and do not
        press the button twice. It may run for up to <?= (int) $makeMinutes ?> minutes. If the
        page stops with an error instead, the host cut it short: make the backup on the host
        with <code>tools\backup.php make</code>.
    </p>
</section>

<section class="card">
    <h2>Where the files are</h2>
    <p>
        Each backup is a folder inside <code class="path"><?= $this->e($folder) ?></code> on the computer that
        runs the site, named after the date and time (UTC) it was made. A backup holds every
        member's email address and password fingerprint, so it cannot be downloaded, deleted or
        restored from this page: the files are fetched from the host by someone who can reach
        them there. A backup that stays on the same computer as the site is lost with it, so
        copy the newest one somewhere else from time to time.
    </p>
</section>

<?php if ($unfinished !== []): ?>
    <section class="card">
        <h2>Not finished</h2>
        <p>
            <?= count($unfinished) === 1 ? 'A backup was' : count($unfinished) . ' backups were' ?>
            started and not finished:
            <?php foreach ($unfinished as $index => $name): ?>
                <?= $index > 0 ? ', ' : '' ?><code><?= $this->e($name) ?>.partial</code>
            <?php endforeach; ?>.
            If one is being made right now, look again in a minute. Otherwise it was cut off
            part-way; it is not a backup, and its folder can be deleted on the host.
        </p>
    </section>
<?php endif; ?>

<section class="card">
    <h2>Backups kept</h2>
    <?php if ($backups === []): ?>
        <p class="muted">There is no backup yet.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Made</th>
                        <th scope="col">Size</th>
                        <th scope="col">Photo files</th>
                        <th scope="col">Last check</th>
                        <th scope="col">Check it</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($backups as $backup): ?>
                    <tr>
                        <td>
                            <span class="table__when"><?= $this->e($this->isoDateTime($backup->madeAt())) ?></span>
                            <div class="muted small table__when">Folder <code><?= $this->e($backup->name) ?></code></div>
                        </td>
                        <?php if ($backup->manifest === null): ?>
                            <td colspan="2" class="muted">Not known: its list of contents (manifest.json) is missing or cannot be read.</td>
                        <?php else: ?>
                            <td><?= $this->e(ByteSize::inWords($backup->manifest->totalBytes())) ?></td>
                            <td><?= (int) $backup->manifest->photoFileCount() ?></td>
                        <?php endif; ?>
                        <td>
                            <?php if ($backup->statusWord() === Backup::NOT_CHECKED): ?>
                                <span class="muted">Not checked yet</span>
                            <?php else: ?>
                                <?php if ($backup->isVerified()): ?>
                                    <strong class="status-word status-word--good">Verified</strong>
                                <?php else: ?>
                                    <strong class="status-word status-word--bad">FAILED: do not rely on it</strong>
                                <?php endif; ?>
                                <div class="muted small table__when">checked <?= $this->e($this->isoDateTime($backup->checkedAt)) ?></div>
                                <?php if ($backup->problems !== []): ?>
                                    <ul class="small">
                                        <?php foreach (array_slice($backup->problems, 0, $problemsShown) as $problem): ?>
                                            <li><?= $this->e($problem) ?></li>
                                        <?php endforeach; ?>
                                        <?php if (count($backup->problems) > $problemsShown): ?>
                                            <li>and <?= count($backup->problems) - $problemsShown ?> more.</li>
                                        <?php endif; ?>
                                    </ul>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="post" action="<?= $this->e($this->url('/admin/backups/verify')) ?>" class="inline-form">
                                <?= $this->csrfField() ?>
                                <input type="hidden" name="name" value="<?= $this->e($backup->name) ?>">
                                <button type="submit" class="btn btn--small btn--outline" aria-label="Verify backup <?= $this->e($backup->name) ?>">Verify</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="muted small">
            "Verify" compares every file with the list written when the backup was made and
            checks that the database copy is sound. It changes nothing in the backup's data.
        </p>
    <?php endif; ?>
</section>
