<?php

declare(strict_types=1);

namespace CampusRent\Services;

use CampusRent\Database\Database;
use CampusRent\Enums\ItemStatus;
use CampusRent\Enums\RefType;
use CampusRent\Enums\RentalStatus;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\InsufficientCoinsException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\ItemLockedException;
use CampusRent\Exceptions\ItemUnavailableException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\NotOwnerException;
use CampusRent\Exceptions\OverlapException;
use CampusRent\Exceptions\SelfRentException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\Handover;
use CampusRent\Models\Item;
use CampusRent\Models\Rental;
use CampusRent\Models\RentalRequest;
use CampusRent\Repositories\ItemRepositoryInterface;
use CampusRent\Repositories\RentalRepository;
use DateTimeImmutable;

/**
 * RentalService — M5 Rental Module.
 *
 * Orchestrates the complete campus rental lifecycle:
 *   1. Submit rental request (Requested) — validates dates, item, overlap, coins
 *   2. Owner accepts (Accepted; optional atomic handover -> AwaitingHandover)
 *   3. Owner rejects (Rejected — no coin refund needed)
 *   4. Either participant schedules campus handover (Accepted -> AwaitingHandover)
 *   5. Renter/Owner cancels before pickup (Cancelled + coin refund if held)
 *   6. Owner verifies 6-character handover code (AwaitingHandover -> Rented)
 *   7. Renter marks item returned (returned_at set, return_confirmed stays 0)
 *   8. Owner confirms return (return_confirmed = 1, coins released, Item -> Available)
 *
 * Contains NO SQL. Delegates persistence to RentalRepository / ItemRepositoryInterface,
 * coin mutations to CoinService, and handover codes to HandoverService.
 */
class RentalService
{
    private Database $db;
    private RentalRepository $rentals;
    private ?ItemRepositoryInterface $items;
    private CoinService $coinService;
    private HandoverService $handoverService;

    public function __construct(
        ?Database $db = null,
        ?RentalRepository $rentals = null,
        ?ItemRepositoryInterface $items = null,
        ?CoinService $coinService = null,
        ?HandoverService $handoverService = null
    ) {
        $this->db = $db ?? Database::getInstance();
        $this->rentals = $rentals ?? new RentalRepository($this->db);
        $this->items = $items;
        $this->coinService = $coinService ?? new CoinService($this->db);
        $this->handoverService = $handoverService ?? new HandoverService($this->db);
    }

    /**
     * Submits a new rental request (status: Requested).
     * Performs a read-only coin balance pre-check; coins are NOT deducted until acceptance.
     */
    public function createRequest(
        int $itemId,
        int $renterId,
        string $startDate,
        string $returnDate
    ): RentalRequest {
        $this->assertPositiveId($itemId, 'Item ID');
        $this->assertPositiveId($renterId, 'Renter ID');

        $cleanStart = trim($startDate);
        $cleanReturn = trim($returnDate);
        [$startDt, $endDt] = $this->validateRentalDates($cleanStart, $cleanReturn);

        // Inclusive day count: May 10 -> May 10 = 1 day, May 10 -> May 12 = 3 days
        $days = (int) $startDt->diff($endDt)->days + 1;

        return $this->db->transaction(function () use ($itemId, $renterId, $cleanStart, $cleanReturn, $days): RentalRequest {
            // Lock items row FIRST so subsequent item and overlap reads are fresh
            $lockedItemStatus = $this->rentals->lockItemStatus($itemId);
            if ($lockedItemStatus === null) {
                throw new NotFoundException('Item not found.');
            }

            $item = $this->requireItem($itemId);

            if ($item->isOwnedBy($renterId)) {
                throw new SelfRentException('You cannot rent your own item.');
            }

            if (!$item->allowsRent()) {
                throw new ItemUnavailableException('This item is not listed for rent.');
            }

            if ($lockedItemStatus !== ItemStatus::Available) {
                throw new ItemLockedException('This item is currently unavailable for rental.');
            }

            $cost = $days * $item->getRentPricePerDay();
            if ($cost <= 0) {
                throw new ValidationException('Calculated rental cost must be a positive number of coins.');
            }

            $overlaps = $this->rentals->findOverlappingForUpdate($itemId, $cleanStart, $cleanReturn);
            if ($overlaps !== []) {
                throw new OverlapException('This item is already booked for overlapping dates.');
            }

            if (!$this->coinService->hasSufficient($renterId, $cost)) {
                $balance = $this->coinService->getBalance($renterId);
                throw new InsufficientCoinsException(
                    sprintf('Insufficient coins for this rental. Required: %d, Available: %d.', $cost, $balance)
                );
            }

            $request = new RentalRequest(
                id: null,
                itemId: $itemId,
                renterId: $renterId,
                ownerId: $item->getOwnerId(),
                startDate: $cleanStart,
                returnDate: $cleanReturn,
                days: $days,
                cost: $cost,
                status: RentalStatus::Requested
            );

            return $this->rentals->save($request);
        });
    }

