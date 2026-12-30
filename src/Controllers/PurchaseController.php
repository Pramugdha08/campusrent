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
use CampusRent\Exceptions\SelfBuyException;
use CampusRent\Exceptions\UnauthorizedException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Services\PurchaseService;
use CampusRent\Support\Session;

/**
 * PurchaseController — M6 Purchase Presentation Boundary.
 * Delegates all business logic to PurchaseService. No SQL, no coin/handover logic.
 */
class PurchaseController extends BaseController
{
    private PurchaseService $purchaseService;

    public function __construct(?PurchaseService $purchaseService = null)
    {
        $this->purchaseService = $purchaseService ?? new PurchaseService();
    }

    public function handle(): void
    {
        $action = (string) ($_GET['action'] ?? $_POST['action'] ?? 'index');
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        try {
            match (true) {
                $action === 'buy' && $method === 'POST' => $this->buy(),
                $action === 'schedule_handover' && $method === 'POST' => $this->scheduleHandover(),
                $action === 'cancel' && $method === 'POST' => $this->cancel(),
                $action === 'confirm_handover' && $method === 'POST' => $this->confirmHandover(),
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

        $myPurchases = $this->purchaseService->getPurchasesForBuyer($studentId);
        $mySales = $this->purchaseService->getSalesForSeller($studentId);

        $this->render('purchases/index', [
            'pageTitle' => 'Purchases',
            'activeNav' => 'purchases',
            'studentId' => $studentId,
            'myPurchases' => $myPurchases,
            'mySales' => $mySales,
        ]);
    }

    public function show(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $purchaseId = (int) ($_GET['id'] ?? 0);

        if ($purchaseId <= 0) {
            throw new NotFoundException('Purchase not found.');
        }

        $details = $this->purchaseService->getPurchaseDetails($purchaseId, $studentId);

        $this->render('purchases/detail', [
            'pageTitle' => 'Purchase #' . (int) $details['purchase']->getId(),
            'activeNav' => 'purchases',
            'purchase' => $details['purchase'],
            'handover' => $details['handover'],
            'item' => $details['item'],
            'isBuyer' => $details['is_buyer'],
            'isSeller' => $details['is_seller'],
            'canViewCode' => $details['can_view_code'],
            'verifyError' => Session::pullFlash('verify_error'),
            'formErrors' => Session::pullFlash('form_errors', []),
        ]);
    }

    public function buy(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $itemId = (int) ($_POST['item_id'] ?? 0);

        try {
            $purchase = $this->purchaseService->buy($itemId, $studentId);
            Session::flash('success', 'Purchase confirmed and item reserved. Please schedule a campus handover.');
            $this->redirect(url('purchases.php?action=view&id=' . (int) $purchase->getId()));
        } catch (
            ValidationException
            | InsufficientCoinsException
            | SelfBuyException
            | ItemLockedException
            | ItemUnavailableException
            | InvalidStateException
            | DuplicateOperationException $e
        ) {
            Session::flash('error', $e->getMessage());
            $this->redirect(url('purchases.php'));
        }
    }

    public function scheduleHandover(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $purchaseId = (int) ($_POST['purchase_id'] ?? 0);
        if ($purchaseId <= 0) {
            throw new NotFoundException('Purchase not found.');
        }

        $location = (string) ($_POST['location'] ?? '');
        $date = (string) ($_POST['handover_date'] ?? '');
        $time = (string) ($_POST['handover_time'] ?? '');

        try {
            $this->purchaseService->scheduleHandover($purchaseId, $studentId, $location, $date, $time);
            Session::flash('success', 'Campus handover scheduled and 6-character code generated.');
        } catch (ValidationException $e) {
            Session::flash('form_errors', $e->getErrors());
            Session::flash('error', $e->getMessage());
        } catch (DuplicateOperationException | InvalidStateException $e) {
            Session::flash('error', $e->getMessage());
        }

        $this->redirect(url('purchases.php?action=view&id=' . $purchaseId));
    }

    public function cancel(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $purchaseId = (int) ($_POST['purchase_id'] ?? 0);
        if ($purchaseId <= 0) {
            throw new NotFoundException('Purchase not found.');
        }

        try {
            $this->purchaseService->cancelPurchase($purchaseId, $studentId);
            Session::flash('success', 'Purchase cancelled and coins refunded.');
        } catch (
            ValidationException
            | InsufficientCoinsException
            | InvalidStateException
            | DuplicateOperationException $e
        ) {
            Session::flash('error', $e->getMessage());
        }

        $this->redirect(url('purchases.php?action=view&id=' . $purchaseId));
    }

    public function confirmHandover(): void
    {
        $studentId = $this->requireVerifiedLogin();
        $this->verifyCsrf();

        $purchaseId = (int) ($_POST['purchase_id'] ?? 0);
        if ($purchaseId <= 0) {
            throw new NotFoundException('Purchase not found.');
        }

        $code = (string) ($_POST['code'] ?? '');

        try {
            $result = $this->purchaseService->confirmHandover($purchaseId, $studentId, $code);

            if ($result['verified']) {
                Session::flash('success', 'Handover verified. The purchase is complete and the item is marked sold.');
            } else {
                Session::flash('verify_error', 'Incorrect handover code. Please double-check the 6-character code with the buyer and try again.');
            }
        } catch (ValidationException | InvalidStateException | DuplicateOperationException $e) {
            Session::flash('verify_error', $e->getMessage());
        }

        $this->redirect(url('purchases.php?action=view&id=' . $purchaseId));
    }
}
