<?php
/**
 * Privacy page: what the site keeps about a visitor and a member, who can see
 * it, and how long it is kept (D186; the owner accepted the draft of
 * 2026-12-12 as written, to edit later).
 *
 * Every sentence describes what the code does. When a rule changes, change
 * the sentence here too; the comment beside each part names the code or the
 * decision it describes. It is a plain description, not legal advice.
 *
 * The periods are the constants of Users\AccountRetention and the backups'
 * count, so they are given by the controller and never typed in here.
 *
 * @var \SarrSelectReg\Core\View $this
 * @var string $siteName
 * @var string $declinedKept  how long a declined account is kept, e.g. "6 months"
 * @var string $waitingKept   how long an undecided account is kept, e.g. "60 days"
 * @var int    $sheetKept     how many days an unfinished import is kept
 * @var int    $backupsKept   how many backups are kept; 0 when every one is kept
 * @var string $closedName    the name a closed account's records show
 * @var string $adminContact  how to reach an Admin, the setting of that name (D192)
 */
?>
<h1>Privacy</h1>

<section class="card">
    <p>
        <?= $this->e($siteName) ?> is a community registry of <em>Sarracenia</em> plants in
        cultivation, run by volunteers. This page says what the site keeps about you, who can see
        it, and how long it is kept.
    </p>
</section>

<section class="card">
    <h2>If you only read the site</h2>
    <p>You do not need an account to read the registry, and the site does not track you.</p>
    <ul>
        <li>There are no adverts, no analytics and no tracking cookies, and nothing is shared with
            or sold to anyone.</li>
        <?php /* Core\RateLimiter and Photos\PhotoViewCounter: keyed hashes, removed after a day. */ ?>
        <li>To count how many people view a photo, and to slow down people trying to guess
            passwords, the site uses your internet (IP) address for a moment. It is never stored as
            it is: only a scrambled form that cannot be turned back into the address, and that is
            deleted within a day.</li>
        <?php /* public/assets/js/theme.js keeps the choice in localStorage. */ ?>
        <li>If you use the light or dark switch, your choice is kept in your own browser, not on
            the site.</li>
        <li>The web host may keep its own short-lived server logs, as almost every host does.</li>
    </ul>
</section>

<section class="card">
    <h2>If you have an account</h2>

    <h3>What the site keeps</h3>
    <ul>
        <li>The name you chose, and your email address.</li>
        <li>Your password, stored only in a scrambled form that nobody, Admins included, can read.</li>
        <li>If you fill them in: where you grow, your growing zone and your time zone.</li>
        <li>What you add: records, collection entries, notes, grow reports, photos, votes, requests
            and suggested corrections, and a log of changes to shared records.</li>
        <?php /* member_visits, D182. */ ?>
        <li>When you last used the site, used only to mark photos that are new to you.</li>
        <?php /* Core\Session: HttpOnly, SameSite=Lax. */ ?>
        <li>A sign-in cookie, needed to keep you signed in. It is removed when you sign out.</li>
    </ul>

    <?php /* D40, D44, D58, D151; the same rules as About, "What is public and what is private". */ ?>
    <h3>Who can see it</h3>
    <ul>
        <li><strong>Only the site's Admins:</strong> your email address. <strong>Nobody:</strong>
            your password.</li>
        <li><strong>Everyone:</strong> your name on the records you add, requests for a higher stage
            and their decisions, and your public notes, grow reports and photos.</li>
        <li><strong>Your choice:</strong> your name as a holder of a plant; whether a note, report
            or photo is public, private (you, Moderators and Admins) or a draft (you only); where you
            grow and your zone; whether you are on the Growers list. You can change these on My
            account and on each record.</li>
    </ul>

    <?php /* Photos\ImageResizer: saved again as a JPEG, only the date taken is read first. */ ?>
    <h3>Photos</h3>
    <p>
        When you upload a photo, the site makes a new copy of it. The site reads the date the
        photo was taken, but the copy <strong>leaves out everything else your camera or phone
        stored in the file, including its GPS location.</strong> The file you uploaded is not kept.
    </p>
</section>

<section class="card">
    <h2>How long it is kept</h2>
    <p>
        The registry is meant to be a lasting record, so records are not deleted: a plant, cross
        or Growout keeps its ID and history, so links and family trees stay intact.
    </p>
    <ul>
        <li>Records of failed sign-in attempts, and photo view counting: one day.</li>
        <?php /* GrowerSheets\SheetDraftRepository, D235. */ ?>
        <li>A spreadsheet a Moderator or Admin uploads to import their plants: the file is not kept, only the text in it,
            until they finish or cancel the import. One left unfinished is deleted
            after <?= $this->e((string) $sheetKept) ?> days.</li>
        <?php /* Users\AccountRetention, D186. */ ?>
        <li>An account an Admin declines: <?= $this->e($declinedKept) ?>. An account no Admin has
            decided on: <?= $this->e($waitingKept) ?> from registering. Then its name, email address
            and password are deleted, and the address may be used to register again.</li>
        <?php /* Backups\BackupService keeps the newest; the newest checked one is never removed (D161). */ ?>
        <?php if ($backupsKept > 0): ?>
        <li>Backups of the site: the newest <?= $this->e((string) $backupsKept) ?> are kept, so
            something deleted may stay in a backup for a while before it is replaced.</li>
        <?php else: ?>
        <li>Backups of the site are all kept, so something deleted stays in the older backups.</li>
        <?php endif; ?>
    </ul>
</section>

<section class="card">
    <?php /* Users\UserAdminService::close(), D186. */ ?>
    <h2>Closing your account</h2>
    <p>
        You can ask a site Admin to close your account (how to reach one is below). Your email address, password, where you
        grow and your zone are then deleted, and the account can no longer be used. What you added
        to the registry stays, because other growers' records depend on it; it is shown under
        “<?= $this->e($closedName) ?>” instead of your name. A name you had drawn onto your photos
        stays in those pictures; ask, and those photos can be taken down.
    </p>
</section>

<section class="card">
    <?php /* Setting::AdminContact, D192: set by the Admins on Admin > Settings. */ ?>
    <h2 id="admin-contact">Questions, and reaching an Admin</h2>
    <p><?= $this->e($adminContact) ?></p>
</section>

<p class="muted small">This page describes what the site does; it is not legal advice.</p>