    /**
     * Owner accepts a pending rental request, placing coins on hold and reserving the item.
     *
     * Handover details are all-or-nothing: provide none (stays Accepted) or all three
     * (atomically schedules handover and moves to AwaitingHandover).
     *
     * @return array{request: RentalRequest, rental: Rental, handover: ?Handover}
     */
    public function acceptRequest(
        int $requestId,
        int $ownerId,
        ?string $location = null,
        ?string $handoverDate = null,
        ?string $handoverTime = null
    ): array {
        $this->assertPositiveId($requestId, 'Rental request ID');
        $this->assertPositiveId($ownerId, 'Owner ID');

        $handoverInput = $this->normalizeOptionalHandoverInput($location, $handoverDate, $handoverTime);

        return $this->db->transaction(function () use ($requestId, $ownerId, $handoverInput): array {
            // Plain lookup only to learn item_id; acquire item lock BEFORE locking rental_requests
            $initial = $this->rentals->findById($requestId);
            if ($initial === null) {
                throw new NotFoundException('Rental request not found.');
            }

            $itemId = $initial->getItemId();
            $lockedItemStatus = $this->rentals->lockItemStatus($itemId);
            if ($lockedItemStatus === null) {
                throw new NotFoundException('Item not found.');
            }

            $req = $this->rentals->findByIdForUpdate($requestId);
            if ($req === null) {
                throw new NotFoundException('Rental request not found.');
            }

            if ($req->getItemId() !== $itemId) {
                throw new InvalidStateException('Rental request item changed unexpectedly. Please retry.');
            }

            if ($req->getOwnerId() !== $ownerId) {
                throw new NotOwnerException('Only the item owner can accept this rental request.');
            }

            if ($req->getStatus() !== RentalStatus::Requested) {
                throw new InvalidStateException(
                    sprintf('Cannot accept a rental request in %s status.', $req->getStatus()->value)
                );
            }

            if ($lockedItemStatus !== ItemStatus::Available) {
                throw new ItemLockedException('This item is no longer available for rental.');
            }

            $overlaps = $this->rentals->findOverlappingForUpdate(
                $itemId,
                $req->getStartDate(),
                $req->getReturnDate()
            );
            if ($overlaps !== []) {
                throw new OverlapException('This item already has a conflicting accepted or active rental for those dates.');
            }

            // Place renter coins in escrow (throws InsufficientCoinsException / DuplicateOperationException on error)
            $this->coinService->hold(
                $req->getRenterId(),
                $req->getCost(),
                RefType::Rental,
                (int) $req->getId()
            );

            // Reserve item and transition request Requested -> Accepted
            $this->requireItemRepository()->updateStatus($itemId, ItemStatus::Reserved);
            $req->accept();
            $this->rentals->updateStatus((int) $req->getId(), $req->getStatus());

            // Create companion physical rental record
            $rental = $this->rentals->saveRental(new Rental(
                id: null,
                requestId: (int) $req->getId()
            ));

            $handover = null;
            if ($handoverInput !== null) {
                $handover = $this->handoverService->createHandover(
                    RefType::Rental,
                    (int) $req->getId(),
                    $handoverInput['location'],
                    $handoverInput['date'],
                    $handoverInput['time'],
                    $ownerId
                );

                $this->rentals->linkHandover((int) $req->getId(), (int) $handover->getId());
                $req->markAwaitingHandover();
                $this->rentals->updateStatus((int) $req->getId(), $req->getStatus());
                $rental = $this->rentals->findRentalByRequestId((int) $req->getId()) ?? $rental;
            }

            return [
                'request' => $req,
                'rental' => $rental,
                'handover' => $handover,
            ];
        });
    }

