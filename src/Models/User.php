<?php

declare(strict_types=1);

namespace CampusRent\Models;

use CampusRent\Exceptions\ValidationException;

/**
 * Abstract base class for CampusRent users (shared domain model).
 * Note: Intentionally provides NO public balance setter — CoinService is the
 * sole authority permitted to mutate coin balances.
 */
abstract class User
{
    protected ?int $id;
    protected string $name;
    protected string $email;
    protected string $passwordHash;
    protected int $coinBalance;

    public function __construct(
        ?int $id,
        string $name,
        string $email,
        string $passwordHash,
        int $coinBalance = 0
    ) {
        if ($coinBalance < 0) {
            throw new ValidationException('Coin balance cannot be negative.');
        }

        $this->id = $id;
        $this->name = $name;
        $this->email = $email;
        $this->passwordHash = $passwordHash;
        $this->coinBalance = $coinBalance;
    }

    abstract public function getRole(): string;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getPasswordHash(): string
    {
        return $this->passwordHash;
    }

    public function getCoinBalance(): int
    {
        return $this->coinBalance;
    }

    public function verifyPassword(string $plainPassword): bool
    {
        return password_verify($plainPassword, $this->passwordHash);
    }
}
