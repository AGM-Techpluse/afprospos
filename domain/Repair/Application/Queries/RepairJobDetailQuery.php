<?php

declare(strict_types=1);

namespace Domain\Repair\Application\Queries;

use Domain\Audit\Infrastructure\Persistence\Eloquent\AuditLogRecord;
use Domain\Collection\Application\Contracts\CollectionCaseLookup;
use Domain\Identity\Application\Contracts\CustomerDirectoryQuery;
use Domain\Inventory\Application\Contracts\InventoryCatalogQuery;
use Domain\Payments\Application\Contracts\PaymentTransactionLookup;
use Domain\Repair\Domain\Repositories\RepairAgreementRepository;
use Domain\Repair\Domain\Repositories\RepairDiagnosisFeeRepository;
use Domain\Repair\Domain\ValueObjects\RepairJobId;
use Domain\Repair\Infrastructure\Persistence\Eloquent\DiagnosisCaseFaultRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\DiagnosisCaseRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\DiagnosisConclusionRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairDiagnosisRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairDownPaymentApprovalRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairFixedFaultRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairJobPhotoRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairJobProblemTagRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairJobRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairPartReservationRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairPaymentApprovalRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairSupplementalQuoteRecord;
use Domain\Shared\Infrastructure\Persistence\Eloquent\StaffRecord;
use Illuminate\Support\Facades\Storage;

/** Full detail: job + diagnoses + part reservations + linked collection case (via Collection's published CollectionCaseLookup contract, never its Eloquent directly — CPNC §4.2). */
final class RepairJobDetailQuery
{
    public function __construct(
        private readonly RepairAgreementRepository $agreements,
        private readonly CollectionCaseLookup $collectionCases,
        private readonly CustomerDirectoryQuery $customers,
        private readonly InventoryCatalogQuery $catalog,
        private readonly PaymentTransactionLookup $payments,
        private readonly RepairDiagnosisFeeRepository $diagnosisFees,
    ) {}