    /**
     * Owner rejects a pending Requested rental.
     * No coins were held yet, so no refund is issued and the item stays Available.
     */
    public function rejectRequest(int $requestId, int $ownerId): RentalRequest
    {
        $this->assertPositiveId($requestId, 'Rental request ID');
        $this->assertPositiveId($ownerId, 'Owner ID');

        return $this->db->transaction(function () use ($requestId, $ownerId): RentalRequest {
            $req = $this->rentals->findByIdForUpdate($requestId);
            if ($req === null) {
                throw new NotFoundException('Rental request not found.');
            }

            if ($req->getOwnerId() !== $ownerId) {
                throw new NotOwnerException('Only the item owner can reject this rental request.');
            }

            $req->reject();
            $this->rentals->updateStatus((int) $req->getId(), $req->getStatus());

            return $req;
        });
    }

    /**
     * Either the renter or owner schedules campus handover details for an Accepted rental.
     * All three fields (location, date, time) are required.
     *
     * @return array{request: RentalRequest, rental: Rental, handover: Handover}
     */
    public function scheduleHandover(
        int $requestId,
        int $actorId,
        string $location,
        string $date,
        string $time
    ): array {
        $this->assertPositiveId($requestId, 'Rental request ID');
        $this->assertPositiveId($actorId, 'Student ID');

        $handoverInput = $this->requireAllHandoverFields($location, $date, $time);

        return $this->db->transaction(function () use ($requestId, $actorId, $handoverInput): array {
            $req = $this->rentals->findByIdForUpdate($requestId);
            if ($req === null) {
                throw new NotFoundException('Rental request not found.');
            }

            if ($actorId !== $req->getRenterId() && $actorId !== $req->getOwnerId()) {
                throw new NotOwnerException('Only the renter or item owner can schedule the handover.');
            }

            if ($req->getStatus() !== RentalStatus::Accepted) {
                throw new InvalidStateException(
                    sprintf('Cannot schedule handover when rental status is %s.', $req->getStatus()->value)
                );
            }

            $handover = $this->handoverService->createHandover(
                RefType::Rental,
                (int) $req->getId(),
                $handoverInput['location'],
                $handoverInput['date'],
                $handoverInput['time'],
                $actorId
            );

            $rental = $this->rentals->findRentalByRequestId((int) $req->getId());
            if ($rental === null) {
                $rental = $this->rentals->saveRental(new Rental(
                    id: null,
                    requestId: (int) $req->getId(),
                    handoverId: (int) $handover->getId()
                ));
            } else {
                $this->rentals->linkHandover((int) $req->getId(), (int) $handover->getId());
                $rental = $this->rentals->findRentalByRequestId((int) $req->getId()) ?? $rental;
            }

            $req->markAwaitingHandover();
            $this->rentals->updateStatus((int) $req->getId(), $req->getStatus());

            return [
                'request' => $req,
                'rental' => $rental,
                'handover' => $handover,
            ];
        });
    }

    /**
     * Cancels a rental request before pickup.
     * - Renter may cancel Requested, Accepted, or AwaitingHandover.
     * - Owner may cancel Accepted or AwaitingHandover (use rejectRequest for Requested).
     * Refunds held coins and releases item reservation when cancelling after acceptance.
     */
    public function cancelRequest(int $requestId, int $actorId): RentalRequest
    {
        $this->assertPositiveId($requestId, 'Rental request ID');
        $this->assertPositiveId($actorId, 'Student ID');

        return $this->db->transaction(function () use ($requestId, $actorId): RentalRequest {
            $initial = $this->rentals->findById($requestId);
            if ($initial === null) {
                throw new NotFoundException('Rental request not found.');
            }

            $itemId = $initial->getItemId();
            $lockedItemStatus = $this->rentals->lockItemStatus($itemId);

            $req = $this->rentals->findByIdForUpdate($requestId);
            if ($req === null) {
                throw new NotFoundException('Rental request not found.');
            }

            $isRenter = $actorId === $req->getRenterId();
            $isOwner = $actorId === $req->getOwnerId();

            if (!$isRenter && !$isOwner) {
                throw new NotOwnerException('You are not authorized to cancel this rental request.');
            }

            $previousStatus = $req->getStatus();

            if ($isOwner && $previousStatus === RentalStatus::Requested) {
                throw new NotOwnerException('Owners must reject pending rental requests rather than cancelling them.');
            }

            $req->cancel();

            $hasHold = $previousStatus === RentalStatus::Accepted
                || $previousStatus === RentalStatus::AwaitingHandover;

            if ($hasHold) {
                $this->coinService->refund(
                    $req->getRenterId(),
                    $req->getCost(),
                    RefType::Rental,
                    (int) $req->getId()
                );

                if ($lockedItemStatus === ItemStatus::Reserved) {
                    $this->requireItemRepository()->updateStatus($itemId, ItemStatus::Available);
                }
            }

            $this->rentals->updateStatus((int) $req->getId(), $req->getStatus());

            return $req;
        });
    }

