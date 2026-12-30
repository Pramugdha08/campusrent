<?php

declare(strict_types=1);

namespace CampusRent\Controllers;

use CampusRent\Enums\RefType;
use CampusRent\Exceptions\CsrfException;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\DuplicateOperationException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\NotOwnerException;
use CampusRent\Exceptions\UnauthorizedException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Services\HandoverService;
use CampusRent\Services\RentalService;
use CampusRent\Services\PurchaseService;
use CampusRent\Support\Session;

/**
 * HandoverController — M8 Campus Handover Presentation Boundary.
 *
 * HandoverService handles handover records, codes and authorization.
 * RentalService and PurchaseService handle their respective transaction
 * lifecycle operations, including scheduling and verification.
 */
class HandoverController extends BaseController
{
    private HandoverService $handoverService;
    private RentalService $rentalService;
    private PurchaseService $purchaseService;

    public function __construct(
        ?HandoverService $handoverService = null,
        ?RentalService $rentalService = null,
        ?PurchaseService $purchaseService = null
    ) {
        $this->handoverService = $handoverService ?? new HandoverService();
        $this->rentalService = $rentalService ?? new RentalService();
        $this->purchaseService = $purchaseService ?? new PurchaseService();
    }

    public function handle(): void
    {
        $action = (string) ($_GET['action'] ?? $_POST['action'] ?? 'index');
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        try {
            match (true) {
                $action === 'create' && $method === 'POST' => $this->store(),
                $action === 'create' => $this->showCreateForm(),
                $action === 'verify' && $method === 'POST' => $this->verify(),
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

        $handovers = $this->handoverService->getHandoversForStudent($studentId);
        $eligible = $this->handoverService->getEligibleTransactions($studentId);

        $this->render('handover/index', [
            'pageTitle' => 'Campus Handovers',
            'activeNav' => 'handover',
            'studentId' => $studentId,
            'handovers' => $handovers,
            'eligibleCount' => count($eligible),
        ]);
    }

    public function showCreateForm(
        array $old = [],
        array $errors = [],
        ?string $formError = null
    ): void {
        $studentId = $this->requireVerifiedLogin();
        $eligible = $this->handoverService->getEligibleTransactions($studentId);

        if ($old === [] && isset($_GET['ref_type'], $_GET['ref_id'])) {
            $old['ref_key'] = trim((string) $_GET['ref_type'])
                . ':' . (int) $_GET['ref_id'];
        }

        $this->render('handover/create', [
            'pageTitle' => 'Schedule Handover',
            'activeNav' => 'handover',
            'eligible' => $eligible,
            'old' => $old,
            'errors' => $errors,
            'formError' => $formError,
        ]);
    }

    public function store(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $refKey = trim((string) ($_POST['ref_key'] ?? ''));
        $refType = trim((string) ($_POST['ref_type'] ?? ''));
        $refId = (int) ($_POST['ref_id'] ?? 0);

        if ($refKey !== '' && str_contains($refKey, ':')) {
            [$refType, $rawId] = explode(':', $refKey, 2);
            $refId = (int) $rawId;
        }

        $location = (string) ($_POST['location'] ?? '');
        $date = (string) ($_POST['handover_date'] ?? '');
        $time = (string) ($_POST['handover_time'] ?? '');

        $old = [
            'ref_key' => $refKey !== '' ? $refKey : ($refType . ':' . $refId),
            'location' => $location,
            'handover_date' => $date,
            'handover_time' => $time,
        ];

        try {
            $type = RefType::tryFrom(ucfirst(strtolower($refType)));

            if ($type === null) {
                throw new InvalidStateException('Invalid handover transaction type.');
            }

            if ($type === RefType::Rental) {
                $result = $this->rentalService->scheduleHandover(
                    $refId,
                    $studentId,
                    $location,
                    $date,
                    $time
                );
            } else {
                $result = $this->purchaseService->scheduleHandover(
                    $refId,
                    $studentId,
                    $location,
                    $date,
                    $time
                );
            }

            $handover = $result['handover'];

            Session::flash(
                'success',
                'Handover scheduled and unique 6-character code generated.'
            );

            $this->redirect(
                url('handover.php?action=view&id=' . (int) $handover->getId())
            );
        } catch (ValidationException $e) {
            $this->showCreateForm($old, $e->getErrors(), $e->getMessage());
        } catch (DuplicateOperationException | InvalidStateException $e) {
            $this->showCreateForm($old, [], $e->getMessage());
        }
    }

    public function show(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $handoverId = (int) ($_GET['id'] ?? 0);

        if ($handoverId <= 0 && isset($_GET['ref_type'], $_GET['ref_id'])) {
            $handover = $this->handoverService->getHandover(
                (string) $_GET['ref_type'],
                (int) $_GET['ref_id']
            );

            $handoverId = (int) $handover->getId();
        }

        if ($handoverId <= 0) {
            throw new NotFoundException('Handover record not found.');
        }

        $detail = $this->handoverService->getAuthorizedHandoverDetail(
            $handoverId,
            $studentId
        );

        $this->render('handover/detail', [
            'pageTitle' => 'Handover Details — '
                . $detail['handover']->getReferenceLabel(),
            'activeNav' => 'handover',
            'handover' => $detail['handover'],
            'context' => $detail['context'],
            'canViewCode' => $detail['can_view_code'],
            'canVerify' => $detail['can_verify'],
            'verifyError' => Session::pullFlash('verify_error'),
        ]);
    }

    public function verify(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $handoverId = (int) ($_POST['handover_id'] ?? 0);
        $submittedCode = (string) ($_POST['code'] ?? '');

        if ($handoverId <= 0) {
            throw new NotFoundException('Handover record not found.');
        }

        $detail = $this->handoverService->getAuthorizedHandoverDetail(
            $handoverId,
            $studentId
        );

        $handover = $detail['handover'];
        $refType = $handover->getRefType();
        $refId = $handover->getRefId();

        try {
            if ($refType === RefType::Rental) {
                $result = $this->rentalService->confirmHandover(
                    $refId,
                    $studentId,
                    $submittedCode
                );
            } else {
                $result = $this->purchaseService->confirmHandover(
                    $refId,
                    $studentId,
                    $submittedCode
                );
            }

            if ($result['verified']) {
                Session::flash(
                    'success',
                    'Handover code verified. The physical campus exchange is confirmed.'
                );
            } else {
                Session::flash(
                    'verify_error',
                    'Incorrect handover code. Please double-check the 6-character code with the other student and try again.'
                );
            }
        } catch (
            InvalidStateException
            | ValidationException
            | DuplicateOperationException $e
        ) {
            Session::flash('verify_error', $e->getMessage());
        }

        $this->redirect(
            url('handover.php?action=view&id=' . $handoverId)
        );
    }
}