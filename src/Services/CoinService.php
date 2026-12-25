<?php

declare(strict_types=1);

namespace CampusRent\Services;

use CampusRent\Database\Database;
use CampusRent\Enums\CoinTxnType;
use CampusRent\Enums\RefType;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\DuplicateOperationException;
use CampusRent\Exceptions\InsufficientCoinsException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\CoinTransaction;
use CampusRent\Repositories\CoinTransactionRepository;
use CampusRent\Repositories\UserBalanceRepository;
use PDOException;

/**
 * CoinService — M7 Coin Management Module.
 *
 * SOLE AUTHORITY permitted to modify student coin balances in CampusRent.
 * Enforces:
 *   - Positive integer amounts for all operations
 *   - Non-negative student coin balance invariant
 *   - Atomic database transactions with row-level locking (FOR UPDATE)
 *   - Consistent lock ordering for two-student operations (deadlock prevention)
 *   - Idempotent ledger operations (no duplicate debit/credit for same ref)
 *   - Immutable coin_transactions audit trail
 *
 * Approved transaction types: Signup, Hold, Release, Refund, BuyDebit, BuyCredit.
 * Note: Optional student-to-student transfer() (TBD-02) is intentionally NOT
 * implemented until explicitly approved by the project team.
 */
class CoinService
{
    private Database $db;
    private UserBalanceRepository $userBalances;
    private CoinTransactionRepository $ledger;
    private int $initialCoinBalance;
    private int $defaultPageSize;

    public function __construct(
        ?Database $db = null,
        ?UserBalanceRepository $userBalances = null,
        ?CoinTransactionRepository $ledger = null,
        ?int $initialCoinBalance = null,
        ?int $defaultPageSize = null
    ) {
        $this->db = $db ?? Database::getInstance();
        $this->userBalances = $userBalances ?? new UserBalanceRepository($this->db);
        $this->ledger = $ledger ?? new CoinTransactionRepository($this->db);

        $config = require dirname(__DIR__, 2) . '/config/app.php';
        $this->initialCoinBalance = $initialCoinBalance ?? (int) ($config['initial_coin_balance'] ?? 250);
        $this->defaultPageSize = $defaultPageSize ?? (int) ($config['coin_history_page_size'] ?? 15);
    }

    public function getInitialCoinBalance(): int
    {
        return $this->initialCoinBalance;
    }

    /**
     * Grants the configured initial coin balance exactly once upon signup.
     * Called by Member 1's AuthService::register().
     */
    public function grantInitialCoins(int $studentId): CoinTransaction
    {
        $amount = $this->initialCoinBalance;
        $this->assertPositiveAmount($amount, 'Initial coin balance');

        return $this->executeWithErrorTranslation(function () use ($studentId, $amount): CoinTransaction {
            return $this->db->transaction(function () use ($studentId, $amount): CoinTransaction {
                $currentBalance = $this->userBalances->lockBalance($studentId);

                if ($this->ledger->hasSignupGrant($studentId)) {
                    throw new DuplicateOperationException('Initial signup coins have already been granted to this student.');
                }

                $newBalance = $currentBalance + $amount;
                $this->userBalances->updateBalance($studentId, $newBalance);

                return $this->ledger->save(new CoinTransaction(
                    id: null,
                    studentId: $studentId,
                    amount: $amount,
                    type: CoinTxnType::Signup,
                    refType: null,
                    refId: null,
                    description: sprintf('Initial welcome grant (%d coins)', $amount)
                ));
            });
        });
    }

    /**
     * Retrieves the student's current coin balance.
     */
    public function getBalance(int $studentId): int
    {
        return $this->userBalances->getBalance($studentId);
    }

    /**
     * Checks whether a student currently has at least $amount coins.
     * Does not mutate state.
     */
    public function hasSufficient(int $studentId, int $amount): bool
    {
        $this->assertPositiveAmount($amount);
        return $this->userBalances->getBalance($studentId) >= $amount;
    }

