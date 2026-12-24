# Static analysis

This reads the site's PHP without running it and points out mistakes that tests can miss: a
method that does not exist, a value that may be missing and is used as if it never were, a
docblock that says something else than the code. The reading is done by
[PHPStan](https://phpstan.org).

It is a tool for developers. The site needs none of it, it changes no code and opens no database.

## Running it

```
C:\xampp\php\php.exe tests\StaticAnalysis\run.php
```

It takes under a minute, and a few seconds when little has changed. `[OK] No errors` means nothing
new was found. Run it after a change, beside `tests\run.php`; one does not replace the other.

The first run downloads PHPStan (one file, 31 MB) into `storage/static-analysis/`, which is not in
Git and can be deleted at any time. The file is used only when its checksum is the one in `run.php`.
Without a connection, the message says where to get it and where to put it.

Ignore the note about "PHPStan Turbo" and Composer: that is only about speed.

## When it reports something

Each message gives the file, the line and a name in grey, such as `method.nonObject`. Look that up at
<https://phpstan.org/error-identifiers> when the message is not clear. Then, in this order:

1. **It is right:** mend the code, with a test if a visitor could have met it.
2. **The docblock is wrong:** correct the docblock.
3. **It cannot happen, for a reason PHPStan cannot see:** make the reason visible if that is a
   small change (`?? throw new \LogicException('…')`). Otherwise accept it in the baseline.

Do not rewrite working code only to please the tool.

## The files

| File | What it is |
|---|---|
| `run.php` | The command above; it holds PHPStan's version and checksum |
| `phpstan.neon` | What is checked, how strictly (level 8 of 10), and what is never reported, with the reasons |
| `baseline.neon` | Messages accepted when the check was set up. Written by the tool; do not edit it |

**The baseline** keeps old messages out of the way so that a new one stands out. Most are of one
kind: a record is read back straight after it was saved, or a cross is read through its Seed
Cross, and PHPStan cannot know that it is there.

When an accepted message is gone, the check says `Ignored error pattern … was not matched`. Write
the baseline again, and read what changed in it before you commit:

```
C:\xampp\php\php.exe tests\StaticAnalysis\run.php baseline
git diff tests/StaticAnalysis/baseline.neon
```

A line that was added accepts a message for good, so each one needs a reason.

## A newer PHPStan

Download `phpstan.phar` from <https://github.com/phpstan/phpstan/releases>, work out its checksum with
`certutil -hashfile phpstan.phar SHA256`, and write both into `run.php` (`PHPSTAN_VERSION`,
`PHPSTAN_SHA256`). The project also keeps the same file in its code, at
`https://raw.githubusercontent.com/phpstan/phpstan/<version>/phpstan.phar`; its checksum must be the
same. A newer version may find more; treat that as above. There is no hurry to do this.
