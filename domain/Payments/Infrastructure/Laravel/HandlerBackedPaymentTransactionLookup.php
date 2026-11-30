<?php

declare(strict_types=1);

namespace Domain\Payments\Infrastructure\Laravel;

use Domain\Payments\Application\Contracts\PaymentTransactionLookup;
use Domain\Payments\Domain\Entities\PaymentTransaction;
use Domain\Payments\Domain\Repositories\PaymentTransactionRepository;
use Domain\Payments\Domain\ValueObjects\PayableType;

/** Reads through the repository's existing `findByPayable` (DBDD §16.1) rather than adding a new query path. */
final class HandlerBackedPaymentTransactionLookup implements PaymentTransactionLookup
{
    public function __construct(private readonly PaymentTransactionRepository $transactions) {}

    public function pendingTransactionFor(string $payableType, int $payableId): ?array
    {
        $transactions = $this->transactions->findByPayable(new PayableType($payableType), $payableId);

        $pending = array_values(array_filter(
            $transactions,
            static fn (PaymentTransaction $transaction): bool => in_array($transaction->status(), ['pending', 'payment_pending_confirmation'], true),
        ));

        if ($pending === []) {
            return null;
        }

        usort($pending, static fn (PaymentTransaction $a, PaymentTransaction $b): int => ($b->id()?->value ?? 0) <=> ($a->id()?->value ?? 0));

        $latest = $pending[0];

        return $this->toArray($latest);
    }

    public function latestTransactionForPurpose(string $payableType, int $payableId, string $purpose): ?array
    {
        $matching = array_values(array_filter(
            $this->transactions->findByPayable(new PayableType($payableType), $payableId),
            static fn (PaymentTransaction $transaction): bool => $transaction->purpose()->value === $purpose,
        ));

        if ($matching === []) {
            return null;
        }

        usort($matching, static fn (PaymentTransaction $a, PaymentTransaction $b): int => ($b->id()?->value ?? 0) <=> ($a->id()?->value ?? 0));

        return $this->toArray($matching[0]);
    }

    public function confirmedTransactionsFor(string $payableType, int $payableId, string $purpose): array
    {
        $matching = array_values(array_filter(
            $this->transactions->findByPayable(new PayableType($payableType), $payableId),
            static fn (PaymentTransaction $transaction): bool => $transaction->purpose()->value === $purpose && $transaction->status() === 'confirmed',
        ));

        usort($matching, static fn (PaymentTransaction $a, PaymentTransaction $b): int => ($a->id()?->value ?? 0) <=> ($b->id()?->value ?? 0));

        return array_map(static fn (PaymentTransaction $transaction): array => [
            'id' => $transaction->id()?->value ?? 0,
            'method' => $transaction->method()->value,
            'amount_minor' => $transaction->amount()->minor,
        ], $matching);
    }

    /** @return array{id: int, status: string, method: string, amount_minor: int, provider_reference: ?string, created_at: ?string, updated_at: ?string} */
    private function toArray(PaymentTransaction $latest): array
    {
        return [
            'id' => $latest->id()?->value ?? 0,
            'status' => $latest->status(),
            'method' => $latest->method()->value,
            'amount_minor' => $latest->amount()->minor,
            'provider_reference' => $latest->providerReference(),
            'created_at' => $latest->createdAt()?->format(DATE_ATOM),
            'updated_at' => $latest->updatedAt()?->format(DATE_ATOM),
        ];
    }
}