    /**
     * `$viewingStaffId`/`$viewerIsOwner` gate `device_lock_value` — only the
     * job's assigned technician or the Shop Owner ever gets the decrypted
     * passcode/pattern back; everyone else gets `device_lock_present` so the
     * UI can show "set, hidden from you" instead of looking like there's no
     * lock at all.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $repairJobId, ?int $viewingStaffId = null, bool $viewerIsOwner = false): ?array
    {
        $job = RepairJobRecord::query()->find($repairJobId);

        if ($job === null) {
            return null;
        }

        $diagnosisCase = $job->diagnosis_case_id !== null ? DiagnosisCaseRecord::query()->find($job->diagnosis_case_id) : null;
        $diagnosisTechnicianStaffId = $job->diagnosis_technician_staff_id ?? $diagnosisCase?->diagnosis_technician_staff_id;
        $salesRepStaffId = $job->sales_rep_staff_id
            ?? $diagnosisCase?->created_by_staff_id
            ?? $this->createdByStaffIdFromAudit($repairJobId);
        $canViewDeviceLock = $viewerIsOwner || ($viewingStaffId !== null && ($viewingStaffId === $job->technician_staff_id || $viewingStaffId === $diagnosisTechnicianStaffId));

        $diagnoses = RepairDiagnosisRecord::query()
            ->where('repair_job_id', $repairJobId)
            ->orderBy('created_at')
            ->get()
            ->map(static fn (RepairDiagnosisRecord $diagnosis): array => [
                'id' => $diagnosis->id,
                'component' => $diagnosis->component,
                'condition' => $diagnosis->condition,
                'notes' => $diagnosis->notes,
                'diagnosed_by_staff_id' => $diagnosis->diagnosed_by_staff_id,
                'created_at' => $diagnosis->created_at->toIso8601String(),
            ])->all();

        $diagnosisConclusions = DiagnosisConclusionRecord::query()
            ->where('repair_job_id', $repairJobId)
            ->orderBy('created_at')
            ->get()
            ->map(static fn (DiagnosisConclusionRecord $conclusion): array => [
                'id' => $conclusion->id,
                'root_cause' => $conclusion->root_cause,
                'outcome' => $conclusion->outcome,
                'diagnosed_by_staff_id' => $conclusion->diagnosed_by_staff_id,
                'created_at' => $conclusion->created_at->toIso8601String(),
            ])->all();

        $partReservations = RepairPartReservationRecord::query()
            ->where('repair_job_id', $repairJobId)
            ->get()
            ->map(function (RepairPartReservationRecord $reservation) use ($job): array {
                $sku = $this->catalog->find($reservation->sku_id, $job->shop_id);

                return [
                    'id' => $reservation->id,
                    'inventory_item_id' => $reservation->inventory_item_id,
                    'sku_id' => $reservation->sku_id,
                    'sku_code' => $sku['sku_code'] ?? null,
                    'product_name' => $sku['product_name'] ?? null,
                    'quantity' => $reservation->quantity,
                    'status' => $reservation->status,
                    'unit_price_minor' => $reservation->unit_price_minor,
                ];
            })->all();

        $pendingPaymentApproval = RepairPaymentApprovalRecord::query()
            ->where('repair_job_id', $repairJobId)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        $pendingDownPaymentApproval = RepairDownPaymentApprovalRecord::query()
            ->where('repair_job_id', $repairJobId)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        $pendingSupplementalQuote = RepairSupplementalQuoteRecord::query()
            ->where('repair_job_id', $repairJobId)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        $supplementalQuotes = RepairSupplementalQuoteRecord::query()
            ->where('repair_job_id', $repairJobId)
            ->orderBy('id')
            ->get()
            ->map(static fn (RepairSupplementalQuoteRecord $quote): array => [
                'id' => $quote->id,
                'amount_minor' => $quote->amount_minor,
                'reason' => $quote->reason,
                'status' => $quote->status,
                'requested_by_staff_id' => $quote->requested_by_staff_id,
                'decided_at' => $quote->decided_at?->toIso8601String(),
            ])->all();

        $approvedSupplementalMinor = (int) RepairSupplementalQuoteRecord::query()
            ->where('repair_job_id', $repairJobId)
            ->where('status', 'approved')
            ->sum('amount_minor');

        $collectionCase = $this->collectionCases->findLatestBySource('repair_job', $repairJobId);
        $customer = $job->customer_id !== null ? $this->customers->find($job->customer_id) : null;
        $diagnosisFee = $this->diagnosisFee($repairJobId, $job->diagnosis_case_id);
        $quoteTotalMinor = $job->repair_cost_minor !== null
            ? $job->repair_cost_minor + $approvedSupplementalMinor + ($diagnosisFee['outstanding_minor'] ?? 0)
            : null;
        $downPaymentPaidMinor = $this->confirmedPaymentMinor($repairJobId, 'repair_down_payment');
        $downPaymentPaidAt = $this->confirmedPaymentAt($repairJobId, 'repair_down_payment');
        $downPaymentRequiredAt = $job->down_payment_required_minor !== null && $job->down_payment_required_minor > 0
            ? $this->downPaymentRequiredAt($repairJobId)
            : null;
        $finalPaymentPaidMinor = $this->confirmedPaymentMinor($repairJobId, 'repair_final_payment');
        $finalPaymentMethod = $this->confirmedPaymentMethod($repairJobId, 'repair_final_payment');
        $outstandingBalanceMinor = $quoteTotalMinor !== null ? max(0, $quoteTotalMinor - $downPaymentPaidMinor - $finalPaymentPaidMinor) : null;
        $failureSettlement = $this->failureSettlement($job);

        $photos = RepairJobPhotoRecord::query()
            ->where('repair_job_id', $repairJobId)
            ->orderByDesc('created_at')
            ->get()
            ->map(static fn (RepairJobPhotoRecord $photo): array => [
                'id' => $photo->id,
                'url' => Storage::disk('public')->url($photo->path),
                'caption' => $photo->caption,
                'created_at' => $photo->created_at->toIso8601String(),
            ])->all();

        $problemTags = RepairJobProblemTagRecord::query()
            ->where('repair_job_id', $repairJobId)
            ->get()
            ->map(static fn (RepairJobProblemTagRecord $tag): array => ['id' => $tag->id, 'label' => $tag->label_snapshot, 'common_component_id' => $tag->common_component_id])
            ->all();

        $staffIds = array_values(array_unique(array_filter([
            $job->technician_staff_id,
            $diagnosisTechnicianStaffId,
            $salesRepStaffId,
        ])));
        $staffNames = $staffIds !== []
            ? StaffRecord::query()->whereIn('id', $staffIds)->pluck('name', 'id')
            : collect();

        $revealedFaults = $diagnosisCase !== null
            ? DiagnosisCaseFaultRecord::query()
                ->where('diagnosis_case_id', $diagnosisCase->id)
                ->orderBy('id')
                ->get()
                ->map(static fn (DiagnosisCaseFaultRecord $fault): array => [
                    'id' => $fault->id,
                    'device_problem_tag_id' => $fault->device_problem_tag_id,
                    'common_component_id' => $fault->common_component_id,
                    'label' => $fault->label_snapshot,
                    'notes' => $fault->notes,
                ])->all()
            : [];
        $fixedFaults = RepairFixedFaultRecord::query()
            ->where('repair_job_id', $repairJobId)
            ->orderBy('id')
            ->get()
            ->map(static fn (RepairFixedFaultRecord $fault): array => [
                'id' => $fault->id,
                'diagnosis_case_fault_id' => $fault->diagnosis_case_fault_id,
                'device_problem_tag_id' => $fault->device_problem_tag_id,
                'common_component_id' => $fault->common_component_id,
                'label' => $fault->label_snapshot,
                'notes' => $fault->notes,
                'commission_amount_minor' => $fault->commission_amount_minor,
            ])->all();

        return [
            'id' => $job->id,
            'diagnosis_case_id' => $job->diagnosis_case_id,
            'reopened_from_repair_job_id' => $job->reopened_from_repair_job_id,
            'shop_id' => $job->shop_id,
            'customer_id' => $job->customer_id,
            'customer_name' => $customer['name'] ?? null,
            'customer_phone' => $customer['phone'] ?? null,
            'customer_email' => $customer['email'] ?? null,
            'walk_in_name' => $job->walk_in_name,
            'walk_in_phone' => $job->walk_in_phone,
            'walk_in_email' => $job->walk_in_email,
            'device_make' => $job->device_make,
            'device_model' => $job->device_model,
            'device_model_id' => $job->device_model_id,
            'reported_issue' => $job->reported_issue,
            'device_imei_serial' => $job->device_imei_serial,
            'device_lock_type' => $job->device_lock_type,
            'device_lock_present' => $job->device_lock_type !== 'none',
            'device_lock_value' => $canViewDeviceLock ? $job->device_lock_value : null,
            'device_lock_visible_to_you' => $canViewDeviceLock,
            'problem_tags' => $problemTags,
            'technician_staff_id' => $job->technician_staff_id,
            'repair_technician_name' => $job->technician_staff_id !== null ? ($staffNames[$job->technician_staff_id] ?? null) : null,
            'diagnosis_technician_staff_id' => $diagnosisTechnicianStaffId,
            'diagnosis_technician_name' => $diagnosisTechnicianStaffId !== null ? ($staffNames[$diagnosisTechnicianStaffId] ?? null) : null,
            'sales_rep_staff_id' => $salesRepStaffId,
            'sales_rep_name' => $salesRepStaffId !== null ? ($staffNames[$salesRepStaffId] ?? null) : null,
            'labour_charge_minor' => $job->labour_charge_minor,
            'repair_cost_minor' => $job->repair_cost_minor,
            'quote_total_minor' => $quoteTotalMinor,
            'down_payment_required_minor' => $job->down_payment_required_minor,
            'down_payment_required_at' => $downPaymentRequiredAt,
            'down_payment_paid_minor' => $downPaymentPaidMinor,
            'down_payment_paid_at' => $downPaymentPaidAt,
            'final_payment_paid_minor' => $finalPaymentPaidMinor,
            'final_payment_method' => $finalPaymentMethod,
            'outstanding_balance_minor' => $outstandingBalanceMinor,
            'down_payment_deadline_at' => $job->down_payment_deadline_at?->toIso8601String(),
            'repair_deadline_at' => $job->repair_deadline_at?->toIso8601String(),
            'deadline_notified_at' => $job->deadline_notified_at?->toIso8601String(),
            'repair_status' => $job->repair_status,
            'financial_status' => $job->financial_status,
            'estimated_collection_date' => $job->estimated_collection_date?->toDateString(),
            'unrepairable_settlement_state' => $job->unrepairable_settlement_state,
            'resolution_notes' => $job->resolution_notes,
            'failure_service_charge_minor' => $failureSettlement['service_charge_minor'],
            'failure_refund_due_minor' => $failureSettlement['refund_due_minor'],
            'created_at' => $job->created_at->toIso8601String(),
            'diagnoses' => $diagnoses,
            'diagnosis_fee' => $diagnosisFee,
            'special_agreement_note' => $this->agreements->latestNote($repairJobId),
            'diagnosis_conclusions' => $diagnosisConclusions,
            'diagnosis_case' => $diagnosisCase !== null ? [
                'id' => $diagnosisCase->id,
                'status' => $diagnosisCase->status,
                'outcome' => $diagnosisCase->outcome,
            ] : null,
            'revealed_faults' => $revealedFaults,
            'fixed_faults' => $fixedFaults,
            'pending_payment_approval' => $pendingPaymentApproval !== null ? [
                'id' => $pendingPaymentApproval->id,
                'requested_financial_status' => $pendingPaymentApproval->requested_financial_status,
                'amount_minor' => $pendingPaymentApproval->amount_minor,
                'method' => $pendingPaymentApproval->method,
                'requested_by_staff_id' => $pendingPaymentApproval->requested_by_staff_id,
            ] : null,
            'pending_down_payment_approval' => $pendingDownPaymentApproval !== null ? [
                'id' => $pendingDownPaymentApproval->id,
                'amount_minor' => $pendingDownPaymentApproval->amount_minor,
                'method' => $pendingDownPaymentApproval->method,
                'requested_by_staff_id' => $pendingDownPaymentApproval->requested_by_staff_id,
            ] : null,
            'supplemental_quotes' => $supplementalQuotes,
            'pending_supplemental_quote' => $pendingSupplementalQuote !== null ? [
                'id' => $pendingSupplementalQuote->id,
                'amount_minor' => $pendingSupplementalQuote->amount_minor,
                'reason' => $pendingSupplementalQuote->reason,
                'requested_by_staff_id' => $pendingSupplementalQuote->requested_by_staff_id,
            ] : null,
            'part_reservations' => $partReservations,
            'collection_case' => $collectionCase,
            'photos' => $photos,
        ];
    }

    /**
     * The diagnosis fee: what was set, the manager's decision, and whether it has been
     * paid. An approved, unpaid fee is outstanding and is added to the quote total.
     * Checks the repair_job-keyed transaction first; if nothing's confirmed there,
     * falls back to a transaction collected against the originating diagnosis case
     * before this repair job even existed, so a fee paid at intake still shows paid
     * here without a second payment.
     *
     * @return array{amount_minor: int, decision: string, paid: bool, payment_status: ?string, method: ?string, outstanding_minor: int}|null
     */
    private function diagnosisFee(int $repairJobId, ?int $diagnosisCaseId): ?array
    {
        $fee = $this->diagnosisFees->find(new RepairJobId($repairJobId));

        if ($fee === null) {
            return null;
        }

        $transaction = $this->payments->latestTransactionForPurpose('repair_job', $repairJobId, 'repair_diagnosis_fee');

        if (($transaction['status'] ?? null) !== 'confirmed' && $diagnosisCaseId !== null) {
            $caseTransaction = $this->payments->latestTransactionForPurpose('diagnosis_case', $diagnosisCaseId, 'repair_diagnosis_fee');

            if (($caseTransaction['status'] ?? null) === 'confirmed') {
                $transaction = $caseTransaction;
            }
        }

        $paid = $transaction !== null && $transaction['status'] === 'confirmed';
        $outstanding = $fee->decision() === 'approved' && ! $paid;

        return [
            'amount_minor' => $fee->amountMinor(),
            'decision' => $fee->decision(),
            'paid' => $paid,
            'payment_status' => $transaction['status'] ?? null,
            'method' => $transaction['method'] ?? null,
            'outstanding_minor' => $outstanding ? $fee->amountMinor() : 0,
        ];
    }

