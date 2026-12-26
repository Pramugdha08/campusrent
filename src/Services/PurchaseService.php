<?php

declare(strict_types=1);

namespace CampusRent\Services;

use CampusRent\Database\Database;
use CampusRent\Enums\ItemStatus;
use CampusRent\Enums\PurchaseStatus;
use CampusRent\Enums\RefType;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\InsufficientCoinsException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\ItemLockedException;
use CampusRent\Exceptions\ItemUnavailableException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\NotOwnerException;
use CampusRent\Exceptions\SelfBuyException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\Handover;
use CampusRent\Models\Item;
use CampusRent\Models\PurchaseTransaction;
use CampusRent\Repositories\ItemRepositoryInterface;
use CampusRent\Repositories\PurchaseRepository;

/**
 * PurchaseService — M6 Purchase Module.
 *
 * Orchestrates the complete campus purchase lifecycle:
 *   1. Buy item (Confirmed) — validates availability/self-buy/coins, settles via CoinService, reserves item
 *   2. Schedule campus handover (Confirmed -> AwaitingHandover) — buyer or seller
 *   3. Cancel purchase before completion (Cancelled) — reverses settlement via CoinService, frees item
 *   4. Verify 6-character handover code (AwaitingHandover -> Completed, Item -> Sold) — seller only
 *
 * Contains NO SQL. Delegates persistence to PurchaseRepository / ItemRepositoryInterface,
 * coin mutations to CoinService, and handover codes to HandoverService.
 */
class PurchaseService
{
    private Database $db;
    private PurchaseRepository $purchases;
    private ?ItemRepositoryInterface $items;
    private CoinService $coinService;
    private HandoverService $handoverService;

    public function __construct(
        ?Database $db = null,
        ?PurchaseRepository $purchases = null,
        ?ItemRepositoryInterface $items = null,
        ?CoinService $coinService = null,
        ?HandoverService $handoverService = null
    ) {
        $this->db = $db ?? Database::getInstance();
        $this->purchases = $purchases ?? new PurchaseRepository($this->db);
        $this->items = $items;
        $this->coinService = $coinService ?? new CoinService($this->db);
        $this->handoverService = $handoverService ?? new HandoverService($this->db);
    }

    /**
     * Purchases an available item listed for Buy/Both.
     * Atomically creates the purchase record, transfers coins (BuyDebit + BuyCredit),
     * and reserves the item until campus handover verification completes the sale.
     */
    public function buy(int $itemId, int $buyerId): PurchaseTransaction
    {
        $this->assertPositiveId($itemId, 'Item ID');
        $this->assertPositiveId($buyerId, 'Buyer ID');

        return $this->db->transaction(function () use ($itemId, $buyerId): PurchaseTransaction {
            // Lock items row FIRST to serialize Purchase<->Purchase and Purchase<->Rental
            $lockedItemStatus = $this->purchases->lockItemStatus($itemId);
            if ($lockedItemStatus === null) {
                throw new NotFoundException('Item not found.');
            }

            $item = $this->requireItem($itemId);

            if ($item->isOwnedBy($buyerId)) {
                throw new SelfBuyException('You cannot purchase your own item.');
            }

            if (!$item->allowsBuy()) {
                throw new ItemUnavailableException('This item is not listed for purchase.');
            }

            if ($lockedItemStatus !== ItemStatus::Available) {
                throw new ItemLockedException('This item is currently unavailable for purchase.');
            }

            $amount = $item->getBuyPrice();
            if ($amount <= 0) {
                throw new ValidationException('Purchase price must be a positive number of coins.');
            }

            if (!$this->coinService->hasSufficient($buyerId, $amount)) {
                $balance = $this->coinService->getBalance($buyerId);
                throw new InsufficientCoinsException(
                    sprintf('Insufficient coins for this purchase. Required: %d, Available: %d.', $amount, $balance)
                );
            }

            // Insert purchase FIRST so purchases.id exists for CoinService (RefType::Purchase)
            $purchase = $this->purchases->save(new PurchaseTransaction(
                id: null,
                itemId: $itemId,
                buyerId: $buyerId,
                sellerId: $item->getOwnerId(),
                amount: $amount,
                status: PurchaseStatus::Confirmed
            ));

            // Atomically debit buyer and credit seller (row-locked inside CoinService)
            $this->coinService->processPurchase(
                $buyerId,
                $item->getOwnerId(),
                $amount,
                (int) $purchase->getId()
            );

            $this->requireItemRepository()->updateStatus($itemId, ItemStatus::Reserved);

            return $purchase;
        });
    }

