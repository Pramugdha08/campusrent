<?php

declare(strict_types=1);

namespace CampusRent\Controllers;

use CampusRent\Exceptions\CsrfException;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\DuplicateOperationException;
use CampusRent\Exceptions\InsufficientCoinsException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\ItemLockedException;
use CampusRent\Exceptions\ItemUnavailableException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\NotOwnerException;
use CampusRent\Exceptions\OverlapException;
use CampusRent\Exceptions\SelfRentException;
use CampusRent\Exceptions\UnauthorizedException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Services\RentalService;
use CampusRent\Support\Session;

/**
 * RentalController — M5 Rental Presentation Boundary.
 * Delegates all business logic to RentalService. No SQL, no coin/handover logic.
 */
class RentalController extends BaseController
{
    private RentalService $rentalService;

    public function __construct(?RentalService $rentalService = null)
    {
        $this->rentalService = $rentalService ?? new RentalService();
    }

    public function handle(): void
    {
        $action = (string) ($_GET['action'] ?? $_POST['action'] ?? 'index');
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        try {
            match (true) {
                $action === 'create' && $method === 'POST' => $this->store(),
                $action === 'create' => $this->showCreateForm(),
                $action === 'accept' && $method === 'POST' => $this->accept(),
                $action === 'reject' && $method === 'POST' => $this->reject(),
                $action === 'schedule_handover' && $method === 'POST' => $this->scheduleHandover(),
                $action === 'cancel' && $method === 'POST' => $this->cancel(),
                $action === 'confirm_handover' && $method === 'POST' => $this->confirmHandover(),
                $action === 'mark_returned' && $method === 'POST' => $this->markReturned(),
                $action === 'confirm_return' && $method === 'POST' => $this->confirmReturn(),
                $action === 'view' => $this->show(),
                default => $this->index(),
            };
        } catch (UnauthorizedException $e) {
            $this->renderError(401, 'Sign in required', $e->getMessage());
        } catch (InvalidStateException $e) {
            $this->renderError(403, 'Account not eligible', $e->getMessage());
        } catch (NotOwnerException $e) {
            $this->renderError(403, 'Access denied', $e->getMessage());
        } catch (NotFoundException $e) {
            $this->renderError(404, 'Not found', $e->getMessage());
        } catch (CsrfException $e) {
            $this->renderError(419, 'Security check failed', $e->getMessage());
        } catch (DataAccessException $e) {
            $this->renderError(500, 'Service unavailable', $e->getMessage());
        }
    }

    public function index(): void
    {
        $studentId = $this->requireVerifiedLogin();

        $myRentals = $this->rentalService->getRentalsForRenter($studentId);
        $incomingRequests = $this->rentalService->getRequestsForOwner($studentId);

        $this->render('rentals/index', [
            'pageTitle' => 'Rentals',
            'activeNav' => 'rentals',
            'studentId' => $studentId,
            'myRentals' => $myRentals,
            'incomingRequests' => $incomingRequests,
        ]);
    }

    /**
     * @param array<string, mixed> $old
     * @param array<string, string> $errors
     */
    public function showCreateForm(array $old = [], array $errors = [], ?string $formError = null): void
    {
        $this->requireVerifiedLogin();

        if ($old === [] && isset($_GET['item_id'])) {
            $old['item_id'] = (int) $_GET['item_id'];
        }

        $this->render('rentals/create', [
            'pageTitle' => 'Request Rental',
            'activeNav' => 'rentals',
            'old' => $old,
            'errors' => $errors,
            'formError' => $formError,
        ]);
    }

    public function store(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $itemId = (int) ($_POST['item_id'] ?? 0);
        $startDate = (string) ($_POST['start_date'] ?? '');
        $returnDate = (string) ($_POST['return_date'] ?? '');

        $old = [
            'item_id' => $itemId,
            'start_date' => $startDate,
            'return_date' => $returnDate,
        ];

        try {
            $request = $this->rentalService->createRequest($itemId, $studentId, $startDate, $returnDate);
            Session::flash('success', 'Rental request submitted. Waiting for the owner to respond.');
            $this->redirect(url('rentals.php?action=view&id=' . (int) $request->getId()));
        } catch (ValidationException $e) {
            $this->showCreateForm($old, $e->getErrors(), $e->getMessage());
        } catch (
            InsufficientCoinsException
            | OverlapException
            | SelfRentException
            | ItemLockedException
            | ItemUnavailableException
            | InvalidStateException
            | DuplicateOperationException $e
        ) {
            $this->showCreateForm($old, [], $e->getMessage());
        }
    }

    public function show(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $requestId = (int) ($_GET['id'] ?? 0);

        if ($requestId <= 0) {
            throw new NotFoundException('Rental request not found.');
        }

        $details = $this->rentalService->getRentalDetails($requestId, $studentId);

        $this->render('rentals/detail', [
            'pageTitle' => 'Rental #' . (int) $details['request']->getId(),
            'activeNav' => 'rentals',
            'request' => $details['request'],
            'rental' => $details['rental'],
            'handover' => $details['handover'],
            'item' => $details['item'],
            'isRenter' => $details['is_renter'],
            'isOwner' => $details['is_owner'],
            'canViewCode' => $details['can_view_code'],
            'returnPending' => $details['return_pending'],
            'verifyError' => Session::pullFlash('verify_error'),
            'formErrors' => Session::pullFlash('form_errors', []),
        ]);
    }

