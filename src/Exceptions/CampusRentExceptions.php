<?php

declare(strict_types=1);

namespace CampusRent\Exceptions;

use RuntimeException;

/**
 * Base exception for all CampusRent domain & infrastructure errors.
 */
class CampusRentException extends RuntimeException
{
}

class ValidationException extends CampusRentException
{
    /** @var array<string, string> */
    private array $errors;

    /**
     * @param array<string, string> $errors
     */
    public function __construct(string $message, array $errors = [], int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->errors = $errors;
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}

class DuplicateAccountException extends CampusRentException
{
}

class InvalidCredentialsException extends CampusRentException
{
}

class UnauthorizedException extends CampusRentException
{
}

class NotOwnerException extends CampusRentException
{
}

class ItemLockedException extends CampusRentException
{
}

class ItemUnavailableException extends CampusRentException
{
}

class InsufficientCoinsException extends CampusRentException
{
}

class OverlapException extends CampusRentException
{
}

class SelfRentException extends CampusRentException
{
}

class SelfBuyException extends CampusRentException
{
}

class InvalidHandoverCodeException extends CampusRentException
{
}

class InvalidStateException extends CampusRentException
{
}

class ImageUploadException extends CampusRentException
{
}

class NotFoundException extends CampusRentException
{
}

class DataAccessException extends CampusRentException
{
}

class DuplicateOperationException extends CampusRentException
{
}

class CsrfException extends CampusRentException
{
}