    /**
     * Owner verifies the renter's 6-character campus handover code.
     * On mismatch, returns verified = false with no state changes.
     *
     * @return array{request: RentalRequest, rental: ?Rental, verified: bool}
     */
    public function confirmHandover(int $requestId, int $ownerId, string $code): array
    {
        $this->assertPositiveId($requestId, 'Rental request ID');
        $this->assertPositiveId($ownerId, 'Owner ID');

        return $this->db->transaction(function () use ($requestId, $ownerId, $code): array {
            $initial = $this->rentals->findById($requestId);
            if ($initial === null) {
                throw new NotFoundException('Rental request not found.');
            }

            $itemId = $initial->getItemId();
            $lockedItemStatus = $this->rentals->lockItemStatus($itemId);
            if ($lockedItemStatus === null) {
                throw new NotFoundException('Item not found.');
            }

            $req = $this->rentals->findByIdForUpdate($requestId);
            if ($req === null) {
                throw new NotFoundException('Rental request not found.');
            }

            if ($req->getOwnerId() !== $ownerId) {
                throw new NotOwnerException('Only the item owner can verify the rental handover code.');
            }

            if ($req->getStatus() !== RentalStatus::AwaitingHandover) {
                throw new InvalidStateException(
                    sprintf('Cannot verify handover when rental status is %s.', $req->getStatus()->value)
                );
            }

            if ($lockedItemStatus !== ItemStatus::Reserved) {
                throw new InvalidStateException('Item is not currently reserved for handover.');
            }

            $verified = $this->handoverService->verifyCode(
                RefType::Rental,
                (int) $req->getId(),
                $code,
                $ownerId
            );

            if (!$verified) {
                return [
                    'request' => $req,
                    'rental' => $this->rentals->findRentalByRequestId((int) $req->getId()),
                    'verified' => false,
                ];
            }

            $rental = $this->rentals->findRentalByRequestId((int) $req->getId());
            if ($rental === null) {
                $this->rentals->saveRental(new Rental(
                    id: null,
                    requestId: (int) $req->getId()
                ));
            }

            $this->rentals->markHandedOver((int) $req->getId());
            $req->markRented();
            $this->rentals->updateStatus((int) $req->getId(), $req->getStatus());
            $this->requireItemRepository()->updateStatus($itemId, ItemStatus::Rented);

            return [
                'request' => $req,
                'rental' => $this->rentals->findRentalByRequestId((int) $req->getId()),
                'verified' => true,
            ];
        });
    }

    /**
     * Step 1 of two-step return workflow: renter marks the item as returned.
     * Does NOT release coins or mark the rental/item Returned/Available yet.
     *
     * @return array{request: RentalRequest, rental: Rental}
     */
    public function markReturned(int $requestId, int $renterId): array
    {
        $this->assertPositiveId($requestId, 'Rental request ID');
        $this->assertPositiveId($renterId, 'Renter ID');

        return $this->db->transaction(function () use ($requestId, $renterId): array {
            $req = $this->rentals->findByIdForUpdate($requestId);
            if ($req === null) {
                throw new NotFoundException('Rental request not found.');
            }

            if ($req->getRenterId() !== $renterId) {
                throw new NotOwnerException('Only the renter can mark this item as returned.');
            }

            if ($req->getStatus() !== RentalStatus::Rented) {
                throw new InvalidStateException(
                    sprintf('Cannot mark return when rental status is %s.', $req->getStatus()->value)
                );
            }

            $rental = $this->rentals->findRentalByRequestId((int) $req->getId());
            if ($rental === null) {
                throw new InvalidStateException('Active rental record not found.');
            }

            if ($rental->isReturned()) {
                throw new InvalidStateException('This rental return has already been confirmed.');
            }

            if ($rental->getReturnedAt() !== null) {
                throw new InvalidStateException('You have already marked this item as returned.');
            }

            $this->rentals->markReturned((int) $req->getId());
            $updatedRental = $this->rentals->findRentalByRequestId((int) $req->getId()) ?? $rental;

            return [
                'request' => $req,
                'rental' => $updatedRental,
            ];
        });
    }

