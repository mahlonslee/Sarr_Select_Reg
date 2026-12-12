<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * One-time messages shown at the top of the next page, for example
 * "Growout GO-000004 saved." after a form is submitted and redirected.
 */
final class Flash
{
    /** For your information: nothing went wrong, and nothing was changed. */
    public const INFO = 'info';
    public const SUCCESS = 'success';
    public const WARNING = 'warning';
    public const ERROR = 'error';

    private const SESSION_KEY = 'flash_messages';

    public function __construct(private readonly Session $session)
    {
    }

    public function add(string $type, string $message): void
    {
        $messages = $this->session->get(self::SESSION_KEY, []);
        $messages[] = ['type' => $type, 'message' => $message];
        $this->session->set(self::SESSION_KEY, $messages);
    }

    public function info(string $message): void
    {
        $this->add(self::INFO, $message);
    }

    public function success(string $message): void
    {
        $this->add(self::SUCCESS, $message);
    }

    public function warning(string $message): void
    {
        $this->add(self::WARNING, $message);
    }

    public function error(string $message): void
    {
        $this->add(self::ERROR, $message);
    }

    /**
     * Return all waiting messages and remove them, so each is shown once.
     *
     * @return list<array{type: string, message: string}>
     */
    public function takeAll(): array
    {
        return $this->session->pull(self::SESSION_KEY, []);
    }
}
