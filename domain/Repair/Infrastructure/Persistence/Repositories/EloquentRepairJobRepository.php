<?php

declare(strict_types=1);

namespace Domain\Repair\Infrastructure\Persistence\Repositories;

use Domain\Repair\Domain\Entities\RepairJob;
use Domain\Repair\Domain\Repositories\RepairJobRepository;
use Domain\Repair\Domain\ValueObjects\DeviceModelId;
use Domain\Repair\Domain\ValueObjects\RepairJobId;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairJobRecord;
use Domain\Shared\Domain\ValueObjects\CustomerId;
use Domain\Shared\Domain\ValueObjects\Money;
use Domain\Shared\Domain\ValueObjects\ShopId;
use Domain\Shared\Domain\ValueObjects\StaffId;
use Illuminate\Support\Carbon;

final class EloquentRepairJobRepository implements RepairJobRepository
{
    public function get(RepairJobId $id): RepairJob
    {
        return $this->toDomain(RepairJobRecord::query()->findOrFail($id->value));
    }

    /** Locks the job row (mirrors EloquentSalesCheckoutRepository::lockForUpdate) — the serialization point for authorization-expiry racing a payment confirmation. */
    public function lockForUpdate(RepairJobId $id): RepairJob
    {
        $record = RepairJobRecord::query()->whereKey($id->value)->lockForUpdate()->firstOrFail();

        return $this->toDomain($record);
    }

    public function save(RepairJob $repairJob): RepairJobId
    {
        $attributes = [
            'shop_id' => $repairJob->shopId()->value,
            'customer_id' => $repairJob->customerId()?->value,
            'walk_in_name' => $repairJob->walkInName(),
            'walk_in_phone' => $repairJob->walkInPhone(),
            'walk_in_email' => $repairJob->walkInEmail(),
            'device_make' => $repairJob->deviceMake(),
            'device_model' => $repairJob->deviceModel(),
            'device_model_id' => $repairJob->deviceModelId()?->value,
            'reported_issue' => $repairJob->reportedIssue(),
            'device_imei_serial' => $repairJob->deviceImeiSerial(),
            'device_lock_type' => $repairJob->deviceLockType(),
            'device_lock_value' => $repairJob->deviceLockValue(),
            'technician_staff_id' => $repairJob->technicianStaffId()?->value,
            'sales_rep_staff_id' => $repairJob->salesRepStaffId()?->value,
            'diagnosis_technician_staff_id' => $repairJob->diagnosisTechnicianStaffId()?->value,
            'labour_charge_minor' => $repairJob->labourCharge()?->minor,
            'repair_cost_minor' => $repairJob->repairCost()?->minor,
            'down_payment_required_minor' => $repairJob->downPaymentRequired()?->minor,
            'down_payment_deadline_at' => $repairJob->downPaymentDeadlineAt(),
            'repair_deadline_at' => $repairJob->repairDeadlineAt(),
            'deadline_notified_at' => $repairJob->deadlineNotifiedAt(),
            'repair_status' => $repairJob->status(),
            'financial_status' => $repairJob->financialStatus(),
            'estimated_collection_date' => $repairJob->estimatedCollectionDate(),
            'unrepairable_settlement_state' => $repairJob->unrepairableSettlementState(),
            'resolution_notes' => $repairJob->resolutionNotes(),
            'failure_service_charge_minor' => $repairJob->failureServiceCharge()?->minor,
            'failure_refund_due_minor' => $repairJob->failureRefundDue()?->minor,
        ];

        if ($repairJob->id() === null) {
            $record = RepairJobRecord::query()->create($attributes);
        } else {
            $record = RepairJobRecord::query()->findOrFail($repairJob->id()->value);
            $record->update($attributes);
        }

        return new RepairJobId($record->id);
    }

    /** Narrow raw-column read — diagnosis_case_id isn't on the RepairJob aggregate itself (it's written directly to the row by DiagnosisCasesController::createRepair()'s own raw-update step), so a full entity round-trip isn't needed to read it back. */
    public function findDiagnosisCaseId(RepairJobId $id): ?int
    {
        return RepairJobRecord::query()->whereKey($id->value)->value('diagnosis_case_id');
    }

    public function findExpirableAuthorizationIds(int $limit): array
    {
        return RepairJobRecord::query()
            ->where(function ($query): void {
                $query->where(function ($inner): void {
                    $inner->where('repair_status', 'awaiting_authorization')
                        ->where('down_payment_deadline_at', '<=', Carbon::now());
                })->orWhere('repair_status', 'payment_overdue');
            })
            ->orderBy('down_payment_deadline_at')
            ->limit($limit)
            ->pluck('id')
            ->all();
    }

    public function findElapsedDeadlineIds(int $limit): array
    {
        return RepairJobRecord::query()
            ->whereNotNull('repair_deadline_at')
            ->where('repair_deadline_at', '<=', Carbon::now())
            ->whereNull('deadline_notified_at')
            ->whereNotIn('repair_status', ['completed', 'unrepairable', 'cancelled', 'expired_cancelled'])
            ->orderBy('repair_deadline_at')
            ->limit($limit)
            ->pluck('id')
            ->all();
    }

    private function toDomain(RepairJobRecord $record): RepairJob
    {
        return RepairJob::reconstitute(
            new RepairJobId($record->id),
            new ShopId($record->shop_id),
            $record->customer_id !== null ? new CustomerId($record->customer_id) : null,
            $record->device_make,
            $record->device_model,
            $record->reported_issue,
            $record->device_imei_serial,
            $record->device_lock_type,
            $record->device_lock_value,
            $record->technician_staff_id !== null ? new StaffId($record->technician_staff_id) : null,
            $record->labour_charge_minor !== null ? new Money($record->labour_charge_minor) : null,
            $record->repair_cost_minor !== null ? new Money($record->repair_cost_minor) : null,
            $record->down_payment_required_minor !== null ? new Money($record->down_payment_required_minor) : null,
            $record->down_payment_deadline_at?->toDateTimeImmutable(),
            $record->repair_status,
            $record->financial_status,
            $record->estimated_collection_date?->toDateTimeImmutable(),
            $record->unrepairable_settlement_state,
            $record->resolution_notes,
            $record->failure_service_charge_minor !== null ? new Money($record->failure_service_charge_minor) : null,
            $record->failure_refund_due_minor !== null ? new Money($record->failure_refund_due_minor) : null,
            $record->walk_in_name,
            $record->walk_in_phone,
            $record->walk_in_email,
            $record->device_model_id !== null ? new DeviceModelId($record->device_model_id) : null,
            $record->sales_rep_staff_id !== null ? new StaffId($record->sales_rep_staff_id) : null,
            $record->diagnosis_technician_staff_id !== null ? new StaffId($record->diagnosis_technician_staff_id) : null,
            $record->repair_deadline_at?->toDateTimeImmutable(),
            $record->deadline_notified_at?->toDateTimeImmutable(),
        );
    }
}