    public function accept(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $requestId = (int) ($_POST['request_id'] ?? 0);
        if ($requestId <= 0) {
            throw new NotFoundException('Rental request not found.');
        }

        $location = isset($_POST['location']) ? (string) $_POST['location'] : null;
        $handoverDate = isset($_POST['handover_date']) ? (string) $_POST['handover_date'] : null;
        $handoverTime = isset($_POST['handover_time']) ? (string) $_POST['handover_time'] : null;

        try {
            $result = $this->rentalService->acceptRequest(
                $requestId,
                $studentId,
                $location,
                $handoverDate,
                $handoverTime
            );

            $message = $result['handover'] !== null
                ? 'Rental request accepted, coins placed on hold, and campus handover scheduled.'
                : 'Rental request accepted and coins placed on hold. You can now schedule a campus handover.';

            Session::flash('success', $message);
        } catch (ValidationException $e) {
            Session::flash('form_errors', $e->getErrors());
            Session::flash('error', $e->getMessage());
        } catch (
            InsufficientCoinsException
            | OverlapException
            | ItemLockedException
            | InvalidStateException
            | DuplicateOperationException $e
        ) {
            Session::flash('error', $e->getMessage());
        }

        $this->redirect(url('rentals.php?action=view&id=' . $requestId));
    }

    public function reject(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $requestId = (int) ($_POST['request_id'] ?? 0);
        if ($requestId <= 0) {
            throw new NotFoundException('Rental request not found.');
        }

        try {
            $this->rentalService->rejectRequest($requestId, $studentId);
            Session::flash('success', 'Rental request rejected.');
        } catch (ValidationException | InvalidStateException $e) {
            Session::flash('error', $e->getMessage());
        }

        $this->redirect(url('rentals.php?action=view&id=' . $requestId));
    }

    public function scheduleHandover(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $requestId = (int) ($_POST['request_id'] ?? 0);
        if ($requestId <= 0) {
            throw new NotFoundException('Rental request not found.');
        }

        $location = (string) ($_POST['location'] ?? '');
        $date = (string) ($_POST['handover_date'] ?? '');
        $time = (string) ($_POST['handover_time'] ?? '');

        try {
            $this->rentalService->scheduleHandover($requestId, $studentId, $location, $date, $time);
            Session::flash('success', 'Campus handover scheduled and 6-character code generated.');
        } catch (ValidationException $e) {
            Session::flash('form_errors', $e->getErrors());
            Session::flash('error', $e->getMessage());
        } catch (DuplicateOperationException | InvalidStateException $e) {
            Session::flash('error', $e->getMessage());
        }

        $this->redirect(url('rentals.php?action=view&id=' . $requestId));
    }

    public function cancel(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $requestId = (int) ($_POST['request_id'] ?? 0);
        if ($requestId <= 0) {
            throw new NotFoundException('Rental request not found.');
        }

        try {
            $this->rentalService->cancelRequest($requestId, $studentId);
            Session::flash('success', 'Rental request cancelled.');
        } catch (ValidationException | InvalidStateException | DuplicateOperationException | InsufficientCoinsException $e) {
            Session::flash('error', $e->getMessage());
        }

        $this->redirect(url('rentals.php?action=view&id=' . $requestId));
    }

    public function confirmHandover(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $requestId = (int) ($_POST['request_id'] ?? 0);
        if ($requestId <= 0) {
            throw new NotFoundException('Rental request not found.');
        }

        $code = (string) ($_POST['code'] ?? '');

        try {
            $result = $this->rentalService->confirmHandover($requestId, $studentId, $code);

            if ($result['verified']) {
                Session::flash('success', 'Handover verified. The rental is now active.');
            } else {
                Session::flash('verify_error', 'Incorrect handover code. Please double-check the 6-character code with the renter and try again.');
            }
        } catch (ValidationException | InvalidStateException | DuplicateOperationException $e) {
            Session::flash('verify_error', $e->getMessage());
        }

        $this->redirect(url('rentals.php?action=view&id=' . $requestId));
    }

    public function markReturned(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $requestId = (int) ($_POST['request_id'] ?? 0);
        if ($requestId <= 0) {
            throw new NotFoundException('Rental request not found.');
        }

        try {
            $this->rentalService->markReturned($requestId, $studentId);
            Session::flash('success', 'Return marked as submitted. Waiting for the owner to confirm receipt.');
        } catch (ValidationException | InvalidStateException $e) {
            Session::flash('error', $e->getMessage());
        }

        $this->redirect(url('rentals.php?action=view&id=' . $requestId));
    }

    public function confirmReturn(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $requestId = (int) ($_POST['request_id'] ?? 0);
        if ($requestId <= 0) {
            throw new NotFoundException('Rental request not found.');
        }

        try {
            $this->rentalService->confirmReturn($requestId, $studentId);
            Session::flash('success', 'Return confirmed. Held coins have been released and the item is available again.');
        } catch (ValidationException | InvalidStateException | DuplicateOperationException $e) {
            Session::flash('error', $e->getMessage());
        }

        $this->redirect(url('rentals.php?action=view&id=' . $requestId));
    }
}
