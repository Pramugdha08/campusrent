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
    private ?string $branch;
    private ?int $admissionYear;
    private ?int $expectedGraduationYear;
    private bool $isVerified;
    private ?string $verifiedAt;

    public function __construct(
        ?int $id,
        string $name,
        string $email,
        string $usn,
        string $passwordHash,
        int $coinBalance = 0,
        ?string $createdAt = null,
        ?string $branch = null,
        ?int $admissionYear = null,
        ?int $expectedGraduationYear = null,
        bool $isVerified = false,
        ?string $verifiedAt = null
    ) {
        parent::__construct($id, $name, $email, $passwordHash, $coinBalance);
        $this->usn = $usn;
        $this->createdAt = $createdAt;
        $this->branch = $branch;
        $this->admissionYear = $admissionYear;
        $this->expectedGraduationYear = $expectedGraduationYear;
        $this->isVerified = $isVerified;
        $this->verifiedAt = $verifiedAt;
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

    public function getBranch(): ?string
    {
        return $this->branch;
    }

    public function getAdmissionYear(): ?int
    {
        return $this->admissionYear;
    }

    public function getExpectedGraduationYear(): ?int
    {
        return $this->expectedGraduationYear;
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function getVerifiedAt(): ?string
    {
        return $this->verifiedAt;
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
            createdAt: isset($row['created_at']) ? (string) $row['created_at'] : null,
            branch: isset($row['branch']) && $row['branch'] !== null ? (string) $row['branch'] : null,
            admissionYear: isset($row['admission_year']) && $row['admission_year'] !== null ? (int) $row['admission_year'] : null,
            expectedGraduationYear: isset($row['expected_graduation_year']) && $row['expected_graduation_year'] !== null ? (int) $row['expected_graduation_year'] : null,
            isVerified: (bool) ($row['is_verified'] ?? false),
            verifiedAt: isset($row['verified_at']) && $row['verified_at'] !== null ? (string) $row['verified_at'] : null
        );
    }
}
