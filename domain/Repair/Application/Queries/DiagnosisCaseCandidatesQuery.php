<?php

declare(strict_types=1);

namespace Domain\Repair\Application\Queries;

use Domain\Identity\Application\Contracts\CustomerDirectoryQuery;
use Domain\Repair\Infrastructure\Persistence\Eloquent\DiagnosisCaseFaultRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\DiagnosisCaseRecord;
use Domain\Shared\Application\DTOs\ActorContext;

/**
 * Returns the set of diagnosed-repairable diagnosis cases visible to the
 * given actor, used to populate the "start from a diagnosis case" picker
 * when creating a new repair job.
 *
 * Batches customer and fault lookups so the list never N+1 regardless of
 * how many cases are returned (capped at 100).
 */
final class DiagnosisCaseCandidatesQuery
{
    public function __construct(private readonly CustomerDirectoryQuery $customers) {}

    /**
     * @return array<int, array{
     *     id: int,
     *     shop_id: int,
     *     customer_name: ?string,
     *     walk_in_name: ?string,
     *     device: string,
     *     device_imei_serial: ?string,
     *     reported_issue: ?string,
     *     faults: list<string>,
     * }>
     */
    public function forActor(ActorContext $actor, ?int $shopId): array
    {
        $cases = DiagnosisCaseRecord::query()
            ->where('status', 'diagnosed')
            ->where('outcome', 'repairable')
            ->when($shopId !== null, fn ($query) => $query->where('shop_id', $shopId))
            ->when(! $actor->isOwner, fn ($query) => $query->whereIn('shop_id', $actor->shopIds))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        // Batched once for up to 100 rows instead of once per row.
        $customers = $this->customers->findMany(
            $cases->pluck('customer_id')->filter()->map(static fn (int $id): int => $id)->all()
        );

        $faultsByCase = DiagnosisCaseFaultRecord::query()
            ->whereIn('diagnosis_case_id', $cases->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('diagnosis_case_id');

        return $cases->map(function (DiagnosisCaseRecord $case) use ($customers, $faultsByCase): array {
            $customer = $case->customer_id !== null ? ($customers[$case->customer_id] ?? null) : null;

            return [
                'id' => $case->id,
                'shop_id' => $case->shop_id,
                'customer_name' => $customer['name'] ?? null,
                'walk_in_name' => $case->walk_in_name,
                'device' => trim($case->device_make.' '.$case->device_model),
                'device_imei_serial' => $case->device_imei_serial,
                'reported_issue' => $case->reported_issue,
                'faults' => ($faultsByCase->get($case->id) ?? collect())->pluck('label_snapshot')->all(),
            ];
        })->all();
    }
}