    private function confirmedPaymentMinor(int $repairJobId, string $purpose): int
    {
        $transaction = $this->payments->latestTransactionForPurpose('repair_job', $repairJobId, $purpose);

        if ($transaction === null || $transaction['status'] !== 'confirmed') {
            return 0;
        }

        return $transaction['amount_minor'];
    }

    private function confirmedPaymentMethod(int $repairJobId, string $purpose): ?string
    {
        $transaction = $this->payments->latestTransactionForPurpose('repair_job', $repairJobId, $purpose);

        if ($transaction === null || $transaction['status'] !== 'confirmed') {
            return null;
        }

        return $transaction['method'] ?? null;
    }

    private function confirmedPaymentAt(int $repairJobId, string $purpose): ?string
    {
        $transaction = $this->payments->latestTransactionForPurpose('repair_job', $repairJobId, $purpose);

        if ($transaction === null || $transaction['status'] !== 'confirmed') {
            return null;
        }

        return $transaction['updated_at'] ?? $transaction['created_at'] ?? null;
    }

    private function downPaymentRequiredAt(int $repairJobId): ?string
    {
        $createdAt = AuditLogRecord::query()
            ->where('module', 'Repair')
            ->where('event_type', 'RepairAuthorized')
            ->where('subject_type', 'repair_job')
            ->where('subject_id', $repairJobId)
            ->latest('id')
            ->value('created_at');

        return $createdAt?->toIso8601String();
    }

