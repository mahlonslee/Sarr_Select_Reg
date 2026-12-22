<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Site-wide error handling.
 *
 * - Every PHP warning or notice is turned into an exception, so small bugs
 *   are noticed during development instead of being silently ignored.
 * - Every uncaught error is written to storage/logs/php-errors.log. The file
 *   has a size cap ('logs.max_bytes'): past it, it is set aside as
 *   php-errors.log.1 and a new one is started (Core\LogFile).
 * - An error PHP cannot turn into an exception (out of memory, out of time)
 *   ends the request at once; PHP logs it, and the visitor still gets the
 *   error page instead of an empty one (handleShutdown()).
 * - Visitors see full details only when app.debug is true on a development PC;
 *   on a public host ('app.environment' => 'production') they always see a
 *   plain "something went wrong" page.
 */
final class ErrorHandler
{
    private static bool $debug = false;

    public static function register(Config $config): void
    {
        // Never on a public host, whatever app.debug says (Core\Environment).
        self::$debug = Environment::fromConfig($config)->showsErrorDetails();

        $logFolder = (string) $config->require('paths.logs');
        if (!is_dir($logFolder)) {
            mkdir($logFolder, 0775, true);
        }
        // Checked once at the start of every request and command: one look at
        // the file's size, and a rename when it has passed the cap.
        LogFile::capSize($logFolder . '/php-errors.log', (int) $config->get('logs.max_bytes', 0));

        error_reporting(E_ALL);
        ini_set('display_errors', '0'); // Our own handler decides what is shown.
        ini_set('log_errors', '1');
        ini_set('error_log', $logFolder . '/php-errors.log');
        // Leave function arguments out of stack traces, so a password passed to a
        // sign-in or change-password function is never shown on the debug page or logged.
        ini_set('zend.exception_ignore_args', '1');

        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    /**
     * Convert a PHP warning/notice into an exception.
     * Errors silenced with @ (error_reporting excludes them) are left alone.
     */
    public static function handleError(int $level, string $message, string $file, int $line): bool
    {
        if (!(error_reporting() & $level)) {
            return false;
        }

        throw new \ErrorException($message, 0, $level, $file, $line);
    }

    /**
     * Last-resort handler for any exception nothing else caught.
     */
    public static function handleException(\Throwable $error): void
    {
        error_log(sprintf(
            'Uncaught %s: %s in %s:%d',
            $error::class,
            $error->getMessage(),
            $error->getFile(),
            $error->getLine()
        ));

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $error . PHP_EOL);
            exit(1);
        }

        self::sendErrorPage($error);
    }

    /**
     * Runs at the end of every request: when it ended in an error that PHP does
     * not hand to handleException(), show the error page. PHP has logged it.
     */
    public static function handleShutdown(): void
    {
        $last = error_get_last();
        if ($last === null || PHP_SAPI === 'cli' || !self::endsRequest($last['type'])) {
            return;
        }

        self::sendErrorPage(new \ErrorException($last['message'], 0, $last['type'], $last['file'], $last['line']));
    }

    /** True for the kinds of error that stop PHP at once. */
    public static function endsRequest(int $type): bool
    {
        return in_array($type, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true);
    }

    private static function sendErrorPage(\Throwable $error): void
    {
        // Throw away any half-built page so the error page is not mixed into it.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }

        echo self::errorPage($error);
    }

    /**
     * A self-contained error page. It deliberately uses no templates or
     * database, because those may be the very thing that failed.
     */
    private static function errorPage(\Throwable $error): string
    {
        $details = '';
        if (self::$debug) {
            $details = '<pre style="white-space:pre-wrap;background:#f4f4f4;padding:1em">'
                . htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8')
                . '</pre>';
        }

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<title>Something went wrong</title></head>'
            . '<body style="font-family:sans-serif;margin:2em;max-width:60em">'
            . '<h1>Something went wrong</h1>'
            . '<p>Sorry, the page could not be shown. Please go back and try again. '
            . 'If it keeps happening, tell the site Admin.</p>'
            . $details
            . '</body></html>';
    }
}
