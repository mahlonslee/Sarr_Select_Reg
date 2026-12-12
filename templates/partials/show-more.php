<?php
/**
 * The "Show more" link under a section that shows its first rows only, with
 * how many are shown. Draws nothing when the section shows everything.
 *
 * The section's element carries the section's name as its id, so the link brings
 * the reader back to the section they were reading.
 *
 * A page can have several of these, all reading "Show 10 more". A screen
 * reader's list of links needs to tell them apart, so the link's name ends
 * with what the section holds ("Show 10 more photos"). That is the section's
 * name with spaces, unless the template gives better words in $what.
 *
 * @var \SarrSelectReg\Core\View     $this
 * @var \SarrSelectReg\Core\ShowMore $more
 * @var array{path: string, query: array<string, scalar>} $moreLink the page's address, and the values
 *      that keep its other sections as they are (ShowMore::query())
 * @var string|null $what optional: what the section holds, in the plural, when its name does not say it well
 */
if (!$more->hasMore()) {
    return;
}
$what ??= str_replace('_', ' ', $more->name);
$size = number_format($more->nextSize());
$next = $this->url($moreLink['path'], [$more->name => $more->batches + 1] + $moreLink['query']) . '#' . $more->name;
?>
<p class="show-more">
    <a class="btn btn--small btn--outline" aria-label="Show <?= $this->e($size) ?> more <?= $this->e($what) ?>"
       href="<?= $this->e($next) ?>">Show <?= $this->e($size) ?> more</a>
    <span class="muted">Showing <?= $this->e(number_format($more->shown())) ?> of <?= $this->e(number_format($more->total)) ?>.</span>
</p>
