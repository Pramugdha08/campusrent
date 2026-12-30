<?php

declare(strict_types=1);

namespace CampusRent\Controllers;

use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\UnauthorizedException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Services\CoinService;

/**
 * CoinController — M7 Coin History Presentation Boundary.
 * No SQL, no balance mutation, no HTML generation.
 */
class CoinController extends BaseController
{
    private CoinService $coinService;

    public function __construct(?CoinService $coinService = null)
    {
        $this->coinService = $coinService ?? new CoinService();
    }

    public function history(): void
    {
        try {
            $studentId = $this->requireVerifiedLogin();
            $page = max(1, (int) ($_GET['page'] ?? 1));

            $overview = $this->coinService->getHistoryOverview($studentId, $page);

            $this->render('coins/history', [
                'pageTitle' => 'Coin History',
                'activeNav' => 'coins',
                'overview' => $overview,
                'initialGrantAmount' => $this->coinService->getInitialCoinBalance(),
            ]);
        } catch (UnauthorizedException $e) {
            $this->renderError(401, 'Sign in required', $e->getMessage());
        } catch (InvalidStateException $e) {
            $this->renderError(403, 'Account not eligible', $e->getMessage());
        } catch (ValidationException $e) {
            $this->renderError(400, 'Invalid request', $e->getMessage());
        } catch (NotFoundException $e) {
            $this->renderError(404, 'Account not found', $e->getMessage());
        } catch (DataAccessException $e) {
            $this->renderError(500, 'Service unavailable', $e->getMessage());
        }
    }
}