    /**
     * Places a coin hold (escrow debit) on a student's balance when a rental is accepted.
     */
    public function hold(int $studentId, int $amount, RefType|string $refType, int $refId): CoinTransaction
    {
        $this->assertPositiveAmount($amount);
        $this->assertPositiveId($refId, 'Reference ID');
        $ref = $this->normalizeRefType($refType);

        return $this->executeWithErrorTranslation(function () use ($studentId, $amount, $ref, $refId): CoinTransaction {
            return $this->db->transaction(function () use ($studentId, $amount, $ref, $refId): CoinTransaction {
                $currentBalance = $this->userBalances->lockBalance($studentId);

                if ($this->ledger->findByStudentTypeAndRef($studentId, CoinTxnType::Hold, $ref, $refId) !== null) {
                    throw new DuplicateOperationException(
                        sprintf('A coin hold already exists for %s #%d.', $ref->value, $refId)
                    );
                }

                if ($currentBalance < $amount) {
                    throw new InsufficientCoinsException(
                        sprintf(
                            'Insufficient coins. Required: %d, Available: %d.',
                            $amount,
                            $currentBalance
                        )
                    );
                }

                $this->userBalances->updateBalance($studentId, $currentBalance - $amount);

                return $this->ledger->save(new CoinTransaction(
                    id: null,
                    studentId: $studentId,
                    amount: -$amount,
                    type: CoinTxnType::Hold,
                    refType: $ref,
                    refId: $refId,
                    description: sprintf('Coins held for %s #%d', $ref->value, $refId)
                ));
            });
        });
    }

    /**
     * Releases previously held coins from escrow to the recipient (e.g., item owner
     * when a rental return is confirmed). Does NOT double-debit the renter.
     */
    public function release(
        int $fromStudentId,
        int $toStudentId,
        int $amount,
        RefType|string $refType,
        int $refId
    ): CoinTransaction {
        $this->assertPositiveAmount($amount);
        $this->assertPositiveId($refId, 'Reference ID');
        $ref = $this->normalizeRefType($refType);

        if ($fromStudentId === $toStudentId) {
            throw new ValidationException('Cannot release coins to the same student account.');
        }

        return $this->executeWithErrorTranslation(
            function () use ($fromStudentId, $toStudentId, $amount, $ref, $refId): CoinTransaction {
                return $this->db->transaction(
                    function () use ($fromStudentId, $toStudentId, $amount, $ref, $refId): CoinTransaction {
                        // Lock both accounts in deterministic ID order to prevent deadlocks
                        $balances = $this->lockTwoBalances($fromStudentId, $toStudentId);

                        $holdRecord = $this->ledger->findByStudentTypeAndRef(
                            $fromStudentId,
                            CoinTxnType::Hold,
                            $ref,
                            $refId
                        );

                        if ($holdRecord === null) {
                            throw new InvalidStateException(
                                sprintf('No matching coin hold found for %s #%d.', $ref->value, $refId)
                            );
                        }

                        if (abs($holdRecord->getAmount()) !== $amount) {
                            throw new InvalidStateException(
                                sprintf(
                                    'Release amount (%d) does not match held amount (%d) for %s #%d.',
                                    $amount,
                                    abs($holdRecord->getAmount()),
                                    $ref->value,
                                    $refId
                                )
                            );
                        }

                        if ($this->ledger->existsByTypeAndRef(CoinTxnType::Release, $ref, $refId)) {
                            throw new DuplicateOperationException(
                                sprintf('Held coins have already been released for %s #%d.', $ref->value, $refId)
                            );
                        }

                        if ($this->ledger->existsByTypeAndRef(CoinTxnType::Refund, $ref, $refId)) {
                            throw new InvalidStateException(
                                sprintf('Cannot release coins for %s #%d because they were already refunded.', $ref->value, $refId)
                            );
                        }

                        $newRecipientBalance = $balances[$toStudentId] + $amount;
                        $this->userBalances->updateBalance($toStudentId, $newRecipientBalance);

                        return $this->ledger->save(new CoinTransaction(
                            id: null,
                            studentId: $toStudentId,
                            amount: $amount,
                            type: CoinTxnType::Release,
                            refType: $ref,
                            refId: $refId,
                            description: sprintf('Held coins released for %s #%d', $ref->value, $refId)
                        ));
                    }
                );
            }
        );
    }

