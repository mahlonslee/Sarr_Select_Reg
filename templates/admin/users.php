<?php
/**
 * Admin > Users: every account, with role changes, blocking, temporary passwords
 * and closing an account at its member's request (D186). Above them, the new
 * accounts that wait for an Admin's approval, and the ones that were declined
 * (D148), each with the day it will be cleared (Users\AccountRetention, D186).
 *
 * @var \SarrSelectReg\Core\View         $this
 * @var list<\SarrSelectReg\Users\User>  $users    this page of the accounts that have been let in
 * @var \SarrSelectReg\Core\Pagination   $pagination  50 a page (D161 point 6)
 * @var string                           $query    the search text ('' when not searching)
 * @var array<string, string|int>        $listQuery the search and page, kept in each form's address
 *                                                 so an action comes back to this view of the list
 * @var list<\SarrSelectReg\Users\User>  $waiting  new accounts no Admin has decided on, the oldest first
 * @var list<\SarrSelectReg\Users\User>  $declined new accounts an Admin declined
 * @var bool                             $newAccountsWait the setting "New accounts wait for an Admin's approval"
 * @var \SarrSelectReg\Users\User        $me     the Admin viewing the page
 * @var list<\SarrSelectReg\Users\Role>  $roles
 */
use SarrSelectReg\Audit\LoggedKind;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Users\AccountRetention;
use SarrSelectReg\Users\UserAdminService;

?>
<?= $this->partial('partials/admin-nav') ?>
<h1>Users</h1>

<?php if ($waiting !== [] || $newAccountsWait): ?>
<section class="card" id="waiting">
    <h2>Waiting for approval</h2>
    <?php if ($waiting === []): ?>
        <p class="muted">
            No new account is waiting. New accounts wait here for your approval because that
            setting is switched on (<a href="<?= $this->e($this->url('/admin/settings')) ?>">Settings</a>).
        </p>
    <?php else: ?>
        <p class="muted">
            These people have registered and cannot sign in until an Admin approves them. Nothing
            is emailed to them: they find out when they next try to sign in. A declined account is
            kept for <?= $this->e(AccountRetention::DECLINED_KEPT) ?>, so the same email address
            cannot simply register again. An account nobody decides on is cleared after
            <?= $this->e(AccountRetention::WAITING_KEPT) ?>.
            <?php if (!$newAccountsWait): ?>
                The setting is switched off now, so new registrations are let straight in; these
                registered while it was on and still wait for your decision.
            <?php endif; ?>
        </p>
        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Registered</th><th scope="col">Cleared on</th><th scope="col">Decision</th></tr>
                </thead>
                <tbody>
                <?php foreach ($waiting as $user): ?>
                    <tr>
                        <td><?= $this->e($user->displayName) ?></td>
                        <td><?= $this->e($user->email) ?></td>
                        <td><?= $this->e($this->localDateTime($user->createdAt)) ?></td>
                        <td><?= $this->e($this->localDate(AccountRetention::clearsOn($user))) ?></td>
                        <td>
                            <form method="post" action="<?= $this->e($this->url('/admin/users/' . $user->id . '/approve', $listQuery)) ?>" class="inline-form">
                                <?= $this->csrfField() ?>
                                <button type="submit" class="btn btn--small">Approve<span class="visually-hidden"> <?= $this->e($user->displayName) ?></span></button>
                            </form>
                            <form method="post" action="<?= $this->e($this->url('/admin/users/' . $user->id . '/decline', $listQuery)) ?>" class="inline-form">
                                <?= $this->csrfField() ?>
                                <button type="submit" class="btn btn--small btn--outline">Decline<span class="visually-hidden"> <?= $this->e($user->displayName) ?></span></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($declined !== []): ?>
