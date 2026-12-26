<?php

declare(strict_types=1);

namespace CampusRent\Services;

use CampusRent\Database\Database;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\DuplicateAccountException;
use CampusRent\Exceptions\InvalidCredentialsException;
use CampusRent\Exceptions\UnauthorizedException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\Student;
use CampusRent\Repositories\UserRepository;
use CampusRent\Repositories\UserRepositoryInterface;
use CampusRent\Support\CsrfGuard;
use CampusRent\Support\Session;
use CampusRent\Support\Validator;
use PDOException;

/**
 * AuthService — Member 1 (M1 Authentication).
 *
 * Responsibilities:
 *   - register()        Validate, check duplicate email/USN, hash password, save student,
 *                       and grant initial coins via CoinService inside one DB transaction.
 *   - login()           Validate credentials with password_verify(), regenerate session ID,
 *                       initialize session expiry tracking, and rotate CSRF token.
 *   - logout()          Clear session data and destroy the session cookie.
 *   - currentStudent()  Return the authenticated Student or null (enforcing idle timeout).
 *   - requireLogin()    Return the authenticated Student or throw UnauthorizedException.
 *
 * Contains NO SQL and generates NO HTML.
 */
class AuthService
{
    private Database $db;
    private UserRepositoryInterface $users;
    private CoinService $coinService;
    private string $sessionStudentIdKey;
    private bool $lastCheckExpired = false;

    public function __construct(
        ?Database $db = null,
        ?UserRepositoryInterface $users = null,
        ?CoinService $coinService = null
    ) {
        $this->db = $db ?? Database::getInstance();
        $this->users = $users ?? new UserRepository($this->db);
        $this->coinService = $coinService ?? new CoinService($this->db);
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
     * Registers a new student account and atomically grants initial coins via CoinService.
     */
    public function register(
        string $name,
        string $email,
        string $usn,
        string $password,
        string $confirmPassword
    ): Student {
        $cleanName = Validator::cleanString($name);
        $cleanEmail = Validator::normalizeEmail($email);
        $cleanUsn = Validator::normalizeUsn($usn);

        $errors = [];

        if ($cleanName === '') {
            $errors['name'] = 'Full name is required.';
        } elseif (mb_strlen($cleanName) < 2) {
            $errors['name'] = 'Full name must be at least 2 characters.';
        } elseif (mb_strlen($cleanName) > 100) {
            $errors['name'] = 'Full name must be 100 characters or fewer.';
        }

        if ($cleanEmail === '') {
            $errors['email'] = 'Email address is required.';
        } elseif (!Validator::isValidEmail($cleanEmail)) {
            $errors['email'] = 'Please enter a valid email address.';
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

        if ($this->users->findByEmail($cleanEmail) !== null) {
            throw new DuplicateAccountException('An account with this email address already exists.');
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
            coinBalance: 0
        );

        try {
            return $this->db->transaction(function () use ($newStudent): Student {
                $saved = $this->users->save($newStudent);
                $studentId = $saved->getId();
                if ($studentId === null || $studentId <= 0) {
                    throw new DataAccessException('Failed to create student account.');
                }

                // Sole authority for crediting initial coins (uses nested SAVEPOINT safely)
                $this->coinService->grantInitialCoins($studentId);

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
    }

    /**
     * Authenticates a student by email and password and creates a fresh session.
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

        // Defend against session fixation by regenerating the session ID on login
        Session::start();
        Session::consumeExpiredFlag();
        Session::regenerate();
        Session::set($this->sessionStudentIdKey, $studentId);
        Session::touch();
        CsrfGuard::rotate();

        $this->lastCheckExpired = false;

        return $student;
    }

    /**
     * Logs out the current student and clears all session state.
     */
    public function logout(): void
    {
        Session::destroy();
        $this->lastCheckExpired = false;
    }

    /**
     * Returns the currently authenticated Student or null if signed out / expired.
     */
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

    /**
     * Ensures the request has a valid authenticated session.
     * Throws UnauthorizedException when signed out or after session expiry.
     */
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
}