    /**
     * Either the buyer or seller schedules campus handover details for a Confirmed purchase.
     * All three fields (location, date, time) are required.
     *
     * @return array{purchase: PurchaseTransaction, handover: Handover}
     */
    public function scheduleHandover(
        int $purchaseId,
        int $actorId,
        string $location,
        string $date,
        string $time
    ): array {
        $this->assertPositiveId($purchaseId, 'Purchase ID');
        $this->assertPositiveId($actorId, 'Student ID');

        $handoverInput = $this->requireAllHandoverFields($location, $date, $time);

        return $this->db->transaction(function () use ($purchaseId, $actorId, $handoverInput): array {
            $purchase = $this->purchases->findByIdForUpdate($purchaseId);
            if ($purchase === null) {
                throw new NotFoundException('Purchase not found.');
            }

            if ($actorId !== $purchase->getBuyerId() && $actorId !== $purchase->getSellerId()) {
                throw new NotOwnerException('Only the buyer or seller can schedule the handover.');
            }

            if ($purchase->getStatus() !== PurchaseStatus::Confirmed) {
                throw new InvalidStateException(
                    sprintf('Cannot schedule handover when purchase status is %s.', $purchase->getStatus()->value)
                );
            }

            if ($purchase->getHandoverId() !== null) {
                throw new InvalidStateException('A handover has already been scheduled for this purchase.');
            }

            $handover = $this->handoverService->createHandover(
                RefType::Purchase,
                (int) $purchase->getId(),
                $handoverInput['location'],
                $handoverInput['date'],
                $handoverInput['time'],
                $actorId
            );

            $this->purchases->linkHandover((int) $purchase->getId(), (int) $handover->getId());
            $purchase->markAwaitingHandover();
            $this->purchases->updateStatus((int) $purchase->getId(), $purchase->getStatus());

            $updatedPurchase = $this->purchases->findById((int) $purchase->getId()) ?? $purchase;

            return [
                'purchase' => $updatedPurchase,
                'handover' => $handover,
            ];
        });
    }

    /**
     * Cancels a Confirmed or AwaitingHandover purchase before completion.
     * Reverses the coin settlement atomically via CoinService::refundPurchase()
     * and returns the item from Reserved back to Available.
     *
     * Allowed participants: buyer or seller.
     * Throws InsufficientCoinsException if the seller no longer has enough coins to reverse.
     */
    public function cancelPurchase(int $purchaseId, int $actorId): PurchaseTransaction
    {
        $this->assertPositiveId($purchaseId, 'Purchase ID');
        $this->assertPositiveId($actorId, 'Student ID');

        return $this->db->transaction(function () use ($purchaseId, $actorId): PurchaseTransaction {
            // Plain lookup only to learn item_id; acquire item lock BEFORE locking purchases
            $initial = $this->purchases->findById($purchaseId);
            if ($initial === null) {
                throw new NotFoundException('Purchase not found.');
            }

            $itemId = $initial->getItemId();
            $lockedItemStatus = $this->purchases->lockItemStatus($itemId);
            if ($lockedItemStatus === null) {
                throw new NotFoundException('Item not found.');
            }

            $purchase = $this->purchases->findByIdForUpdate($purchaseId);
            if ($purchase === null) {
                throw new NotFoundException('Purchase not found.');
            }

            if ($purchase->getItemId() !== $itemId) {
                throw new InvalidStateException('Purchase item changed unexpectedly. Please retry.');
            }

            if ($actorId !== $purchase->getBuyerId() && $actorId !== $purchase->getSellerId()) {
                throw new NotOwnerException('You are not authorized to cancel this purchase.');
            }

            // Enforces Confirmed/AwaitingHandover -> Cancelled; blocks Completed & Cancelled
            $purchase->cancel();

            // Atomically credits buyer (+amount Refund) and debits seller (-amount Refund)
            $this->coinService->refundPurchase(
                $purchase->getBuyerId(),
                $purchase->getSellerId(),
                $purchase->getAmount(),
                (int) $purchase->getId()
            );

            $this->purchases->updateStatus((int) $purchase->getId(), $purchase->getStatus());

            if ($lockedItemStatus === ItemStatus::Reserved) {
                $this->requireItemRepository()->updateStatus($itemId, ItemStatus::Available);
            }

            return $this->purchases->findById((int) $purchase->getId()) ?? $purchase;
        });
    }

