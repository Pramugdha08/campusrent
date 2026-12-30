<?php

declare(strict_types=1);

namespace CampusRent\Services;

use CampusRent\Database\Database;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\DuplicateAccountException;
use CampusRent\Exceptions\InvalidCredentialsException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\UnauthorizedException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\Student;
use CampusRent\Repositories\CoinTransactionRepository;
use CampusRent\Repositories\UserRepository;
use CampusRent\Repositories\UserRepositoryInterface;
use CampusRent\Support\CsrfGuard;
use CampusRent\Support\Session;
use CampusRent\Support\Validator;
use PDOException;

/**
 * AuthService — Member 1 (M1 Authentication & CIT Eligibility).
 *
 * Enforces:
 *   - Strict Cambridge Institute of Technology email format:
 *       firstname.yearofadmissionbranch@cambridge.edu.in
 *   - Allowed branches (CSE, ISE, ECE, AIML, AIDS, ME, CV) & configurable 4-year BE batch cutoff
 *   - Mandatory unique USN, password hashing, session fixation defense, CSRF rotation
 *   - Initial welcome coins granted ONCE per student account
 *   - Legacy non-Cambridge accounts remain blocked from protected modules until updated
 *     to an eligible Cambridge email (without granting duplicate initial coins)
 */
class AuthService
{
    private Database $db;
    private UserRepositoryInterface $users;
    private CoinService $coinService;
    private CoinTransactionRepository $coinLedger;
    private string $sessionStudentIdKey;
    private bool $lastCheckExpired = false;

    public function __construct(
        ?Database $db = null,
        ?UserRepositoryInterface $users = null,
        ?CoinService $coinService = null,
        ?CoinTransactionRepository $coinLedger = null
    ) {
        $this->db = $db ?? Database::getInstance();
        $this->users = $users ?? new UserRepository($this->db);
        $this->coinService = $coinService ?? new CoinService($this->db);
        $this->coinLedger = $coinLedger ?? new CoinTransactionRepository($this->db);
        $this->sessionStudentIdKey = (string) campusrent_config('session_student_id_key', 'student_id');
    }

    public function getInitialCoinBalance(): int
    {
        return $this->coinService->getInitialCoinBalance();
    }

    public function didLastSessionExpire(): bool
    {
        return $this->lastCheckExpired;
    }