    /**
     * Refunds previously held coins back to the student (e.g., cancelled/rejected rental).
     */
    public function refund(int $studentId, int $amount, RefType|string $refType, int $refId): CoinTransaction
    {
        $this->assertPositiveAmount($amount);
        $this->assertPositiveId($refId, 'Reference ID');
        $ref = $this->normalizeRefType($refType);

        return $this->executeWithErrorTranslation(function () use ($studentId, $amount, $ref, $refId): CoinTransaction {
            return $this->db->transaction(function () use ($studentId, $amount, $ref, $refId): CoinTransaction {
                $currentBalance = $this->userBalances->lockBalance($studentId);

                $holdRecord = $this->ledger->findByStudentTypeAndRef(
                    $studentId,
                    CoinTxnType::Hold,
                    $ref,
                    $refId
                );

                if ($holdRecord === null) {
                    throw new InvalidStateException(
                        sprintf('No matching coin hold found to refund for %s #%d.', $ref->value, $refId)
                    );
                }

                if (abs($holdRecord->getAmount()) !== $amount) {
                    throw new InvalidStateException(
                        sprintf(
                            'Refund amount (%d) does not match held amount (%d) for %s #%d.',
                            $amount,
                            abs($holdRecord->getAmount()),
                            $ref->value,
                            $refId
                        )
                    );
                }

                if ($this->ledger->existsByTypeAndRef(CoinTxnType::Refund, $ref, $refId)) {
                    throw new DuplicateOperationException(
                        sprintf('Coins have already been refunded for %s #%d.', $ref->value, $refId)
                    );
                }

                if ($this->ledger->existsByTypeAndRef(CoinTxnType::Release, $ref, $refId)) {
                    throw new InvalidStateException(
                        sprintf('Cannot refund %s #%d because held coins were already released.', $ref->value, $refId)
                    );
                }

                $this->userBalances->updateBalance($studentId, $currentBalance + $amount);

                return $this->ledger->save(new CoinTransaction(
                    id: null,
                    studentId: $studentId,
                    amount: $amount,
                    type: CoinTxnType::Refund,
                    refType: $ref,
                    refId: $refId,
                    description: sprintf('Refund for cancelled %s #%d', $ref->value, $refId)
                ));
            });
        });
    }

    /**
     * Atomically debits the buyer (BuyDebit) and credits the seller (BuyCredit)
     * for a confirmed purchase transaction. Used by Member 3's PurchaseService.
     *
     * @return array{debit: CoinTransaction, credit: CoinTransaction}
     */
    public function processPurchase(int $buyerId, int $sellerId, int $amount, int $purchaseId): array
    {
        $this->assertPositiveAmount($amount);
        $this->assertPositiveId($purchaseId, 'Purchase ID');

        if ($buyerId === $sellerId) {
            throw new ValidationException('Buyer and seller cannot be the same student.');
        }

        return $this->executeWithErrorTranslation(
            function () use ($buyerId, $sellerId, $amount, $purchaseId): array {
                return $this->db->transaction(
                    function () use ($buyerId, $sellerId, $amount, $purchaseId): array {
                        $balances = $this->lockTwoBalances($buyerId, $sellerId);

                        if (
                            $this->ledger->existsByTypeAndRef(CoinTxnType::BuyDebit, RefType::Purchase, $purchaseId) ||
                            $this->ledger->existsByTypeAndRef(CoinTxnType::BuyCredit, RefType::Purchase, $purchaseId)
                        ) {
                            throw new DuplicateOperationException(
                                sprintf('Coin settlement has already been processed for Purchase #%d.', $purchaseId)
                            );
                        }

                        if ($balances[$buyerId] < $amount) {
                            throw new InsufficientCoinsException(
                                sprintf(
                                    'Insufficient coins for purchase. Required: %d, Available: %d.',
                                    $amount,
                                    $balances[$buyerId]
                                )
                            );
                        }

                        $this->userBalances->updateBalance($buyerId, $balances[$buyerId] - $amount);
                        $this->userBalances->updateBalance($sellerId, $balances[$sellerId] + $amount);

                        $debit = $this->ledger->save(new CoinTransaction(
                            id: null,
                            studentId: $buyerId,
                            amount: -$amount,
                            type: CoinTxnType::BuyDebit,
                            refType: RefType::Purchase,
                            refId: $purchaseId,
                            description: sprintf('Purchase payment for Purchase #%d', $purchaseId)
                        ));

                        $credit = $this->ledger->save(new CoinTransaction(
                            id: null,
                            studentId: $sellerId,
                            amount: $amount,
                            type: CoinTxnType::BuyCredit,
                            refType: RefType::Purchase,
                            refId: $purchaseId,
                            description: sprintf('Sale proceeds for Purchase #%d', $purchaseId)
                        ));

                        return ['debit' => $debit, 'credit' => $credit];
                    }
                );
            }
        );
    }

