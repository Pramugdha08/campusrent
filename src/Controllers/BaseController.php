<?php

declare(strict_types=1);

namespace CampusRent\Controllers;

use CampusRent\Exceptions\CsrfException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\UnauthorizedException;
use CampusRent\Repositories\UserBalanceRepository;
use CampusRent\Support\CsrfGuard;
use CampusRent\Support\Session;
use CampusRent\Support\Validator;

/**
 * Shared BaseController aligned with Design Doc Section 3.10 (M10).
 * Controllers call services only — no SQL and no business logic.
 */
abstract class BaseController
{
    protected function currentStudentId(): ?int
    {
        $key = (string) campusrent_config('session_student_id_key', 'student_id');
        $id = Session::get($key);
        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    protected function requireLogin(): int
    {
        $studentId = $this->currentStudentId();
        if ($studentId === null) {
            throw new UnauthorizedException('Please sign in with your student account to access this page.');
        }
        return $studentId;
    }

    /**
     * Backend gate for all protected modules: requires authenticated session,
     * verified Cambridge college email, and eligible graduation batch.
     */
    protected function requireVerifiedLogin(): int
    {
        $studentId = $this->requireLogin();
        $student = (new UserBalanceRepository())->findById($studentId);

        if ($student === null) {
            Session::destroy();
            throw new UnauthorizedException('Your session is no longer valid. Please sign in again.');
        }

        if (!$student->isVerified()) {
            Session::flash(
                'error',
                'Please update your account email to an eligible Cambridge college email to continue.'
            );
            $this->redirect(url('update_email.php'));
        }

        $emailCheck = Validator::validateCambridgeStudentEmail($student->getEmail());
        if (!$emailCheck['ok']) {
            Session::flash('error', (string) $emailCheck['error']);
            $this->redirect(url('update_email.php'));
        }

        if (!Validator::isGraduationYearEligible($student->getExpectedGraduationYear())) {
            throw new InvalidStateException(
                'Your admission batch is no longer eligible based on our 4-year BE course policy.'
            );
        }

        return $studentId;
    }

    protected function verifyCsrf(): void
    {
        $token = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;
        if (!CsrfGuard::verify($token)) {
            throw new CsrfException('Your session security token is invalid or expired. Please refresh and try again.');
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function render(string $view, array $data = []): void
    {
        $studentId = $this->currentStudentId();
        $currentStudent = null;
        if ($studentId !== null) {
            $currentStudent = (new UserBalanceRepository())->findById($studentId);
        }

        $data['currentStudent'] = $currentStudent;
        $data['csrfToken'] = CsrfGuard::token();
        $data['flashSuccess'] = Session::pullFlash('success');
        $data['flashError'] = Session::pullFlash('error');

        extract($data, EXTR_SKIP);

        $viewFile = CAMPUSRENT_ROOT . '/public/views/' . ltrim($view, '/') . '.php';
        require CAMPUSRENT_ROOT . '/public/views/layouts/header.php';
        require $viewFile;
        require CAMPUSRENT_ROOT . '/public/views/layouts/footer.php';
    }

    protected function renderError(int $statusCode, string $title, string $message): void
    {
        http_response_code($statusCode);
        $this->render('errors/error', [
            'pageTitle' => $title,
            'activeNav' => '',
            'statusCode' => $statusCode,
            'errorTitle' => $title,
            'errorMessage' => $message,
        ]);
    }

    protected function redirect(string $path): never
    {
        header('Location: ' . $path);
        exit;
    }
}
