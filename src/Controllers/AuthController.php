<?php

declare(strict_types=1);

namespace CampusRent\Controllers;

use CampusRent\Exceptions\CsrfException;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\DuplicateAccountException;
use CampusRent\Exceptions\InvalidCredentialsException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\UnauthorizedException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Services\AuthService;
use CampusRent\Support\Session;
use CampusRent\Support\Validator;

/**
 * AuthController — Member 1 (M1 Authentication Presentation Boundary).
 *
 * Handles student registration, login, logout, and institutional email updates
 * for legacy accounts. No SQL, no password hashing logic, no HTML generation.
 */
class AuthController extends BaseController
{
    private AuthService $authService;

    public function __construct(?AuthService $authService = null)
    {
        $this->authService = $authService ?? new AuthService();
    }

    public function handleRegister(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        try {
            if ($method === 'POST') {
                $this->register();
                return;
            }
            $this->showRegister();
        } catch (CsrfException $e) {
            $this->renderError(419, 'Security check failed', $e->getMessage());
        } catch (DataAccessException $e) {
            $this->renderError(500, 'Service unavailable', $e->getMessage());
        }
    }

    public function handleLogin(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        try {
            if ($method === 'POST') {
                $this->login();
                return;
            }
            $this->showLogin();
        } catch (CsrfException $e) {
            $this->renderError(419, 'Security check failed', $e->getMessage());
        } catch (DataAccessException $e) {
            $this->renderError(500, 'Service unavailable', $e->getMessage());
        }
    }

    public function handleLogout(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method !== 'POST') {
            $target = $this->authService->currentStudent() !== null ? 'dashboard.php' : 'login.php';
            $this->redirect(url($target));
        }

