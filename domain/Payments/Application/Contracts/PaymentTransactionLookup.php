<?php

declare(strict_types=1);

namespace Domain\Payments\Application\Contracts;

/**
 * Published cross-module read contract (mirrors `PaymentInitiationService`'s
 * role): lets another module check "is there already a payment in flight
 * for my payable" without depending on Payments' Domain/Infrastructure
 * internals or Eloquent models directly (CPNC §4.2).
 */
interface PaymentTransactionLookup
{
    /**
     * The most recent not-yet-settled transaction for a payable, or null.
     * "Pending" here means `pending`/`payment_pending_confirmation` — the
     * states a caller still needs to reconcile against, not a terminal one.
     *
     * @return array{id: int, status: string, method: string, amount_minor: int, provider_reference: ?string, created_at: ?string, updated_at: ?string}|null
     */
    public function pendingTransactionFor(string $payableType, int $payableId): ?array;

    /**
     * The most recent transaction of one purpose for a payable, whatever its status —
     * lets a module show "paid" or "awaiting payment" for a charge it asked for.
     *
     * @return array{id: int, status: string, method: string, amount_minor: int, provider_reference: ?string, created_at: ?string, updated_at: ?string}|null
     */
    public function latestTransactionForPurpose(string $payableType, int $payableId, string $purpose): ?array;

    /**
     * Every confirmed transaction of one purpose for a payable, oldest first — lets a
     * caller sum "how much has actually been collected so far" across one or more
     * payments (a split paid at once, or several partial payments collected over
     * time), the same way Repair sums its own down-payment/final-payment rows.
     *
     * @return array<int, array{id: int, method: string, amount_minor: int}>
     */
    public function confirmedTransactionsFor(string $payableType, int $payableId, string $purpose): array;
}
