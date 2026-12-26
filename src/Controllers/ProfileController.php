<?php

declare(strict_types=1);

namespace CampusRent\Controllers;

use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\UnauthorizedException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Services\AuthService;
use CampusRent\Services\ProfileService;
use CampusRent\Support\Session;

/**
 * ProfileController — Member 1 (M2 Profile & Dashboard Presentation Boundary).
 *
 * Protected controller: redirects unauthenticated or expired sessions to login.php.
 * Read-only profile: intentionally does NOT implement profile editing or balance updates.
 * No SQL and no HTML generation.
 */
class ProfileController extends BaseController
{
    private AuthService $authService;
    private ProfileService $profileService;

    public function __construct(
        ?AuthService $authService = null,
        ?ProfileService $profileService = null
    ) {
        $this->authService = $authService ?? new AuthService();
        $this->profileService = $profileService ?? new ProfileService();
    }

    public function dashboard(): void
    {
        try {
            $student = $this->authService->requireLogin();
            $data = $this->profileService->getDashboardData((int) $student->getId());

            $this->render('auth/dashboard', [
                'pageTitle' => 'Student Dashboard',
                'activeNav' => 'dashboard',
                'profile' => $data['profile'],
                'recentCoinHistory' => $data['recent_coin_history'],
            ]);
        } catch (UnauthorizedException $e) {
            $this->redirectUnauthenticated('dashboard.php', $e->getMessage());
        } catch (NotFoundException $e) {
            $this->authService->logout();
            $this->redirectUnauthenticated('dashboard.php', 'Your account could not be found. Please sign in again.');
        } catch (DataAccessException $e) {
            $this->renderError(500, 'Service unavailable', $e->getMessage());
        }
    }

    public function show(): void
    {
        try {
            $student = $this->authService->requireLogin();
            $studentId = (int) $student->getId();
            $coinPage = max(1, (int) ($_GET['coin_page'] ?? 1));

            $profile = $this->profileService->getProfile($studentId);
            $listings = $this->profileService->getMyListings($studentId);
            $rentals = $this->profileService->getRentalHistory($studentId);
            $purchases = $this->profileService->getPurchaseHistory($studentId);
            $coinHistory = $this->profileService->getCoinHistory($studentId, $coinPage, 10);

            $this->render('profile/index', [
                'pageTitle' => 'My Profile',
                'activeNav' => 'profile',
                'profile' => $profile,
                'listings' => $listings,
                'rentals' => $rentals,
                'purchases' => $purchases,
                'coinHistory' => $coinHistory,
            ]);
        } catch (UnauthorizedException $e) {
            $this->redirectUnauthenticated('profile.php', $e->getMessage());
        } catch (ValidationException $e) {
            $this->renderError(400, 'Invalid request', $e->getMessage());
        } catch (NotFoundException $e) {
            $this->authService->logout();
            $this->redirectUnauthenticated('profile.php', 'Your account could not be found. Please sign in again.');
        } catch (DataAccessException $e) {
            $this->renderError(500, 'Service unavailable', $e->getMessage());
        }
    }

    private function redirectUnauthenticated(string $returnPath, string $message): never
    {
        $expired = $this->authService->didLastSessionExpire();
        if (!$expired) {
            Session::flash('error', $message);
        }

        $query = ['next' => $returnPath];
        if ($expired) {
            $query['expired'] = '1';
        }

        $this->redirect(url('login.php?' . http_build_query($query)));
    }
}
