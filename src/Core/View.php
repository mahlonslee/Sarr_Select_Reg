<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Renders PHP templates from the templates/ folder.
 *
 * Inside a template, $this is this View, so templates use its helpers:
 *   <?= $this->e($plant['name']) ?>        escape text for HTML (ALWAYS do this)
 *   <?= $this->url('/plants') ?>           a link inside the site
 *   <?= $this->asset('css/site.css') ?>    a file in public/assets
 *   <?= $this->csrfField() ?>              the security field every form needs
 *   <?= $this->e($this->localDate($x->createdAt)) ?>  a stored UTC time as the viewer's local date ('Dec 5, 2026')
 *   <?= $this->partial('partials/x', [...]) ?>  a reusable piece of a page
 *   <?= $this->absoluteUrl('/plants') ?>   the same address as other sites must write it
 *
 * Templates only display data they are given. They never query the database
 * or decide business rules.
 */
final class View
{
    /** @var array<string, mixed> values every template and the layout can use */
    private array $shared = [];

    /** Shows stored UTC times in the viewer's time zone. */
    private readonly LocalTime $localTime;

    /**
     * Where the site is on the internet, e.g. 'https://registry.example.org'
     * (the setting app.public_url); '' while that is not known.
     */
    private readonly string $publicOrigin;

    /**
     * @param LocalTime|null $localTime    the viewer's time zone; UTC when not given
     * @param string         $publicOrigin the setting app.public_url; anything that is not
     *                                     "http(s)://host" counts as not set
     */
    public function __construct(
        private readonly string $templateFolder,
        private readonly string $publicFolder,
        private readonly string $baseUrl,
        ?LocalTime $localTime = null,
        string $publicOrigin = ''
    ) {
        $this->localTime = $localTime ?? new LocalTime('UTC');
        $publicOrigin = rtrim(trim($publicOrigin), '/');
        $this->publicOrigin = preg_match('#\Ahttps?://[A-Za-z0-9.\-\[\]:]+\z#', $publicOrigin) === 1 ? $publicOrigin : '';
    }

    /** Make a value available to every template (for example the menu). */
    public function share(string $name, mixed $value): void
    {
        $this->shared[$name] = $value;
    }

    /**
     * Render a page template inside the site layout.
     *
     * @param string               $template e.g. 'pages/home' for templates/pages/home.php
     * @param array<string, mixed> $data     variables for the template
     * @param string               $title    browser-tab title for this page
     * @param PageMeta|null        $meta     what the page tells search engines and link
     *                                       previews; not given = a closed page (not indexed)
     */
    public function page(string $template, array $data, string $title, ?PageMeta $meta = null): string
    {
        $content = $this->partial($template, $data);

        return $this->partial('layout/base', [
            'content'   => $content,
            'pageTitle' => $title,
            'pageMeta'  => $meta ?? PageMeta::closed(),
        ]);
    }

    /**
     * Render one template file and return its HTML.
     *
     * @param array<string, mixed> $data
     */
    public function partial(string $template, array $data = []): string
    {
        if (!preg_match('#\A[a-z0-9_\-]+(/[a-z0-9_\-]+)*\z#', $template)) {
            throw new \InvalidArgumentException("Invalid template name '$template'.");
        }

        $file = $this->templateFolder . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("Template not found: templates/$template.php");
        }

        return $this->capture($file, array_merge($this->shared, $data));
    }

    /** Escape text so it is shown as text, never run as HTML or script. */
    public function e(mixed $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * A stored UTC time as a date in the viewer's time zone, e.g. 'Dec 5, 2026'.
     * Null (never happened) gives an em dash.
     */
    public function localDate(?string $utc): string
    {
        return $utc === null ? '—' : $this->localTime->date($utc);
    }

    /** A stored UTC time as the month in the viewer's time zone, e.g. 'Dec 2026'. */
    public function localMonth(?string $utc): string
    {
        return $utc === null ? '—' : $this->localTime->month($utc);
    }

    /** A stored UTC time as date and time in the viewer's time zone, e.g. 'Dec 5, 2026, 10:30 AM PST'. */
    public function localDateTime(?string $utc): string
    {
        return $utc === null ? '—' : $this->localTime->dateTime($utc);
    }

    /**
     * A stored UTC time as date and time in the viewer's time zone, written
     * '2026-12-05 10:30 PST'. Only for the change log and the Admin's backups (D185);
     * every other page uses localDateTime().
     */
    public function isoDateTime(?string $utc): string
    {
        return $utc === null ? '—' : $this->localTime->isoDateTime($utc);
    }

    /**
     * An escaped-ready address inside the site, e.g. url('/plants', ['q' => 'flava']).
     *
     * @param array<string, scalar> $query
     */
    public function url(string $path = '/', array $query = []): string
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        return $url;
    }

    /**
     * An address inside the site as another site has to write it, with
     * "https://..." in front: for link previews, which do not understand an
     * address that starts with "/". Null while the site does not know where
     * it is on the internet (the setting app.public_url is empty), because
     * the address a visitor typed is not to be trusted for this.
     */
    public function absoluteUrl(string $path): ?string
    {
        return $this->publicOrigin === '' ? null : $this->publicOrigin . $this->url($path);
    }

    /**
     * Address of a file in public/assets. The file's modified time is added so
     * browsers fetch a fresh copy whenever the file changes.
     */
    public function asset(string $path): string
    {
        $path = ltrim($path, '/');
        $file = $this->publicFolder . '/assets/' . $path;
        $version = is_file($file) ? (string) filemtime($file) : '0';

        return $this->baseUrl . '/assets/' . $path . '?v=' . $version;
    }

    /**
     * The attributes that tell a screen reader what belongs to a form field:
     * its hint (the element with the id "<id>-help"), its error message
     * ("<id>-error", drawn by partials/field-error) and that its value was
     * refused. Put inside the field's own tag:
     *
     *     <select id="field-stage" <?= $this->fieldState('field-stage', $errors['stage'] ?? null) ?>>
     *
     * On the <fieldset> of a group of radio buttons or checkboxes use
     * groupState() instead.
     */
    public function fieldState(string $id, ?string $error, bool $hasHelp = false): string
    {
        return $this->groupState($id, $error, $hasHelp) . ($error !== null ? ' aria-invalid="true"' : '');
    }

    /** As fieldState(), for a <fieldset>: a group has a description, but cannot itself be marked invalid. */
    public function groupState(string $id, ?string $error, bool $hasHelp = false): string
    {
        $describedBy = trim(($hasHelp ? $id . '-help ' : '') . ($error !== null ? $id . '-error' : ''));

        return $describedBy === '' ? '' : 'aria-describedby="' . $this->e($describedBy) . '"';
    }

    /** The hidden CSRF field that must be inside every <form method="post">. */
    public function csrfField(): string
    {
        $token = (string) ($this->shared['csrfToken'] ?? '');

        return '<input type="hidden" name="' . Csrf::FIELD_NAME . '" value="' . $this->e($token) . '">';
    }

    /**
     * Include a template file with $data as local variables and return its output.
     * Kept separate so templates cannot see this method's own variables.
     *
     * @param array<string, mixed> $data
     */
    private function capture(string $file, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $error) {
            ob_end_clean();
            throw $error;
        }

        return (string) ob_get_clean();
    }
}