    /**
     * Atomically reverses a settled purchase when cancelled before completion:
     * credits buyer (+amount Refund) and debits seller (-amount Refund).
     *
     * @return array{buyer_refund: CoinTransaction, seller_reversal: CoinTransaction}
     */
    public function refundPurchase(int $buyerId, int $sellerId, int $amount, int $purchaseId): array
    {
        $this->assertPositiveAmount($amount);
        $this->assertPositiveId($purchaseId, 'Purchase ID');

        if ($buyerId === $sellerId) {
            throw new ValidationException('Buyer and seller cannot be the same student.');
        }

        return $this->executeWithErrorTranslation(
            function () use ($buyerId, $sellerId, $amount, $purchaseId): array {
                return $this->db->transaction(
                    function () use ($buyerId, $sellerId, $amount, $purchaseId): array {
                        $balances = $this->lockTwoBalances($buyerId, $sellerId);

                        $debitRecord = $this->ledger->findByStudentTypeAndRef(
                            $buyerId,
                            CoinTxnType::BuyDebit,
                            RefType::Purchase,
                            $purchaseId
                        );
                        $creditRecord = $this->ledger->findByStudentTypeAndRef(
                            $sellerId,
                            CoinTxnType::BuyCredit,
                            RefType::Purchase,
                            $purchaseId
                        );

                        if ($debitRecord === null || $creditRecord === null) {
                            throw new InvalidStateException(
                                sprintf('No matching purchase settlement found to refund for Purchase #%d.', $purchaseId)
                            );
                        }

                        if (abs($debitRecord->getAmount()) !== $amount || $creditRecord->getAmount() !== $amount) {
                            throw new InvalidStateException(
                                sprintf('Refund amount does not match original settlement for Purchase #%d.', $purchaseId)
                            );
                        }

                        if ($this->ledger->existsByTypeAndRef(CoinTxnType::Refund, RefType::Purchase, $purchaseId)) {
                            throw new DuplicateOperationException(
                                sprintf('Purchase #%d has already been refunded.', $purchaseId)
                            );
                        }

                        if ($balances[$sellerId] < $amount) {
                            throw new InsufficientCoinsException(
                                'Seller does not have sufficient coins to reverse this purchase.'
                            );
                        }

                        $this->userBalances->updateBalance($buyerId, $balances[$buyerId] + $amount);
                        $this->userBalances->updateBalance($sellerId, $balances[$sellerId] - $amount);

                        $buyerRefund = $this->ledger->save(new CoinTransaction(
                            id: null,
                            studentId: $buyerId,
                            amount: $amount,
                            type: CoinTxnType::Refund,
                            refType: RefType::Purchase,
                            refId: $purchaseId,
                            description: sprintf('Refund for cancelled Purchase #%d', $purchaseId)
                        ));

                        $sellerReversal = $this->ledger->save(new CoinTransaction(
                            id: null,
                            studentId: $sellerId,
                            amount: -$amount,
                            type: CoinTxnType::Refund,
                            refType: RefType::Purchase,
                            refId: $purchaseId,
                            description: sprintf('Reversal for cancelled Purchase #%d', $purchaseId)
                        ));

                        return [
                            'buyer_refund' => $buyerRefund,
                            'seller_reversal' => $sellerReversal,
                        ];
                    }
                );
            }
        );
    }