    /**
     * Step 2 of two-step return workflow: owner confirms receipt after the renter
     * has marked the item returned. Releases held coins to the owner and frees the item.
     *
     * @return array{request: RentalRequest, rental: Rental}
     */
    public function confirmReturn(int $requestId, int $ownerId): array
    {
        $this->assertPositiveId($requestId, 'Rental request ID');
        $this->assertPositiveId($ownerId, 'Owner ID');

        return $this->db->transaction(function () use ($requestId, $ownerId): array {
            $initial = $this->rentals->findById($requestId);
            if ($initial === null) {
                throw new NotFoundException('Rental request not found.');
            }

            $itemId = $initial->getItemId();
            $lockedItemStatus = $this->rentals->lockItemStatus($itemId);
            if ($lockedItemStatus === null) {
                throw new NotFoundException('Item not found.');
            }

            $req = $this->rentals->findByIdForUpdate($requestId);
            if ($req === null) {
                throw new NotFoundException('Rental request not found.');
            }

            if ($req->getOwnerId() !== $ownerId) {
                throw new NotOwnerException('Only the item owner can confirm the return.');
            }

            if ($req->getStatus() !== RentalStatus::Rented) {
                throw new InvalidStateException(
                    sprintf('Cannot confirm return when rental status is %s.', $req->getStatus()->value)
                );
            }

            $rental = $this->rentals->findRentalByRequestId((int) $req->getId());
            if ($rental === null) {
                throw new InvalidStateException('Active rental record not found.');
            }

            if ($rental->isReturned()) {
                throw new InvalidStateException('This rental return has already been confirmed.');
            }

            if ($rental->getReturnedAt() === null) {
                throw new InvalidStateException('The renter must mark the item as returned before you can confirm the return.');
            }

            if ($lockedItemStatus !== ItemStatus::Rented) {
                throw new InvalidStateException('Item is not currently marked as rented.');
            }

            // Release held escrow coins to the owner (does NOT double-debit the renter)
            $this->coinService->release(
                $req->getRenterId(),
                $req->getOwnerId(),
                $req->getCost(),
                RefType::Rental,
                (int) $req->getId()
            );

            $this->rentals->confirmReturn((int) $req->getId());
            $req->complete();
            $this->rentals->updateStatus((int) $req->getId(), $req->getStatus());
            $this->requireItemRepository()->updateStatus($itemId, ItemStatus::Available);

            $updatedRental = $this->rentals->findRentalByRequestId((int) $req->getId()) ?? $rental;

            return [
                'request' => $req,
                'rental' => $updatedRental,
            ];
        });
    }

    public function getRequest(int $requestId): RentalRequest
    {
        $this->assertPositiveId($requestId, 'Rental request ID');
        $req = $this->rentals->findById($requestId);
        if ($req === null) {
            throw new NotFoundException('Rental request not found.');
        }
        return $req;
    }

    /**
     * Returns full authorized details for a rental request.
     * Exposes handover code permission flag (can_view_code = true only for renter).
     *
     * @return array{
     *     request: RentalRequest,
     *     rental: ?Rental,
     *     handover: ?Handover,
     *     item: ?Item,
     *     is_renter: bool,
     *     is_owner: bool,
     *     can_view_code: bool,
     *     return_pending: bool
     * }
     */
    public function getRentalDetails(int $requestId, int $viewerId): array
    {
        $this->assertPositiveId($requestId, 'Rental request ID');
        $this->assertPositiveId($viewerId, 'Student ID');

        $req = $this->getRequest($requestId);
        $isRenter = $viewerId === $req->getRenterId();
        $isOwner = $viewerId === $req->getOwnerId();

        if (!$isRenter && !$isOwner) {
            throw new NotOwnerException('You are not authorized to view this rental.');
        }

        $rental = $this->rentals->findRentalByRequestId((int) $req->getId());

        $handover = null;
        try {
            $handover = $this->handoverService->getHandover(RefType::Rental, (int) $req->getId());
        } catch (NotFoundException) {
            $handover = null;
        }

        $item = $this->items?->findById($req->getItemId());
        $returnPending = $rental !== null && $rental->getReturnedAt() !== null && !$rental->isReturned();

        return [
            'request' => $req,
            'rental' => $rental,
            'handover' => $handover,
            'item' => $item,
            'is_renter' => $isRenter,
            'is_owner' => $isOwner,
            'can_view_code' => $isRenter,
            'return_pending' => $returnPending,
        ];
    }

