<?php

declare(strict_types=1);

namespace CampusRent\Services;

use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Models\Notification;
use CampusRent\Models\Student;
use CampusRent\Repositories\NotificationRepository;
use CampusRent\Repositories\NotificationRepositoryInterface;
use CampusRent\Repositories\ProfileRepository;
use CampusRent\Repositories\UserRepository;
use CampusRent\Repositories\UserRepositoryInterface;
use PDOException;

/**
 * ProfileService — Member 1 (M2 Profile & Dashboard).
 *
 * Aggregates student details, current coin balance (always read through CoinService),
 * listed items, rental history, purchase history, and coin transaction history.
 *
 * Contains NO SQL, generates NO HTML, and NEVER modifies coin balances.
 */
class ProfileService
{
    private UserRepositoryInterface $users;
    private CoinService $coinService;
    private ProfileRepository $profileRepo;
    private NotificationRepositoryInterface $notifications;

    public function __construct(
        ?UserRepositoryInterface $users = null,
        ?CoinService $coinService = null,
        ?ProfileRepository $profileRepo = null,
        ?NotificationRepositoryInterface $notifications = null
    ) {
        $this->users = $users ?? new UserRepository();
        $this->coinService = $coinService ?? new CoinService();
        $this->profileRepo = $profileRepo ?? new ProfileRepository();
        $this->notifications = $notifications ?? new NotificationRepository();
    }

    /**
     * Returns the student's profile details, current coin balance, and summary stats.
     *
     * @return array{
     *     student: Student,
     *     coin_balance: int,
     *     stats: array{
     *         listings_count: int,
     *         available_listings_count: int,
     *         rentals_count: int,
     *         active_rentals_count: int,
     *         purchases_count: int,
     *         unread_notifications_count: int
     *     },
     *     unread_notifications: Notification[]
     * }
     */
    public function getProfile(int $studentId): array
    {
        try {
            $student = $this->assertStudentExists($studentId);
            $balance = $this->coinService->getBalance($studentId);
            $stats = $this->profileRepo->getProfileStats($studentId);
            $unreadNotifications = $this->notifications->findUnread($studentId);

            return [
                'student' => $student,
                'coin_balance' => $balance,
                'stats' => $stats,
                'unread_notifications' => $unreadNotifications,
            ];
        } catch (PDOException $e) {
            error_log('[CampusRent ProfileService] getProfile failed: ' . $e->getMessage());
            throw new DataAccessException('Unable to load student profile details.', 0, $e);
        }
    }

    /**
     * Returns all items listed by the given student.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMyListings(int $studentId): array
    {
        $this->assertStudentExists($studentId);
        try {
            return $this->profileRepo->findListingsByOwner($studentId);
        } catch (PDOException $e) {
            error_log('[CampusRent ProfileService] getMyListings failed: ' . $e->getMessage());
            throw new DataAccessException('Unable to load your listed items.', 0, $e);
        }
    }

    /**
     * Returns rental history where the student participated as renter or owner.
     * Secret handover codes are intentionally excluded.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRentalHistory(int $studentId): array
    {
        $this->assertStudentExists($studentId);
        try {
            return $this->profileRepo->findRentalsByStudent($studentId);
        } catch (PDOException $e) {
            error_log('[CampusRent ProfileService] getRentalHistory failed: ' . $e->getMessage());
            throw new DataAccessException('Unable to load your rental history.', 0, $e);
        }
    }

    /**
     * Returns purchase history where the student participated as buyer or seller.
     * Secret handover codes are intentionally excluded.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPurchaseHistory(int $studentId): array
    {
        $this->assertStudentExists($studentId);
        try {
            return $this->profileRepo->findPurchasesByStudent($studentId);
        } catch (PDOException $e) {
            error_log('[CampusRent ProfileService] getPurchaseHistory failed: ' . $e->getMessage());
            throw new DataAccessException('Unable to load your purchase history.', 0, $e);
        }
    }

    /**
     * Returns paginated coin history exclusively through Member 4's CoinService.
     *
     * @return array<string, mixed>
     */
    public function getCoinHistory(int $studentId, int $page = 1, ?int $pageSize = null): array
    {
        $this->assertStudentExists($studentId);
        return $this->coinService->getHistoryOverview($studentId, $page, $pageSize);
    }

    /**
     * Returns consolidated data for the student dashboard.
     *
     * @return array{
     *     profile: array<string, mixed>,
     *     recent_coin_history: array<string, mixed>
     * }
     */
    public function getDashboardData(int $studentId): array
    {
        return [
            'profile' => $this->getProfile($studentId),
            'recent_coin_history' => $this->coinService->getHistoryOverview($studentId, 1, 5),
        ];
    }

    private function assertStudentExists(int $studentId): Student
    {
        if ($studentId <= 0) {
            throw new NotFoundException('Student account not found.');
        }

        $student = $this->users->findById($studentId);
        if ($student === null) {
            throw new NotFoundException('Student account not found.');
        }

        return $student;
    }
}