    /**
     * Returns paginated immutable coin transaction history for a student.
     *
     * @return CoinTransaction[]
     */
    public function getHistory(int $studentId, int $page = 1, ?int $pageSize = null): array
    {
        if ($page < 1) {
            throw new ValidationException('Page number must be a positive integer.');
        }

        $size = $pageSize ?? $this->defaultPageSize;
        if ($size < 1 || $size > 100) {
            throw new ValidationException('Page size must be between 1 and 100.');
        }

        if (!$this->userBalances->exists($studentId)) {
            throw new NotFoundException('Student account not found.');
        }

        $offset = ($page - 1) * $size;
        return $this->ledger->findByStudent($studentId, $size, $offset);
    }

    /**
     * Returns history items together with pagination metadata for frontend display.
     *
     * @return array{
     *     items: CoinTransaction[],
     *     balance: int,
     *     total_credits: int,
     *     total_debits: int,
     *     total_records: int,
     *     page: int,
     *     page_size: int,
     *     total_pages: int
     * }
     */
    public function getHistoryOverview(int $studentId, int $page = 1, ?int $pageSize = null): array
    {
        $size = $pageSize ?? $this->defaultPageSize;
        if ($page < 1) {
            throw new ValidationException('Page number must be a positive integer.');
        }

        $balance = $this->getBalance($studentId);
        $summary = $this->ledger->getSummaryByStudent($studentId);
        $totalRecords = $summary['txn_count'];
        $totalPages = max(1, (int) ceil($totalRecords / $size));
        $currentPage = min($page, $totalPages);
        $items = $this->ledger->findByStudent($studentId, $size, ($currentPage - 1) * $size);

        return [
            'items' => $items,
            'balance' => $balance,
            'total_credits' => $summary['total_credits'],
            'total_debits' => $summary['total_debits'],
            'total_records' => $totalRecords,
            'page' => $currentPage,
            'page_size' => $size,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Returns all ledger entries linked to a specific Rental or Purchase reference.
     *
     * @return CoinTransaction[]
     */
    public function getTransactionsByReference(RefType|string $refType, int $refId): array
    {
        $this->assertPositiveId($refId, 'Reference ID');
        $ref = $this->normalizeRefType($refType);
        return $this->ledger->findByReference($ref, $refId);
    }

    /**
     * Locks two student balance rows in ascending ID order to avoid deadlocks.
     *
     * @return array<int, int> Map of studentId => currentBalance
     */
    private function lockTwoBalances(int $idA, int $idB): array
    {
        $first = min($idA, $idB);
        $second = max($idA, $idB);

        $firstBalance = $this->userBalances->lockBalance($first);
        $secondBalance = $this->userBalances->lockBalance($second);

        return [
            $first => $firstBalance,
            $second => $secondBalance,
        ];
    }

    private function assertPositiveAmount(int $amount, string $label = 'Coin amount'): void
    {
        if ($amount <= 0) {
            throw new ValidationException(sprintf('%s must be a positive integer.', $label));
        }
    }

    private function assertPositiveId(int $id, string $label = 'ID'): void
    {
        if ($id <= 0) {
            throw new ValidationException(sprintf('%s must be a positive integer.', $label));
        }
    }

    private function normalizeRefType(RefType|string $refType): RefType
    {
        if ($refType instanceof RefType) {
            return $refType;
        }

        $parsed = RefType::tryFrom(trim($refType));
        if ($parsed === null) {
            throw new ValidationException('Invalid reference type. Expected Rental or Purchase.');
        }
        return $parsed;
    }

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    private function executeWithErrorTranslation(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (PDOException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $message = (string) ($e->errorInfo[2] ?? $e->getMessage());

            error_log('[CampusRent CoinService] Database error: ' . $message);

            if ($sqlState === '23000') {
                throw new DuplicateOperationException('A duplicate coin transaction was rejected.', 0, $e);
            }
            if ($sqlState === '45000') {
                throw new InvalidStateException('This coin ledger operation is not permitted.', 0, $e);
            }

            throw new DataAccessException('Unable to complete coin operation due to a database error.', 0, $e);
        }
    }
}
