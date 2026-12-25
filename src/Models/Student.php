<?php

declare(strict_types=1);

namespace CampusRent\Models;

/**
 * Student domain model (M1/M2/M7 shared contract).
 */
class Student extends User
{
    private string $usn;
    private ?string $createdAt;

    public function __construct(
        ?int $id,
        string $name,
        string $email,
        string $usn,
        string $passwordHash,
        int $coinBalance = 0,
        ?string $createdAt = null
    ) {
        parent::__construct($id, $name, $email, $passwordHash, $coinBalance);
        $this->usn = $usn;
        $this->createdAt = $createdAt;
    }

    public function getRole(): string
    {
        return 'STUDENT';
    }

    public function getUsn(): string
    {
        return $this->usn;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: isset($row['id']) ? (int) $row['id'] : null,
            name: (string) $row['name'],
            email: (string) $row['email'],
            usn: (string) $row['usn'],
            passwordHash: (string) ($row['password_hash'] ?? ''),
            coinBalance: (int) ($row['coin_balance'] ?? 0),
            createdAt: isset($row['created_at']) ? (string) $row['created_at'] : null
        );
    }
}