    /**
     * @return RentalRequest[]
     */
    public function getRentalsForRenter(int $studentId): array
    {
        $this->assertPositiveId($studentId, 'Renter ID');
        return $this->rentals->findByUser($studentId, 'renter');
    }

    /**
     * @return RentalRequest[]
     */
    public function getRequestsForOwner(int $studentId): array
    {
        $this->assertPositiveId($studentId, 'Owner ID');
        return $this->rentals->findByUser($studentId, 'owner');
    }

    private function requireItemRepository(): ItemRepositoryInterface
    {
        if ($this->items === null) {
            throw new DataAccessException('ItemRepositoryInterface dependency is required for this rental operation.');
        }
        return $this->items;
    }

    private function requireItem(int $itemId): Item
    {
        $item = $this->requireItemRepository()->findById($itemId);
        if ($item === null) {
            throw new NotFoundException('Item not found.');
        }
        return $item;
    }

    /**
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    private function validateRentalDates(string $startDate, string $returnDate): array
    {
        $errors = [];

        $startDt = $this->parseDate($startDate);
        if ($startDt === null) {
            $errors['start_date'] = 'Please enter a valid start date (YYYY-MM-DD).';
        } elseif ($startDate < date('Y-m-d')) {
            $errors['start_date'] = 'Start date cannot be in the past.';
        }

        $endDt = $this->parseDate($returnDate);
        if ($endDt === null) {
            $errors['return_date'] = 'Please enter a valid return date (YYYY-MM-DD).';
        } elseif ($startDt !== null && $returnDate < $startDate) {
            $errors['return_date'] = 'Return date must be on or after the start date.';
        }

        if ($errors !== [] || $startDt === null || $endDt === null) {
            throw new ValidationException('Please correct the highlighted rental dates.', $errors);
        }

        return [$startDt, $endDt];
    }

    /**
     * Returns null when all three handover fields are omitted/blank.
     * Throws ValidationException if only 1 or 2 fields are provided (partial details).
     *
     * @return array{location: string, date: string, time: string}|null
     */
    private function normalizeOptionalHandoverInput(
        ?string $location,
        ?string $date,
        ?string $time
    ): ?array {
        $cleanLocation = $location !== null ? trim($location) : '';
        $cleanDate = $date !== null ? trim($date) : '';
        $cleanTime = $time !== null ? trim($time) : '';

        $providedCount = (int) ($cleanLocation !== '')
            + (int) ($cleanDate !== '')
            + (int) ($cleanTime !== '');

        if ($providedCount === 0) {
            return null;
        }

        if ($providedCount < 3) {
            $errors = [];
            if ($cleanLocation === '') {
                $errors['location'] = 'Meeting location is required when scheduling a handover.';
            }
            if ($cleanDate === '') {
                $errors['handover_date'] = 'Handover date is required when scheduling a handover.';
            }
            if ($cleanTime === '') {
                $errors['handover_time'] = 'Handover time is required when scheduling a handover.';
            }
            throw new ValidationException('Provide location, date, and time together to schedule a handover.', $errors);
        }

        return [
            'location' => $cleanLocation,
            'date' => $cleanDate,
            'time' => $cleanTime,
        ];
    }

    /**
     * @return array{location: string, date: string, time: string}
     */
    private function requireAllHandoverFields(string $location, string $date, string $time): array
    {
        $cleanLocation = trim($location);
        $cleanDate = trim($date);
        $cleanTime = trim($time);

        $errors = [];
        if ($cleanLocation === '') {
            $errors['location'] = 'Meeting location is required.';
        }
        if ($cleanDate === '') {
            $errors['handover_date'] = 'Handover date is required.';
        }
        if ($cleanTime === '') {
            $errors['handover_time'] = 'Handover time is required.';
        }

        if ($errors !== []) {
            throw new ValidationException('Location, date, and time are all required to schedule a handover.', $errors);
        }

        return [
            'location' => $cleanLocation,
            'date' => $cleanDate,
            'time' => $cleanTime,
        ];
    }

    private function parseDate(string $date): ?DateTimeImmutable
    {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($dt === false || $dt->format('Y-m-d') !== $date) {
            return null;
        }
        return $dt;
    }

    private function assertPositiveId(int $id, string $label): void
    {
        if ($id <= 0) {
            throw new ValidationException(sprintf('%s must be a positive integer.', $label));
        }
    }
}
