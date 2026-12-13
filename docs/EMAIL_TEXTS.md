# Email texts (for when the site sends email)

**The site sends no email today** (D93, D148). These are the texts the owner accepted on
2026-12-12 (D186) for the day email is built (`REMAINING_WORK_ESTIMATES.md` item 6d: a mail
setting, a sender class, templates, tests). They are kept here, not in `templates/`, so that
no code reads them before that job; that job turns each into a template and may reword them
with the owner.

The owner's words: "accept your default for now; I can edit later when email is active on the
website if needed." So treat the "Recommended?" column as the starting list, and ask before
building the optional ones.

Words in `[square brackets]` are choices still open. `{curly braces}` are filled in by the
site when it sends. The time limits (24 hours for an address check, 1 hour for a reset link)
are suggestions for that job, not decisions.

## The emails

General rules: short, plain, no marketing, one link at most, the site's name as the
sender, and a reply address only if you want replies. Every email ends with the same footer.

**Sender name:** `{site name}` (from Admin > Settings)
**Reply-to:** `[an address you read, or "no-reply" so replies go nowhere]`

**Footer for every email:**
> You are getting this because an account at {site name} uses this address. If that was not
> you, you can ignore this email. {site address}

### Which emails to build

| # | Email | When | Recommended? |
|---|---|---|---|
| A1 | Confirm your address | Right after registering | **Yes.** Stops sign-ups with someone else's address. |
| A2 | Password reset link | Member asks on the sign-in page | **Yes.** Removes the "ask an Admin" step for most people. |
| A3 | Your account is ready (approved) | Admin approves a waiting account | **Yes**, if approval of new accounts is switched on. |
| A4 | About your account request (declined) | Admin declines a waiting account | **Yes**, same condition. |
| A5 | New account waiting (to Admins) | Someone registers while approval is on | **Yes**, same condition. Otherwise Admins must keep checking. |
| A6 | Your request was decided | A stage request is approved or declined | Optional. Members can switch it off on My account. |
| A7 | A correction was suggested / decided | Correction to your record, or yours decided | Optional, same switch as A6. |
| A8 | Your password was changed | After any password change | Optional, but cheap and a good safety net. |

### A1. Confirm your address

**Subject:** Confirm your email for {site name}

> Hi {name},
>
> Thanks for joining {site name}, the community registry for Sarracenia selections.
>
> Please confirm this is your email address by opening this link within 24 hours:
>
> {link}
>
> [If approval is on:] Once confirmed, a site Admin will look at your account. The site will
> email you when it is ready to use.
>
> Happy growing,
> The {site name} volunteers

### A2. Password reset link

**Subject:** Reset your {site name} password

> Hi {name},
>
> Someone (hopefully you) asked to reset the password for your {site name} account.
> To choose a new password, open this link within 1 hour:
>
> {link}
>
> If you did not ask for this, you can ignore this email: your password has not changed.
>
> The {site name} volunteers

### A3. Your account is ready

**Subject:** Welcome to {site name}: your account is ready

> Hi {name},
>
> Good news: your account has been approved and you can sign in now at {sign-in link}.
>
> A good place to start is adding a plant you grow, or a cross you have made. The About page
> ({about link}) explains how records fit together and how plants move up through the stages.
>
> Welcome aboard,
> The {site name} volunteers

### A4. About your account request (declined)

Kept short and neutral on purpose. The Admin's decline note is **not** included, because it is
written for other Admins.

**Subject:** About your {site name} account request

> Hi {name},
>
> Thanks for your interest in {site name}. A site Admin has looked at your account request
> and was not able to approve it this time.
>
> [Choose one:]
> (a) If you think this was a mistake, you can reply to this email and an Admin will take
> another look.
> (b) If you think this was a mistake, you can [contact the site at ... ].
>
> The {site name} volunteers

### A5. New account waiting (to every Admin)

**Subject:** {site name}: a new account is waiting for approval

> {name} ({email}) registered on {date} and is waiting for an Admin to approve or decline the
> account.
>
> Admin > Users: {link}
>
> [There are {count} accounts waiting in all.]

### A6. Your request was decided

**Subject:** Your request for {plant ID} was {approved / declined}

> Hi {name},
>
> Your request to move {plant ID} {plant name} to {stage} was {approved / declined} by
> {reviewer}.
>
> [If declined:] Their note: "{decision note}"
> [If declined:] You can ask again once something has changed; the plant's page shows how.
>
> See the request: {link}
>
> To stop these emails, switch off "Email me about my requests" on My account.

### A7. Corrections

**To the record's creator, when a correction is suggested.**
**Subject:** A correction was suggested for {record ID}

> Hi {name},
>
> {suggester} suggested a correction to {field} on {record ID}, a record you added:
> "{suggested value}". Their reason: "{reason}".
>
> You can accept or decline it here: {link}. If you do nothing, a Moderator may decide it.
>
> To stop these emails, switch off "Email me about my requests" on My account.

**To the suggester, when it is decided.**
**Subject:** Your correction to {record ID} was {accepted / declined}

> Hi {name},
>
> Your suggested correction to {field} on {record ID} was {accepted / declined}.
> [If there is a note:] Note: "{decision note}"
>
> See it here: {link}

### A8. Your password was changed

**Subject:** Your {site name} password was changed

> Hi {name},
>
> The password for your {site name} account was changed on {date and time}.
>
> If this was you, there is nothing to do. If it was not, reset your password now at
> {reset link} [or: contact an Admin at ...].
>
> The {site name} volunteers