    /**
     * Registers an eligible Cambridge Institute of Technology student account directly,
     * credits initial welcome coins once inside the same transaction, and signs them in.
     */
    public function register(
        string $name,
        string $email,
        string $usn,
        string $password,
        string $confirmPassword
    ): Student {
        $cleanName = Validator::cleanString($name);
        $cleanUsn = Validator::normalizeUsn($usn);

        $errors = [];

        if ($cleanName === '') {
            $errors['name'] = 'Full name is required.';
        } elseif (mb_strlen($cleanName) < 2) {
            $errors['name'] = 'Full name must be at least 2 characters.';
        } elseif (mb_strlen($cleanName) > 100) {
            $errors['name'] = 'Full name must be 100 characters or fewer.';
        }

        $emailCheck = Validator::validateCambridgeStudentEmail($email);
        if (!$emailCheck['ok']) {
            $errors['email'] = (string) $emailCheck['error'];
        }

        if ($cleanUsn === '') {
            $errors['usn'] = 'USN is required.';
        } elseif (!Validator::isValidUsn($cleanUsn)) {
            $errors['usn'] = 'USN must be 5 to 20 letters or digits (e.g. 1CD24CS185).';
        }

        if ($password === '') {
            $errors['password'] = 'Password is required.';
        } elseif (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters long.';
        } elseif (strlen($password) > 72) {
            $errors['password'] = 'Password must be 72 characters or fewer.';
        }

        if ($confirmPassword === '') {
            $errors['confirm_password'] = 'Please confirm your password.';
        } elseif (!hash_equals($password, $confirmPassword)) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        if ($errors !== []) {
            throw new ValidationException('Please correct the highlighted registration fields.', $errors);
        }

        $cleanEmail = (string) $emailCheck['email'];

        if ($this->users->findByEmail($cleanEmail) !== null) {
            throw new DuplicateAccountException('An account with this Cambridge email address already exists.');
        }

        if ($this->users->findByUsn($cleanUsn) !== null) {
            throw new DuplicateAccountException('An account with this USN already exists.');
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $newStudent = new Student(
            id: null,
            name: $cleanName,
            email: $cleanEmail,
            usn: $cleanUsn,
            passwordHash: $passwordHash,
            coinBalance: 0,
            createdAt: null,
            branch: (string) $emailCheck['branch'],
            admissionYear: (int) $emailCheck['admission_year'],
            expectedGraduationYear: (int) $emailCheck['expected_graduation_year'],
            isVerified: true,
            verifiedAt: null
        );

        try {
            $student = $this->db->transaction(function () use ($newStudent): Student {
                $saved = $this->users->save($newStudent);
                $studentId = $saved->getId();
                if ($studentId === null || $studentId <= 0) {
                    throw new DataAccessException('Failed to create student account.');
                }

                if ($this->users instanceof UserRepository) {
                    $this->users->markEmailVerified($studentId);
                }

                // Sole authority for crediting initial coins (uses nested SAVEPOINT safely)
                if (!$this->coinLedger->hasSignupGrant($studentId)) {
                    $this->coinService->grantInitialCoins($studentId);
                }

                return $this->users->findById($studentId) ?? $saved;
            });
        } catch (PDOException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $driverMessage = (string) ($e->errorInfo[2] ?? $e->getMessage());

            error_log('[CampusRent AuthService] Registration DB error: ' . $driverMessage);

            if ($sqlState === '23000') {
                if (stripos($driverMessage, 'usn') !== false) {
                    throw new DuplicateAccountException('An account with this USN already exists.', 0, $e);
                }
                if (stripos($driverMessage, 'email') !== false) {
                    throw new DuplicateAccountException('An account with this email address already exists.', 0, $e);
                }
                throw new DuplicateAccountException('An account with these details already exists.', 0, $e);
            }

            throw new DataAccessException('Unable to register your account right now. Please try again.', 0, $e);
        }

        $this->establishSession((int) $student->getId());
        return $student;
    }

    /**
     * Allows an existing legacy non-Cambridge account to update its email to an
     * eligible @cambridge.edu.in address and gain access without duplicate initial coins.
     */
    public function updateInstitutionalEmail(int $studentId, string $newEmail): Student
    {
        $student = $this->users->findById($studentId);
        if ($student === null) {
            throw new UnauthorizedException('Student account not found.');
        }

        $emailCheck = Validator::validateCambridgeStudentEmail($newEmail);
        if (!$emailCheck['ok']) {
            throw new ValidationException((string) $emailCheck['error'], ['email' => (string) $emailCheck['error']]);
        }

        $cleanEmail = (string) $emailCheck['email'];
        $existing = $this->users->findByEmail($cleanEmail);
        if ($existing !== null && $existing->getId() !== $studentId) {
            throw new DuplicateAccountException('That Cambridge email address is already linked to another account.');
        }

        if (!$this->users instanceof UserRepository) {
            throw new DataAccessException('UserRepository is required to update institutional email.');
        }

        return $this->db->transaction(function () use ($studentId, $student, $cleanEmail, $emailCheck): Student {
            $this->users->updateInstitutionalEmail(
                $studentId,
                $cleanEmail,
                (string) $emailCheck['branch'],
                (int) $emailCheck['admission_year'],
                (int) $emailCheck['expected_graduation_year']
            );
            $this->users->markEmailVerified($studentId);

            // Grant initial welcome coins ONLY ONCE — never duplicate for existing accounts
            if (!$this->coinLedger->hasSignupGrant($studentId)) {
                $this->coinService->grantInitialCoins($studentId);
            }

            return $this->users->findById($studentId) ?? $student;
        });
    }

    /**
     * Authenticates a student by email and password and creates a fresh session.
     * Existing legacy accounts may sign in to update their email to @cambridge.edu.in.
     */
    public function login(string $email, string $password): Student
    {
        $cleanEmail = Validator::normalizeEmail($email);
        $errors = [];

        if ($cleanEmail === '') {
            $errors['email'] = 'Email address is required.';
        } elseif (!Validator::isValidEmail($cleanEmail)) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }

        if ($errors !== []) {
            throw new ValidationException('Please enter your email address and password.', $errors);
        }

        $student = $this->users->findByEmail($cleanEmail);
        if ($student === null || !$student->verifyPassword($password)) {
            throw new InvalidCredentialsException('Invalid email or password.');
        }

        $studentId = $student->getId();
        if ($studentId === null || $studentId <= 0) {
            throw new DataAccessException('Unable to initialize student session.');
        }

        $this->establishSession($studentId);
        return $student;
    }

    public function logout(): void
    {
        Session::destroy();
        $this->lastCheckExpired = false;
    }

    public function currentStudent(): ?Student
    {
        $this->lastCheckExpired = false;
        Session::start();

        if (Session::consumeExpiredFlag()) {
            $this->lastCheckExpired = true;
            return null;
        }

        $rawId = Session::get($this->sessionStudentIdKey);
        if (!is_numeric($rawId) || (int) $rawId <= 0) {
            return null;
        }

        $student = $this->users->findById((int) $rawId);
        if ($student === null) {
            Session::destroy();
            return null;
        }

        return $student;
    }

    public function requireLogin(): Student
    {
        $student = $this->currentStudent();
        if ($student === null) {
            if ($this->lastCheckExpired) {
                throw new UnauthorizedException('Your session has expired. Please sign in again.');
            }
            throw new UnauthorizedException('Please sign in with your student account to continue.');
        }

        return $student;
    }

    /**
     * Enforces authentication, eligible Cambridge email, and graduation batch cutoff.
     */
    public function requireVerifiedStudent(): Student
    {
        $student = $this->requireLogin();

        if (!$student->isVerified()) {
            throw new InvalidStateException('Please update your account to an eligible Cambridge college email to continue.');
        }

        $emailCheck = Validator::validateCambridgeStudentEmail($student->getEmail());
        if (!$emailCheck['ok']) {
            throw new InvalidStateException((string) $emailCheck['error']);
        }

        if (!Validator::isGraduationYearEligible($student->getExpectedGraduationYear())) {
            throw new InvalidStateException('Your admission batch is no longer eligible to use CampusRent.');
        }

        return $student;
    }

    private function establishSession(int $studentId): void
    {
        Session::start();
        Session::consumeExpiredFlag();
        Session::regenerate();
        Session::set($this->sessionStudentIdKey, $studentId);
        Session::touch();
        CsrfGuard::rotate();
        $this->lastCheckExpired = false;
    }
}
