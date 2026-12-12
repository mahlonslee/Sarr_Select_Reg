<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * What a page tells search engines and link previews about itself
 * (DECISIONS D149 choice 17).
 *
 * There are two kinds of page:
 *
 *   closed   the default. The page asks not to be indexed and gives no
 *            description and no preview. Sign-in, account, admin and form
 *            pages, error pages ("not found" included), and any page a
 *            controller says nothing about.
 *   open     a public page. It gives one sentence about itself and, when it
 *            has one, a picture; a link to it then shows a title, that
 *            sentence and the picture.
 *
 * A controller makes a page open by handing render() a PageMeta::open(...).
 * Closed is the default on purpose: a new page that nobody thought about is
 * kept out of search engines instead of being described to them.
 *
 * THE RULE FOR AN OPEN PAGE: the description and the picture are read by
 * people who are not signed in, and are copied to other sites. Build them
 * only from what every visitor may see on the page: never a private photo,
 * a private report, or the name of a member who hides it.
 *
 * The tags themselves are written in one place, templates/layout/meta.php.
 */
final class PageMeta
{
    /** A description is cut to this many characters; previews show about this much. */
    public const DESCRIPTION_LENGTH = 200;

    /**
     * @param bool        $indexable   false: the page asks search engines to leave it out
     * @param string|null $description one sentence about the page, as plain text; null for none
     * @param string|null $imagePath   address inside the site of the preview picture
     *                                 (e.g. '/photos/12'); null for none
     */
    private function __construct(
        public readonly bool $indexable,
        public readonly ?string $description,
        public readonly ?string $imagePath
    ) {
    }

    /** A page that asks not to be indexed and describes nothing. */
    public static function closed(): self
    {
        return new self(false, null, null);
    }

    /**
     * A public page.
     *
     * @param string      $description one sentence, from public facts only (see the class comment)
     * @param string|null $imagePath   a picture every visitor may see, as an address inside the site
     */
    public static function open(string $description, ?string $imagePath = null): self
    {
        return new self(true, self::shortened($description), $imagePath);
    }

    /**
     * The text on one line and no longer than DESCRIPTION_LENGTH: a longer one
     * is cut at the last whole word that fits and ends in "…".
     */
    private static function shortened(string $text): string
    {
        $text = Text::oneLine($text);
        if (mb_strlen($text) <= self::DESCRIPTION_LENGTH) {
            return $text;
        }

        $cut = mb_substr($text, 0, self::DESCRIPTION_LENGTH - 1);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > 0) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut, ' ,;:') . '…';
    }
}
