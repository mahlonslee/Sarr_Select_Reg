<?php
/**
 * The tags in <head> for search engines and link previews (DECISIONS D149
 * choice 17). The one place they are written; the layout includes it for
 * every page.
 *
 * A closed page (the default, see Core\PageMeta) gets one tag that asks not
 * to be indexed, and nothing else. An open page gets its description, and
 * the "og:" and "twitter:" tags that make a link to it show a title, the
 * sentence and, when the page has one, a picture.
 *
 * The page's full address and its picture are written only when the site
 * knows where it is on the internet (the setting app.public_url): a preview
 * cannot use an address that starts with "/".
 *
 * @var \SarrSelectReg\Core\View     $this
 * @var string                       $pageTitle
 * @var \SarrSelectReg\Core\PageMeta $pageMeta
 * @var string                       $siteName
 * @var string                       $currentPath path of the current request, without its query
 */
if (!$pageMeta->indexable): ?>
<meta name="robots" content="noindex">
<?php
    return;
endif;

// The address without its query (?page=2, ?photos=3): one address for one page.
$address = $this->absoluteUrl($currentPath);
$image = $pageMeta->imagePath === null ? null : $this->absoluteUrl($pageMeta->imagePath);
?>
<meta name="description" content="<?= $this->e($pageMeta->description) ?>">
    <meta property="og:site_name" content="<?= $this->e($siteName) ?>">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= $this->e($pageTitle) ?>">
    <meta property="og:description" content="<?= $this->e($pageMeta->description) ?>">
<?php if ($address !== null): ?>
    <meta property="og:url" content="<?= $this->e($address) ?>">
<?php endif; ?>
<?php if ($image !== null): ?>
    <meta property="og:image" content="<?= $this->e($image) ?>">
<?php endif; ?>
    <meta name="twitter:card" content="<?= $image !== null ? 'summary_large_image' : 'summary' ?>">