    private function createdByStaffIdFromAudit(int $repairJobId): ?int
    {
        $staffId = AuditLogRecord::query()
            ->where('module', 'Repair')
            ->where('event_type', 'RepairJobCreated')
            ->where('subject_type', 'repair_job')
            ->where('subject_id', $repairJobId)
            ->latest('id')
            ->value('actor_staff_id');

        return $staffId !== null ? (int) $staffId : null;
    }

    /** @return array{service_charge_minor: int|null, refund_due_minor: int|null} */
    private function failureSettlement(RepairJobRecord $job): array
    {
        if ($job->failure_service_charge_minor !== null || $job->failure_refund_due_minor !== null) {
            return [
                'service_charge_minor' => $job->failure_service_charge_minor,
                'refund_due_minor' => $job->failure_refund_due_minor,
            ];
        }

        $audit = AuditLogRecord::query()
            ->where('module', 'Repair')
            ->where('event_type', 'RepairFailed')
            ->where('subject_type', 'repair_job')
            ->where('subject_id', $job->id)
            ->latest('id')
            ->first();

        $afterState = is_array($audit?->after_state) ? $audit->after_state : [];

        return [
            'service_charge_minor' => isset($afterState['service_charge_minor']) ? (int) $afterState['service_charge_minor'] : null,
            'refund_due_minor' => isset($afterState['refund_due_minor']) ? (int) $afterState['refund_due_minor'] : null,
        ];
    }
}