        try {
            $this->verifyCsrf();
            $this->authService->logout();

            Session::start();
            Session::flash('success', 'You have been signed out safely.');
            $this->redirect(url('login.php'));
        } catch (CsrfException $e) {
            $this->renderError(419, 'Security check failed', $e->getMessage());
        }
    }

    public function handleUpdateEmail(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        try {
            if ($method === 'POST') {
                $this->updateEmail();
                return;
            }
            $this->showUpdateEmail();
        } catch (UnauthorizedException $e) {
            Session::flash('error', $e->getMessage());
            $this->redirect(url('login.php?next=update_email.php'));
        } catch (CsrfException $e) {
            $this->renderError(419, 'Security check failed', $e->getMessage());
        } catch (DataAccessException $e) {
            $this->showUpdateEmail([], $e->getMessage());
        }
    }

    /**
     * @param array<string, string> $old
     * @param array<string, string> $errors
     */
    public function showRegister(array $old = [], array $errors = [], ?string $formError = null): void
    {
        if ($this->authService->currentStudent() !== null) {
            $this->redirect(url('dashboard.php'));
        }

        $this->render('auth/register', [
            'pageTitle' => 'Create Student Account',
            'activeNav' => 'register',
            'hideSidebar' => true,
            'initialCoins' => $this->authService->getInitialCoinBalance(),
            'old' => $old,
            'errors' => $errors,
            'formError' => $formError,
        ]);
    }

    public function register(): void
    {
        $this->verifyCsrf();

        $name = (string) ($_POST['name'] ?? '');
        $email = (string) ($_POST['email'] ?? '');
        $usn = (string) ($_POST['usn'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        // Never repopulate password fields in the view
        $old = [
            'name' => trim($name),
            'email' => trim($email),
            'usn' => strtoupper(trim($usn)),
        ];

        try {
            $student = $this->authService->register($name, $email, $usn, $password, $confirmPassword);
            $welcomeCoins = $this->authService->getInitialCoinBalance();

            Session::flash(
                'success',
                sprintf(
                    'Welcome to CampusRent, %s! Your account is active and %d welcome coins have been credited.',
                    $student->getName(),
                    $welcomeCoins
                )
            );
            $this->redirect(url('dashboard.php'));
        } catch (ValidationException $e) {
            $this->showRegister($old, $e->getErrors(), $e->getMessage());
        } catch (DuplicateAccountException $e) {
            $fieldErrors = [];
            if (stripos($e->getMessage(), 'USN') !== false) {
                $fieldErrors['usn'] = $e->getMessage();
            } else {
                $fieldErrors['email'] = $e->getMessage();
            }
            $this->showRegister($old, $fieldErrors, $e->getMessage());
        }
    }

    /**
     * @param array<string, string> $errors
     */
    public function showUpdateEmail(array $errors = [], ?string $formError = null, ?string $emailInput = null): void
    {
        $student = $this->authService->requireLogin();
        $emailCheck = Validator::validateCambridgeStudentEmail($student->getEmail());

        if ($student->isVerified() && $emailCheck['ok']) {
            $this->redirect(url('dashboard.php'));
        }

        $this->render('auth/update_email', [
            'pageTitle' => 'Update College Email',
            'activeNav' => 'update_email',
            'hideSidebar' => true,
            'student' => $student,
            'emailIssue' => $emailCheck['error'],
            'emailInput' => $emailInput ?? '',
            'errors' => $errors,
            'formError' => $formError,
        ]);
    }

    public function updateEmail(): void
    {
        $this->verifyCsrf();
        $student = $this->authService->requireLogin();
        $newEmail = (string) ($_POST['email'] ?? '');

        try {
            $updated = $this->authService->updateInstitutionalEmail((int) $student->getId(), $newEmail);
            Session::flash(
                'success',
                sprintf('Your account email has been updated to %s.', $updated->getEmail())
            );
            $this->redirect(url('dashboard.php'));
        } catch (ValidationException $e) {
            $this->showUpdateEmail($e->getErrors(), $e->getMessage(), trim($newEmail));
        } catch (DuplicateAccountException $e) {
            $this->showUpdateEmail(['email' => $e->getMessage()], $e->getMessage(), trim($newEmail));
        } catch (InvalidStateException $e) {
            $this->showUpdateEmail([], $e->getMessage(), trim($newEmail));
        }
    }

    /**
     * @param array<string, string> $old
     * @param array<string, string> $errors
     */
    public function showLogin(array $old = [], array $errors = [], ?string $formError = null): void
    {
        if ($this->authService->currentStudent() !== null) {
            $this->redirect(url('dashboard.php'));
        }

        $next = Validator::sanitizeRedirectPath(
            isset($_GET['next']) ? (string) $_GET['next'] : ($old['next'] ?? null),
            'dashboard.php'
        );

        $expired = (isset($_GET['expired']) && $_GET['expired'] === '1')
            || $this->authService->didLastSessionExpire()
            || Session::consumeExpiredFlag();

        if ($formError === null && $expired) {
            $formError = 'Your session expired due to inactivity. Please sign in again.';
        }

        $this->render('auth/login', [
            'pageTitle' => 'Student Sign In',
            'activeNav' => 'login',
            'hideSidebar' => true,
            'next' => $next,
            'old' => $old,
            'errors' => $errors,
            'formError' => $formError,
        ]);
    }

    public function login(): void
    {
        $this->verifyCsrf();

        $email = (string) ($_POST['email'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $next = Validator::sanitizeRedirectPath(
            isset($_POST['next']) ? (string) $_POST['next'] : null,
            'dashboard.php'
        );

        $old = [
            'email' => trim($email),
            'next' => $next,
        ];

        try {
            $student = $this->authService->login($email, $password);
            $emailCheck = Validator::validateCambridgeStudentEmail($student->getEmail());

            if (!$student->isVerified() || !$emailCheck['ok']) {
                Session::flash('error', 'Please update your account email to an eligible Cambridge college email to continue.');
                $this->redirect(url('update_email.php'));
            }

            Session::flash('success', sprintf('Welcome back, %s.', $student->getName()));
            $this->redirect(url($next));
        } catch (ValidationException $e) {
            $this->showLogin($old, $e->getErrors(), $e->getMessage());
        } catch (InvalidCredentialsException $e) {
            $this->showLogin($old, [], $e->getMessage());
        }
    }
}
