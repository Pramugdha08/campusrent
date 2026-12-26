<?php

declare(strict_types=1);

namespace CampusRent\Services;

use CampusRent\Enums\PurchaseStatus;
use CampusRent\Enums\RentalStatus;
use CampusRent\Database\Database;
use CampusRent\Enums\RefType;
use CampusRent\Exceptions\DataAccessException;
use CampusRent\Exceptions\DuplicateOperationException;
use CampusRent\Exceptions\InvalidStateException;
use CampusRent\Exceptions\NotFoundException;
use CampusRent\Exceptions\NotOwnerException;
use CampusRent\Exceptions\ValidationException;
use CampusRent\Models\Handover;
use CampusRent\Repositories\HandoverRepository;
use DateTimeImmutable;
use PDOException;

/**
 * HandoverService — M8 Handover Management Module.
 *
 * Manages physical campus exchange details (location, date, time) and unique
 * six-character verification codes for Rentals and Purchases.
 *
 * Does NOT include delivery, shipping, GPS tracking, maps, or chat.
 * Does NOT reveal handover codes on public item listings or bulk lists.
 */
class HandoverService
{
    private Database $db;
    private HandoverRepository $repository;
    private int $codeLength;
    private string $codeAlphabet;
    private int $maxAttempts;

    public function __construct(
        ?Database $db = null,
        ?HandoverRepository $repository = null
    ) {
        $this->db = $db ?? Database::getInstance();
        $this->repository = $repository ?? new HandoverRepository($this->db);

        $config = require dirname(__DIR__, 2) . '/config/app.php';
        $this->codeLength = (int) ($config['handover_code_length'] ?? 6);
        $this->codeAlphabet = (string) ($config['handover_code_alphabet'] ?? 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789');
        $this->maxAttempts = (int) ($config['handover_max_generation_attempts'] ?? 20);
    }

    /**
     * Generates a cryptographically random unique 6-character handover code.
     */
    public function generateCode(): string
    {
        $alphabetMax = strlen($this->codeAlphabet) - 1;

        for ($attempt = 0; $attempt < $this->maxAttempts; $attempt++) {
            $code = '';
            for ($i = 0; $i < $this->codeLength; $i++) {
                $code .= $this->codeAlphabet[random_int(0, $alphabetMax)];
            }

            if (!$this->repository->codeExists($code)) {
                return $code;
            }
        }

        throw new DataAccessException('Unable to generate a unique handover code. Please try again.');
    }

    /**
     * Creates and stores campus handover details with a unique 6-character code.
     * Only Accepted rentals and Confirmed purchases can be scheduled.
     */
    public function createHandover(
        RefType|string $refType,
        int $refId,
        string $location,
        string $date,
        string $time,
        ?int $actorId = null
    ): Handover {
        $ref = $this->normalizeRefType($refType);
        $errors = [];

        if ($refId <= 0) {
            $errors['ref_id'] = 'A valid transaction reference ID is required.';
        }

        $cleanLocation = trim($location);
        if (mb_strlen($cleanLocation) < 3) {
            $errors['location'] = 'Meeting location must be at least 3 characters.';
        } elseif (mb_strlen($cleanLocation) > 120) {
            $errors['location'] = 'Meeting location must be 120 characters or fewer.';
        }

        $cleanDate = trim($date);
        if (!$this->isValidDate($cleanDate)) {
            $errors['date'] = 'Please enter a valid handover date (YYYY-MM-DD).';
        } elseif ($cleanDate < date('Y-m-d')) {
            $errors['date'] = 'Handover date cannot be in the past.';
        }

        $cleanTime = $this->normalizeTime($time);
        if ($cleanTime === null) {
            $errors['time'] = 'Please enter a valid handover time (HH:MM).';
        }

        if ($errors !== []) {
            throw new ValidationException('Please correct the highlighted handover details.', $errors);
        }

        $context = $this->repository->getReferenceContext($ref, $refId);
        if ($context === null) {
            throw new NotFoundException(sprintf('%s #%d was not found.', $ref->value, $refId));
        }

        // A handover can only be scheduled for an accepted rental
        // or a confirmed purchase.
        $expectedStatus = $ref === RefType::Rental
            ? RentalStatus::Accepted->value
            : PurchaseStatus::Confirmed->value;

        if ($context['status'] !== $expectedStatus) {
            throw new InvalidStateException(
                sprintf(
                    'A handover can only be scheduled for a %s.',
                    $ref === RefType::Rental ? 'accepted rental' : 'confirmed purchase'
                )
            );
        }

        if (
            $actorId !== null &&
            $actorId !== $context['code_holder_id'] &&
            $actorId !== $context['verifier_id']
        ) {
            throw new NotOwnerException('You are not a participant in this transaction.');
        }

        if ($this->repository->findByRef($ref, $refId) !== null) {
            throw new DuplicateOperationException(
                sprintf('Handover details have already been scheduled for %s #%d.', $ref->value, $refId)
            );
        }

        // Retry safely in the rare event of a concurrent unique-code collision.
        for ($attempt = 0; $attempt < $this->maxAttempts; $attempt++) {
            $code = $this->generateCode();

            try {
                return $this->db->transaction(function () use ($ref, $refId, $cleanLocation, $cleanDate, $cleanTime, $code): Handover {
                    return $this->repository->save(new Handover(
                        id: null,
                        refType: $ref,
                        refId: $refId,
                        location: $cleanLocation,
                        date: $cleanDate,
                        time: $cleanTime,
                        code: $code
                    ));
                });
            } catch (PDOException $e) {
                $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
                $msg = (string) ($e->errorInfo[2] ?? $e->getMessage());

                if ($sqlState === '23000' && str_contains($msg, 'uq_handovers_ref')) {
                    throw new DuplicateOperationException(
                        sprintf('Handover details have already been scheduled for %s #%d.', $ref->value, $refId),
                        0,
                        $e
                    );
                }

                if ($sqlState === '23000' && str_contains($msg, 'uq_handovers_code')) {
                    continue;
                }

                error_log('[CampusRent HandoverService] createHandover error: ' . $msg);
                throw new DataAccessException('Unable to save handover details.', 0, $e);
            }
        }

        throw new DataAccessException('Unable to allocate a unique handover code after multiple attempts.');
    }

    /**
     * Verifies a submitted 6-character code against the specified handover.
     *
     * Returns true ONLY when the code matches the exact (refType, refId) handover.
     * Returns false for incorrect codes without modifying verification state.
     * Throws InvalidStateException if the transaction is not awaiting handover
     * or the handover was already verified.
     */
    public function verifyCode(
        RefType|string $refType,
        int $refId,
        string $code,
        ?int $verifierId = null
    ): bool {
        $ref = $this->normalizeRefType($refType);

        if ($refId <= 0) {
            throw new ValidationException('Reference ID must be a positive integer.');
        }

        $handover = $this->repository->findByRef($ref, $refId);
        if ($handover === null) {
            throw new NotFoundException(sprintf('No handover found for %s #%d.', $ref->value, $refId));
        }

        if ($handover->isVerified()) {
            throw new InvalidStateException('This handover code has already been verified.');
        }

        // Always check the transaction status, even when verifierId is omitted.
        $context = $this->repository->getReferenceContext($ref, $refId);

        if ($context === null) {
            throw new NotFoundException(sprintf('%s #%d was not found.', $ref->value, $refId));
        }

        if ($context['status'] !== 'AwaitingHandover') {
            throw new InvalidStateException(
                'This transaction is not awaiting handover verification.'
            );
        }

        if ($verifierId !== null && $context['verifier_id'] !== $verifierId) {
            throw new NotOwnerException(
                $ref === RefType::Rental
                    ? 'Only the item owner can verify the rental handover code.'
                    : 'Only the seller can verify the purchase handover code.'
            );
        }

        if (!$handover->matches($code)) {
            return false;
        }

        $this->db->transaction(function () use ($handover, $verifierId): void {
            $this->repository->markVerified((int) $handover->getId(), $verifierId);
        });

        return true;
    }

    /**
     * Retrieves handover details for a given Rental or Purchase reference.
     */
    public function getHandover(RefType|string $refType, int $refId): Handover
    {
        $ref = $this->normalizeRefType($refType);

        if ($refId <= 0) {
            throw new ValidationException('Reference ID must be a positive integer.');
        }

        $handover = $this->repository->findByRef($ref, $refId);
        if ($handover === null) {
            throw new NotFoundException(sprintf('No handover found for %s #%d.', $ref->value, $refId));
        }

        return $handover;
    }

    /**
     * Retrieves a handover together with its transaction context for authorized display.
     *
     * @return array{handover: Handover, context: array<string, mixed>, can_view_code: bool, can_verify: bool}
     */
    public function getAuthorizedHandoverDetail(int $handoverId, int $studentId): array
    {
        $handover = $this->repository->findById($handoverId);

        if ($handover === null) {
            throw new NotFoundException('Handover record not found.');
        }

        $context = $this->repository->getReferenceContext($handover->getRefType(), $handover->getRefId());

        if ($context === null) {
            throw new NotFoundException('Related transaction was not found.');
        }

        $isCodeHolder = $studentId === $context['code_holder_id'];
        $isVerifier = $studentId === $context['verifier_id'];

        if (!$isCodeHolder && !$isVerifier) {
            throw new NotOwnerException('You are not authorized to view this handover.');
        }

        return [
            'handover' => $handover,
            'context' => $context,
            'can_view_code' => $isCodeHolder,
            'can_verify' => $isVerifier
                && !$handover->isVerified()
                && $context['status'] === 'AwaitingHandover',
        ];
    }

    /**
     * Returns all handovers involving the student (without exposing codes in bulk).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getHandoversForStudent(int $studentId): array
    {
        return $this->repository->findByParticipant($studentId);
    }

    /**
     * Returns transactions for the student that are ready for handover scheduling.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getEligibleTransactions(int $studentId): array
    {
        return $this->repository->findEligibleTransactionsWithoutHandover($studentId);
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

    private function isValidDate(string $date): bool
    {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $dt !== false && $dt->format('Y-m-d') === $date;
    }

    private function normalizeTime(string $time): ?string
    {
        $trimmed = trim($time);

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $trimmed, $m) !== 1) {
            return null;
        }

        $seconds = $m[3] ?? '00';

        return sprintf('%s:%s:%s', $m[1], $m[2], $seconds);
    }
}