    /**
     * Seller verifies the buyer's 6-character campus handover code.
     * On mismatch, returns verified = false with no state changes.
     * On match, marks the purchase Completed (with completed_at) and the item Sold.
     *
     * @return array{purchase: PurchaseTransaction, verified: bool}
     */
    public function confirmHandover(int $purchaseId, int $sellerId, string $code): array
    {
        $this->assertPositiveId($purchaseId, 'Purchase ID');
        $this->assertPositiveId($sellerId, 'Seller ID');

        return $this->db->transaction(function () use ($purchaseId, $sellerId, $code): array {
            $initial = $this->purchases->findById($purchaseId);
            if ($initial === null) {
                throw new NotFoundException('Purchase not found.');
            }

            $itemId = $initial->getItemId();
            $lockedItemStatus = $this->purchases->lockItemStatus($itemId);
            if ($lockedItemStatus === null) {
                throw new NotFoundException('Item not found.');
            }

            $purchase = $this->purchases->findByIdForUpdate($purchaseId);
            if ($purchase === null) {
                throw new NotFoundException('Purchase not found.');
            }

            if ($purchase->getItemId() !== $itemId) {
                throw new InvalidStateException('Purchase item changed unexpectedly. Please retry.');
            }

            if ($purchase->getSellerId() !== $sellerId) {
                throw new NotOwnerException('Only the seller can verify the purchase handover code.');
            }

            if ($purchase->getStatus() !== PurchaseStatus::AwaitingHandover) {
                throw new InvalidStateException(
                    sprintf('Cannot verify handover when purchase status is %s.', $purchase->getStatus()->value)
                );
            }

            if ($lockedItemStatus !== ItemStatus::Reserved) {
                throw new InvalidStateException('Item is not currently reserved for handover.');
            }

            $verified = $this->handoverService->verifyCode(
                RefType::Purchase,
                (int) $purchase->getId(),
                $code,
                $sellerId
            );

            if (!$verified) {
                return [
                    'purchase' => $purchase,
                    'verified' => false,
                ];
            }

            $purchase->complete();
            $this->purchases->markCompleted((int) $purchase->getId());
            $this->requireItemRepository()->updateStatus($itemId, ItemStatus::Sold);

            $updatedPurchase = $this->purchases->findById((int) $purchase->getId()) ?? $purchase;

            return [
                'purchase' => $updatedPurchase,
                'verified' => true,
            ];
        });
    }

    public function getPurchase(int $purchaseId): PurchaseTransaction
    {
        $this->assertPositiveId($purchaseId, 'Purchase ID');
        $purchase = $this->purchases->findById($purchaseId);
        if ($purchase === null) {
            throw new NotFoundException('Purchase not found.');
        }
        return $purchase;
    }

    /**
     * Returns authorized details for a purchase transaction.
     * Exposes handover code visibility flag (can_view_code = true only for buyer).
     *
     * @return array{
     *     purchase: PurchaseTransaction,
     *     handover: ?Handover,
     *     item: ?Item,
     *     is_buyer: bool,
     *     is_seller: bool,
     *     can_view_code: bool
     * }
     */
    public function getPurchaseDetails(int $purchaseId, int $viewerId): array
    {
        $this->assertPositiveId($purchaseId, 'Purchase ID');
        $this->assertPositiveId($viewerId, 'Student ID');

        $purchase = $this->getPurchase($purchaseId);
        $isBuyer = $viewerId === $purchase->getBuyerId();
        $isSeller = $viewerId === $purchase->getSellerId();

        if (!$isBuyer && !$isSeller) {
            throw new NotOwnerException('You are not authorized to view this purchase.');
        }

        $handover = null;
        try {
            $handover = $this->handoverService->getHandover(RefType::Purchase, (int) $purchase->getId());
        } catch (NotFoundException) {
            $handover = null;
        }

        $item = $this->items?->findById($purchase->getItemId());

        return [
            'purchase' => $purchase,
            'handover' => $handover,
            'item' => $item,
            'is_buyer' => $isBuyer,
            'is_seller' => $isSeller,
            'can_view_code' => $isBuyer,
        ];
    }

    /**
     * @return PurchaseTransaction[]
     */
    public function getPurchasesForBuyer(int $studentId): array
    {
        $this->assertPositiveId($studentId, 'Buyer ID');
        return $this->purchases->findByUser($studentId, 'buyer');
    }

    /**
     * @return PurchaseTransaction[]
     */
    public function getSalesForSeller(int $studentId): array
    {
        $this->assertPositiveId($studentId, 'Seller ID');
        return $this->purchases->findByUser($studentId, 'seller');
    }

    private function requireItemRepository(): ItemRepositoryInterface
    {
        if ($this->items === null) {
            throw new DataAccessException('ItemRepositoryInterface dependency is required for this purchase operation.');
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

    private function assertPositiveId(int $id, string $label): void
    {
        if ($id <= 0) {
            throw new ValidationException(sprintf('%s must be a positive integer.', $label));
        }
    }
}
