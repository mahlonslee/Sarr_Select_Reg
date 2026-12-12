<?php

declare(strict_types=1);

namespace SarrSelectReg\Core;

/**
 * Thrown by a service when submitted values break the rules. It carries one
 * message per form field, so the controller can show the form again with each
 * message next to its field.
 *
 * Example:
 *   throw new ValidationException(['email' => 'That email address is already registered.']);
 */
final class ValidationException extends \RuntimeException
{
    /** @param array<string, string> $errors field name => message for the person */
    public function __construct(private readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