<section class="card">
    <h2>Declined</h2>
    <p class="muted">
        Declined accounts cannot sign in, and their email addresses cannot register again until
        the account is cleared, <?= $this->e(AccountRetention::DECLINED_KEPT) ?> after the decline:
        its name, email address and password are then deleted. Approve one here if the decision
        changes.
    </p>
    <div class="table-scroll">
        <table class="table">
            <thead>
                <tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Registered</th><th scope="col">Cleared on</th><th scope="col">Decision</th></tr>
            </thead>
            <tbody>
            <?php foreach ($declined as $user): ?>
                <tr>
                    <td>
                        <?= $this->e($user->displayName) ?>
                        <div class="small"><a href="<?= $this->e($this->url(LoggedKind::User->historyPathOf($user->id))) ?>">History<span class="visually-hidden"> of <?= $this->e($user->displayName) ?></span></a></div>
                    </td>
                    <td><?= $this->e($user->email) ?></td>
                    <td><?= $this->e($this->localDateTime($user->createdAt)) ?></td>
                    <td><?= $this->e($this->localDate(AccountRetention::clearsOn($user))) ?></td>
                    <td>
                        <form method="post" action="<?= $this->e($this->url('/admin/users/' . $user->id . '/approve', $listQuery)) ?>" class="inline-form">
                            <?= $this->csrfField() ?>
                            <button type="submit" class="btn btn--small btn--outline">Approve after all<span class="visually-hidden"> <?= $this->e($user->displayName) ?></span></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<section class="card">
    <?php if ($waiting !== [] || $declined !== [] || $newAccountsWait): ?>
        <h2>Accounts</h2>
    <?php endif; ?>
    <p class="muted">
        Growers keep their own records. Moderators can also maintain shared records and review
        requests. Admins can also manage users and site settings. Every change here is written to
        the change log. You cannot change your own role or block yourself.
    </p>
    <p class="muted">
        A member who has forgotten their password: open "Temporary password…" in their row. The
        site makes one and shows it to you once, for you to pass on; they must choose a new
        password when they sign in with it. Your own password is changed on the My account page.
    </p>
    <p class="muted">
        A member who asks for their account to be closed: open "Close account…" in their row. Their
        name, email address and password are deleted and cannot be brought back; their records stay,
        under “<?= $this->e(UserAdminService::CLOSED_NAME) ?>”. An Admin is made a Moderator or Grower first.
    </p>

    <form method="get" action="<?= $this->e($this->url('/admin/users')) ?>" class="inline-form" role="search">
        <label class="visually-hidden" for="users-search">Search accounts by name or email</label>
        <input type="search" name="q" id="users-search" value="<?= $this->e($query) ?>" maxlength="60" placeholder="Name or email">
        <button type="submit" class="btn">Search</button>
        <?php if ($query !== ''): ?>
            <a href="<?= $this->e($this->url('/admin/users')) ?>">Show all</a>
        <?php endif; ?>
    </form>

    <?php if ($users === []): ?>
        <p><?= $query !== '' ? 'No account has a name or email matching “' . $this->e($query) . '”.' : 'No accounts yet.' ?></p>
    <?php else: ?>
    <?php if ($query !== ''): ?>
        <p class="muted"><?= $this->e(Text::number($pagination->total)) ?> <?= $pagination->total === 1 ? 'account matches' : 'accounts match' ?> “<?= $this->e($query) ?>”.</p>
    <?php endif; ?>
    <div class="table-scroll">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">Name</th>
                    <th scope="col">Email</th>
                    <th scope="col">Role</th>
                    <th scope="col">Status</th>
                    <th scope="col">Joined</th>
                    <th scope="col">Last sign-in</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $user): ?>
                <?php $isMe = $user->id === $me->id; ?>
                <tr>
                    <td>
                        <?= $this->e($user->displayName) ?><?= $isMe ? ' <span class="muted">(you)</span>' : '' ?>
                        <div class="small"><a href="<?= $this->e($this->url(LoggedKind::User->historyPathOf($user->id))) ?>">History<span class="visually-hidden"> of <?= $this->e($user->displayName) ?></span></a></div>
                    </td>
                    <td><?= $this->e($user->email) ?></td>
                    <td>
                        <?php if ($isMe || $user->isErased()): ?>
                            <?= $this->e($user->role->label()) ?>
                        <?php else: ?>
                            <form method="post" action="<?= $this->e($this->url('/admin/users/' . $user->id . '/role', $listQuery)) ?>" class="inline-form">
                                <?= $this->csrfField() ?>
                                <label class="visually-hidden" for="role-<?= $user->id ?>">Role for <?= $this->e($user->displayName) ?></label>
                                <select name="role" id="role-<?= $user->id ?>">
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?= $this->e($role->value) ?>" <?= $role === $user->role ? 'selected' : '' ?>>
                                            <?= $this->e($role->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn--small">Save</button>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($user->isErased()): ?>
                            <strong>Closed</strong>
                            <div class="muted small"><?= $this->e($this->localDate($user->erasedAt)) ?></div>
                        <?php elseif ($user->isBlocked): ?>
                            <strong>Blocked</strong>
                            <div class="muted small"><?= $this->e((string) $user->blockedReason) ?></div>
                            <form method="post" action="<?= $this->e($this->url('/admin/users/' . $user->id . '/unblock', $listQuery)) ?>" class="inline-form">
                                <?= $this->csrfField() ?>
                                <button type="submit" class="btn btn--small btn--outline">Unblock</button>
                            </form>
                        <?php else: ?>
                            Active
                            <?php if (!$isMe && !$user->isAdmin()): /* Admins must be demoted before blocking */ ?>
                            <details class="block-form">
                                <summary>Block…</summary>
                                <form method="post" action="<?= $this->e($this->url('/admin/users/' . $user->id . '/block', $listQuery)) ?>">
                                    <?= $this->csrfField() ?>
                                    <label for="reason-<?= $user->id ?>">Reason (required, kept in the change log)</label>
                                    <input type="text" name="reason" id="reason-<?= $user->id ?>" maxlength="500" required>
                                    <button type="submit" class="btn btn--small">Block <?= $this->e($user->displayName) ?></button>
                                </form>
                            </details>
                            <?php endif; ?>
                            <?php if ($user->mustChangePassword): ?>
                                <div class="muted small">Has a temporary password, not yet replaced</div>
                            <?php endif; ?>
                            <?php if (!$isMe): /* your own password is changed on My account */ ?>
                            <details class="block-form">
                                <summary>Temporary password…</summary>
                                <form method="post" action="<?= $this->e($this->url('/admin/users/' . $user->id . '/temporary-password', $listQuery)) ?>">
                                    <?= $this->csrfField() ?>
                                    <p class="small">
                                        For a member who has forgotten their password. Their present password
                                        stops working and they are signed out. The new one is shown to you once.
                                    </p>
                                    <button type="submit" class="btn btn--small">Issue one for <?= $this->e($user->displayName) ?></button>
                                </form>
                            </details>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if (!$isMe && !$user->isAdmin() && !$user->isErased()): /* D186; an Admin is demoted first */ ?>
                        <details class="block-form">
                            <summary>Close account…</summary>
                            <form method="post" action="<?= $this->e($this->url('/admin/users/' . $user->id . '/close', $listQuery)) ?>">
                                <?= $this->csrfField() ?>
                                <p class="small">
                                    Only when the member asks. Their name, email address, password, location
                                    and zone are deleted for good; their records stay, under “<?= $this->e(UserAdminService::CLOSED_NAME) ?>”.
                                </p>
                                <label class="small">
                                    <input type="checkbox" name="confirm" value="1" required>
                                    The member asked for this
                                </label>
                                <button type="submit" class="btn btn--small">Close <?= $this->e($user->displayName) ?>’s account</button>
                            </form>
                        </details>
                        <?php endif; ?>
                    </td>
                    <td><?= $this->e($this->localDate($user->createdAt)) ?></td>
                    <td><?= $this->e($this->localDate($user->lastSignInAt)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $this->partial('partials/pagination', [
        'pagination' => $pagination, 'path' => '/admin/users', 'query' => $query === '' ? [] : ['q' => $query],
    ]) ?>
    <?php endif; ?>
</section>
