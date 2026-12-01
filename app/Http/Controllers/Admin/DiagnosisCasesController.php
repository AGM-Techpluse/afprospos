<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\FlashesToast;
use App\Http\Requests\Admin\Repairs\CollectDiagnosisFeeRequest;
use App\Http\Requests\Admin\Repairs\CreateDiagnosisCaseRequest;
use App\Http\Requests\Admin\Repairs\CreateRepairFromDiagnosisRequest;
use App\Http\Requests\Admin\Repairs\SaveDiagnosisCaseResultRequest;
use Domain\Identity\Application\Contracts\CustomerDirectoryQuery;
use Domain\Identity\Application\Contracts\CustomerDirectoryService;
use Domain\Identity\Application\Queries\StaffDirectoryQuery;
use Domain\Payments\Application\Commands\InitiatePaymentCommand;
use Domain\Payments\Application\Contracts\PaymentInitiationService;
use Domain\Payments\Application\Contracts\PaymentTransactionLookup;
use Domain\Repair\Application\Commands\AddRevealedFaultCommand;
use Domain\Repair\Application\Commands\AssignDiagnosisSalesRepCommand;
use Domain\Repair\Application\Commands\AssignDiagnosisTechnicianCommand;
use Domain\Repair\Application\Commands\AssignTechnicianCommand;
use Domain\Repair\Application\Commands\CreateRepairJobCommand;
use Domain\Repair\Application\Commands\SetDiagnosisFeeCommand;
use Domain\Repair\Application\Handlers\AddRevealedFaultHandler;
use Domain\Repair\Application\Handlers\AssignDiagnosisSalesRepHandler;
use Domain\Repair\Application\Handlers\AssignDiagnosisTechnicianHandler;
use Domain\Repair\Application\Handlers\AssignTechnicianHandler;
use Domain\Repair\Application\Handlers\CreateRepairJobHandler;
use Domain\Repair\Application\Handlers\SetDiagnosisFeeHandler;
use Domain\Repair\Application\Queries\CommonComponentCatalogQuery;
use Domain\Repair\Application\Queries\DeviceCatalogQuery;
use Domain\Repair\Infrastructure\Persistence\Eloquent\DiagnosisCaseFaultRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\DiagnosisCasePhotoRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\DiagnosisCaseRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairJobPhotoRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairJobProblemTagRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairJobRecord;
use Domain\Shared\Application\DTOs\ActorContext;
use Domain\Shared\Domain\Exceptions\DomainException;
use Domain\Shared\Infrastructure\Persistence\Eloquent\StaffRecord;
use Domain\Shop\Application\Queries\ShopDirectoryQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class DiagnosisCasesController
{
    use FlashesToast;

    public function __construct(
        private readonly ShopDirectoryQuery $shops,
        private readonly CustomerDirectoryQuery $customers,
        private readonly CustomerDirectoryService $customerDirectory,
        private readonly StaffDirectoryQuery $staff,
        private readonly DeviceCatalogQuery $deviceCatalog,
        private readonly CommonComponentCatalogQuery $commonComponents,
        private readonly CreateRepairJobHandler $createRepairJob,
        private readonly AssignTechnicianHandler $assignTechnician,
        private readonly SetDiagnosisFeeHandler $setDiagnosisFee,
        private readonly AssignDiagnosisTechnicianHandler $assignDiagnosisTechnician,
        private readonly AssignDiagnosisSalesRepHandler $assignDiagnosisSalesRep,
        private readonly AddRevealedFaultHandler $addRevealedFault,
        private readonly PaymentInitiationService $paymentInitiation,
        private readonly PaymentTransactionLookup $paymentLookup,
    ) {}

    /** System-wide — ignores device scope entirely, so a fault that recurs across many devices is findable regardless of which case opened it. */
    public function searchFaults(Request $request): JsonResponse
    {
        $term = $request->string('q')->toString();

        return response()->json([
            'results' => $this->deviceCatalog->searchFaults($term !== '' ? $term : null),
        ]);
    }

    /** A technician-typed "unique revealed fault" not yet in the catalog — joins it (type-level, scoped to this case's own device type) so it's findable from a future case too. */
    public function addRevealedFault(Request $request, int $diagnosisCase): JsonResponse
    {
        $actor = app(ActorContext::class);
        $case = DiagnosisCaseRecord::query()->findOrFail($diagnosisCase);
        abort_unless($actor->canAccessShop($case->shop_id), 403);

        $label = trim($request->string('label')->toString());

        if ($label === '') {
            throw ValidationException::withMessages(['label' => 'A label is required.']);
        }

        $result = $this->addRevealedFault->handle(new AddRevealedFaultCommand(
            diagnosisCaseId: $diagnosisCase,
            label: $label,
            addedByStaffId: $actor->staffId->value,
        ));

        return response()->json(['fault' => $result]);
    }

    public function index(Request $request): Response
    {
        $actor = app(ActorContext::class);
        $shopId = $request->has('shop_id') ? ($request->integer('shop_id') ?: null) : $actor->activeShopId;
        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();
        $outcome = $request->string('outcome')->toString();
        abort_if($shopId !== null && ! $actor->canAccessShop($shopId), 403);

        $customerIds = $search !== ''
            ? collect($this->customers->search($search, 50))->pluck('id')->map(static fn (int $id): int => $id)->all()
            : [];

        $query = DiagnosisCaseRecord::query()
            ->when($shopId !== null, fn ($query) => $query->where('shop_id', $shopId))
            ->when(! $actor->isOwner, fn ($query) => $query->whereIn('shop_id', $actor->shopIds))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($outcome !== '', fn ($query) => $query->where('outcome', $outcome))
            ->when($search !== '', function ($query) use ($search, $customerIds): void {
                $query->where(function ($query) use ($search, $customerIds): void {
                    $query->where('device_make', 'like', "%{$search}%")
                        ->orWhere('device_model', 'like', "%{$search}%")
                        ->orWhere('device_imei_serial', 'like', "%{$search}%")
                        ->orWhere('reported_issue', 'like', "%{$search}%")
                        ->orWhereIn(
                            'id',
                            DiagnosisCaseFaultRecord::query()
                                ->select('diagnosis_case_id')
                                ->where('label_snapshot', 'like', "%{$search}%")
                        );

                    if ($customerIds !== []) {
                        $query->orWhereIn('customer_id', $customerIds);
                    }
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $cases = $query->paginate(15)->withQueryString();
        $items = collect($cases->items());
        $caseIds = $items->pluck('id')->all();
        $customers = $this->customers->findMany(
            $items->pluck('customer_id')->filter()->map(static fn (int $id): int => $id)->all()
        );

        // Batched once for the whole page instead of once per row inside summary() —
        // this loop used to run 2 extra queries per case (up to 15 per page).
        $faultsByCase = DiagnosisCaseFaultRecord::query()
            ->whereIn('diagnosis_case_id', $caseIds)
            ->orderBy('id')
            ->get()
            ->groupBy('diagnosis_case_id');

        $openRepairsByCase = RepairJobRecord::query()
            ->whereIn('diagnosis_case_id', $caseIds)
            ->whereNotIn('repair_status', ['completed', 'unrepairable', 'expired_cancelled', 'cancelled'])
            ->orderByDesc('id')
            ->get()
            ->groupBy('diagnosis_case_id');

        return Inertia::render('Admin/DiagnosisCases/Index', [
            'cases' => [
                'data' => $items->map(fn (DiagnosisCaseRecord $case): array => $this->summary($case, $customers, $faultsByCase, $openRepairsByCase))->all(),
                'current_page' => $cases->currentPage(),
                'last_page' => $cases->lastPage(),
                'per_page' => $cases->perPage(),
                'total' => $cases->total(),
            ],
            'filters' => ['search' => $search, 'status' => $status, 'outcome' => $outcome, 'shop_id' => $shopId],
        ]);
    }

    public function create(): Response
    {
        $actor = app(ActorContext::class);
        $shopId = $actor->activeShopId ?? ($actor->shopIds[0] ?? null);

        return Inertia::render('Admin/DiagnosisCases/Create', [
            'deviceCatalog' => $this->deviceCatalog->structure(),
            'commonComponents' => $this->commonComponents->list(),
            'technicians' => $shopId !== null ? $this->technicians($shopId) : [],
            'salesReps' => $shopId !== null ? $this->salesReps($shopId) : [],
        ]);
    }

    public function technicianOptions(Request $request): JsonResponse
    {
        $shopId = $request->integer('shop_id');
        $actor = app(ActorContext::class);

        abort_if($shopId < 1, 422);
        abort_unless($actor->canAccessShop($shopId), 403);

        return response()->json(['technicians' => $this->technicians($shopId)]);
    }

    public function salesRepOptions(Request $request): JsonResponse
    {
        $shopId = $request->integer('shop_id');
        $actor = app(ActorContext::class);

        abort_if($shopId < 1, 422);
        abort_unless($actor->canAccessShop($shopId), 403);

        return response()->json(['salesReps' => $this->salesReps($shopId)]);
    }

    public function store(CreateDiagnosisCaseRequest $request): RedirectResponse
    {
        $actor = app(ActorContext::class);
        $shopId = $request->integer('shop_id');
        abort_unless($actor->canAccessShop($shopId), 403);

        $technicianId = $request->integer('diagnosis_technician_staff_id') ?: null;
        $this->validateTechnicianForShop($technicianId, $shopId);

        $salesRepId = $request->integer('sales_rep_staff_id') ?: null;
        $this->validateSalesRepForShop($salesRepId, $shopId);

        $walkInName = $request->string('walk_in_name')->toString() ?: null;
        $walkInPhone = $request->string('walk_in_phone')->toString() ?: null;
        $walkInEmail = $request->string('walk_in_email')->toString() ?: null;

        // A walk-in's contact details become a real (passwordless) customer record too — purely so they're findable on a later visit; this case's own customer_id is left exactly as given, never silently repointed at the new record.
        if (! $request->filled('customer_id') && $walkInName !== null && $walkInPhone !== null) {
            $this->customerDirectory->findOrCreateWalkIn($walkInName, $walkInPhone, $walkInEmail);
        }

        $case = DiagnosisCaseRecord::query()->create([
            'shop_id' => $shopId,
            'customer_id' => $request->integer('customer_id') ?: null,
            'walk_in_name' => $walkInName,
            'walk_in_phone' => $walkInPhone,
            'walk_in_email' => $walkInEmail,
            'device_model_id' => $request->integer('device_model_id') ?: null,
            'diagnosis_technician_staff_id' => $technicianId,
            'sales_rep_staff_id' => $salesRepId,
            'created_by_staff_id' => $actor->staffId->value,
            'device_make' => $request->string('device_make')->toString(),
            'device_model' => $request->string('device_model')->toString(),
            'reported_issue' => $request->string('reported_issue')->toString() ?: null,
            'device_imei_serial' => $request->string('device_imei_serial')->toString() ?: null,
            'device_lock_type' => $request->string('device_lock_type')->toString() ?: 'none',
            'device_lock_value' => $request->string('device_lock_value')->toString() ?: null,
        ]);

        foreach ($request->array('revealed_faults') as $fault) {
            $label = trim((string) ($fault['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            DiagnosisCaseFaultRecord::query()->create([
                'diagnosis_case_id' => $case->id,
                'device_problem_tag_id' => isset($fault['device_problem_tag_id']) ? (int) $fault['device_problem_tag_id'] : null,
                'common_component_id' => isset($fault['common_component_id']) ? (int) $fault['common_component_id'] : null,
                'label_snapshot' => $label,
                'notes' => isset($fault['notes']) && trim((string) $fault['notes']) !== '' ? trim((string) $fault['notes']) : null,
            ]);
        }

        // Captured at intake, alongside the reported issue — so the case starts with a picture of the device, not just a description of it.
        if ($request->hasFile('photo')) {
            DiagnosisCasePhotoRecord::query()->create([
                'diagnosis_case_id' => $case->id,
                'path' => $request->file('photo')->store('diagnosis-cases', 'public'),
                'caption' => null,
                'uploaded_by_staff_id' => $actor->staffId->value,
            ]);
        }

        $this->flashSuccess('Diagnosis case created');

        return redirect()->route('admin.diagnosis-cases.show', ['diagnosisCase' => $case->id]);
    }

    public function show(int $diagnosisCase): Response
    {
        $actor = app(ActorContext::class);
        $case = DiagnosisCaseRecord::query()->findOrFail($diagnosisCase);
        abort_unless($actor->canAccessShop($case->shop_id), 403);

        return Inertia::render('Admin/DiagnosisCases/Show', [
            'diagnosisCase' => $this->detail($case, $actor),
            'shop' => $this->shops->find($case->shop_id),
            'technicians' => $this->technicians($case->shop_id),
            'salesReps' => $this->salesReps($case->shop_id),
            'relatedRepairs' => $this->relatedRepairs($case->id),
        ]);
    }

    public function assignTechnician(Request $request, int $diagnosisCase): RedirectResponse
    {
        $request->validate(['diagnosis_technician_staff_id' => ['required', 'integer', 'exists:staff,id']]);
        $actor = app(ActorContext::class);
        $case = DiagnosisCaseRecord::query()->findOrFail($diagnosisCase);
        abort_unless($actor->canAccessShop($case->shop_id), 403);
        $this->validateTechnicianForShop($request->integer('diagnosis_technician_staff_id'), $case->shop_id);

        try {
            $this->assignDiagnosisTechnician->handle(new AssignDiagnosisTechnicianCommand(
                diagnosisCaseId: $diagnosisCase,
                technicianStaffId: $request->integer('diagnosis_technician_staff_id'),
                assignedByStaffId: $actor->staffId->value,
            ));
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['diagnosis_technician_staff_id' => $exception->getMessage()]);
        }

        $this->flashSuccess('Diagnosis technician assigned');

        return redirect()->back();
    }

    public function assignSalesRep(Request $request, int $diagnosisCase): RedirectResponse
    {
        $request->validate(['sales_rep_staff_id' => ['required', 'integer', 'exists:staff,id']]);
        $actor = app(ActorContext::class);
        $case = DiagnosisCaseRecord::query()->findOrFail($diagnosisCase);
        abort_unless($actor->canAccessShop($case->shop_id), 403);
        $salesRepId = $request->integer('sales_rep_staff_id');
        $this->validateSalesRepForShop($salesRepId, $case->shop_id);

        try {
            $this->assignDiagnosisSalesRep->handle(new AssignDiagnosisSalesRepCommand(
                diagnosisCaseId: $diagnosisCase,
                salesRepStaffId: $salesRepId,
                assignedByStaffId: $actor->staffId->value,
            ));
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['sales_rep_staff_id' => $exception->getMessage()]);
        }

        $this->flashSuccess('Sales rep assigned');

        return redirect()->back();
    }

    public function saveResult(SaveDiagnosisCaseResultRequest $request, int $diagnosisCase): RedirectResponse
    {
        $actor = app(ActorContext::class);
        $case = DiagnosisCaseRecord::query()->findOrFail($diagnosisCase);
        abort_unless($actor->canAccessShop($case->shop_id), 403);

        DB::transaction(function () use ($case, $request): void {
            $case->update([
                'status' => 'diagnosed',
                'outcome' => $request->string('outcome')->toString(),
                'diagnosis_notes' => $request->string('diagnosis_notes')->toString() ?: null,
                'diagnosis_fee_minor' => $request->filled('diagnosis_fee_minor') ? $request->integer('diagnosis_fee_minor') : null,
                'diagnosed_at' => Carbon::now(),
            ]);

            DiagnosisCaseFaultRecord::query()->where('diagnosis_case_id', $case->id)->delete();
            foreach ($request->array('revealed_faults') as $fault) {
                $label = trim((string) ($fault['label'] ?? ''));
                if ($label === '') {
                    continue;
                }

                DiagnosisCaseFaultRecord::query()->create([
                    'diagnosis_case_id' => $case->id,
                    'device_problem_tag_id' => isset($fault['device_problem_tag_id']) ? (int) $fault['device_problem_tag_id'] : null,
                    'common_component_id' => isset($fault['common_component_id']) ? (int) $fault['common_component_id'] : null,
                    'label_snapshot' => $label,
                    'notes' => isset($fault['notes']) && trim((string) $fault['notes']) !== '' ? trim((string) $fault['notes']) : null,
                ]);
            }
        });

        $this->flashSuccess('Diagnosis saved');

        return redirect()->back();
    }

    /**
     * Collects the diagnosis fee against the case itself, before any repair
     * job exists — mirrors how a sales_checkout is paid before the Sale
     * aggregate exists. Only available while the case hasn't yet been
     * converted (RepairJobDetailQuery::diagnosisFee() checks this same
     * diagnosis_case-keyed transaction as a fallback so a pre-paid fee
     * shows as paid on the resulting repair job without a second payment).
     */
    public function collectFee(CollectDiagnosisFeeRequest $request, int $diagnosisCase): RedirectResponse
    {
        $actor = app(ActorContext::class);
        $case = DiagnosisCaseRecord::query()->findOrFail($diagnosisCase);
        abort_unless($actor->canAccessShop($case->shop_id), 403);

        if ($case->diagnosis_fee_minor === null) {
            throw ValidationException::withMessages(['method' => 'This diagnosis case has no fee set yet.']);
        }

        if ($case->status !== 'diagnosed') {
            throw ValidationException::withMessages(['method' => 'The diagnosis fee can only be collected while the case is still diagnosed and not yet converted to a repair.']);
        }

        $existing = $this->paymentLookup->latestTransactionForPurpose('diagnosis_case', $case->id, 'repair_diagnosis_fee');

        if (($existing['status'] ?? null) === 'confirmed') {
            throw ValidationException::withMessages(['method' => 'The diagnosis fee has already been paid.']);
        }

        $this->paymentInitiation->initiate(new InitiatePaymentCommand(
            payableType: 'diagnosis_case',
            payableId: $case->id,
            purpose: 'repair_diagnosis_fee',
            method: $request->string('method')->toString(),
            amountMinor: $case->diagnosis_fee_minor,
            initiatedByStaffId: $actor->staffId->value,
        ));

        $this->flashSuccess('Diagnosis fee collected');

        return redirect()->back();
    }

    public function createRepair(CreateRepairFromDiagnosisRequest $request, int $diagnosisCase): RedirectResponse
    {
        $actor = app(ActorContext::class);
        $case = DiagnosisCaseRecord::query()->findOrFail($diagnosisCase);
        abort_unless($actor->canAccessShop($case->shop_id), 403);

        $openRepair = RepairJobRecord::query()
            ->where('diagnosis_case_id', $case->id)
            ->whereNotIn('repair_status', ['completed', 'unrepairable', 'expired_cancelled', 'cancelled'])
            ->latest('id')
            ->first();

        if ($openRepair !== null) {
            throw ValidationException::withMessages(['status' => 'This diagnosis already has an open repair work order. Close it before opening another one.']);
        }

        $hasCompletedRepair = RepairJobRecord::query()
            ->where('diagnosis_case_id', $case->id)
            ->where('repair_status', 'completed')
            ->exists();

        if ($case->status !== 'diagnosed' && ! $hasCompletedRepair) {
            throw ValidationException::withMessages(['status' => 'Save the diagnosis before creating a repair work order.']);
        }

        $faults = DiagnosisCaseFaultRecord::query()
            ->where('diagnosis_case_id', $case->id)
            ->when(count($request->array('fault_ids')) > 0, fn ($query) => $query->whereIn('id', array_map('intval', $request->array('fault_ids'))))
            ->get();

        $problemTagIds = $faults->pluck('device_problem_tag_id')->filter()->unique()->values()->all();

        $repairTechnicianId = $request->exists('repair_technician_staff_id')
            ? ($request->integer('repair_technician_staff_id') ?: null)
            : $case->diagnosis_technician_staff_id;

        if ($request->exists('repair_technician_staff_id')) {
            $this->validateTechnicianForShop($repairTechnicianId, $case->shop_id, 'repair_technician_staff_id');
        }

        $salesRepId = $request->exists('sales_rep_staff_id')
            ? ($request->integer('sales_rep_staff_id') ?: null)
            : $case->sales_rep_staff_id;

        if ($request->exists('sales_rep_staff_id')) {
            $this->validateSalesRepForShop($salesRepId, $case->shop_id);
        }

        $repairId = $this->createRepairJob->handle(new CreateRepairJobCommand(
            shopId: $case->shop_id,
            customerId: $case->customer_id,
            walkInName: $case->walk_in_name,
            walkInPhone: $case->walk_in_phone,
            walkInEmail: $case->walk_in_email,
            deviceMake: $case->device_make,
            deviceModel: $case->device_model,
            reportedIssue: $case->reported_issue,
            deviceImeiSerial: $case->device_imei_serial,
            deviceLockType: $case->device_lock_type,
            deviceLockValue: $case->device_lock_value,
            problemTagIds: $problemTagIds,
            labourChargeMinor: null,
            createdByStaffId: $actor->staffId->value,
            deviceModelId: $case->device_model_id,
            salesRepStaffId: $salesRepId,
            diagnosisTechnicianStaffId: $case->diagnosis_technician_staff_id,
        ));

        RepairJobRecord::query()->whereKey($repairId)->update([
            'diagnosis_case_id' => $case->id,
            'reopened_from_repair_job_id' => $request->integer('reopened_from_repair_job_id') ?: null,
            'repair_status' => 'awaiting_authorization',
        ]);

        if ($repairTechnicianId !== null) {
            $this->assignTechnician->handle(new AssignTechnicianCommand(
                repairJobId: $repairId,
                technicianStaffId: $repairTechnicianId,
                assignedByStaffId: $actor->staffId->value,
            ));
        }

        if ($case->diagnosis_fee_minor !== null) {
            $this->setDiagnosisFee->handle(new SetDiagnosisFeeCommand(
                repairJobId: $repairId,
                amountMinor: $case->diagnosis_fee_minor,
                setByStaffId: $actor->staffId->value,
            ));
        }

        foreach ($faults as $fault) {
            if ($fault->device_problem_tag_id === null) {
                RepairJobProblemTagRecord::query()->create([
                    'repair_job_id' => $repairId,
                    'device_problem_tag_id' => null,
                    'common_component_id' => $fault->common_component_id,
                    'label_snapshot' => $fault->label_snapshot,
                ]);
            }
        }

        // Same stored file, no re-upload — so a photo captured at diagnosis intake keeps appearing on the resulting repair job's own gallery.
        foreach (DiagnosisCasePhotoRecord::query()->where('diagnosis_case_id', $case->id)->get() as $photo) {
            RepairJobPhotoRecord::query()->create([
                'repair_job_id' => $repairId,
                'path' => $photo->path,
                'caption' => $photo->caption,
                'uploaded_by_staff_id' => $photo->uploaded_by_staff_id,
            ]);
        }

        $case->update(['status' => 'called_up']);
        $this->flashSuccess('Repair work order created from diagnosis');

        return redirect()->route('admin.repairs.show', ['repair' => $repairId]);
    }

    public function docket(int $diagnosisCase): Response
    {
        $actor = app(ActorContext::class);
        $case = DiagnosisCaseRecord::query()->findOrFail($diagnosisCase);
        abort_unless($actor->canAccessShop($case->shop_id), 403);

        return Inertia::render('Admin/DiagnosisCases/Docket', [
            'diagnosisCase' => $this->detail($case, $actor),
            'shop' => $this->shops->find($case->shop_id),
        ]);
    }

    /**
     * $faultsByCase/$openRepairsByCase let a page-of-cases caller (index())
     * pre-batch both in one query each instead of paying 2 extra queries
     * per row here — left null for a single-case caller (detail()), which
     * falls back to querying just the one case it actually needs.
     *
     * @param  array<int, array{id: int, name: string, email: ?string, phone: string, notification_preferences: array<string, bool>, marketing_opt_out: bool}>  $customers
     * @return array<string, mixed>
     */
    private function summary(DiagnosisCaseRecord $case, array $customers = [], ?Collection $faultsByCase = null, ?Collection $openRepairsByCase = null): array
    {
        $customer = $case->customer_id !== null ? ($customers[$case->customer_id] ?? $this->customers->find($case->customer_id)) : null;

        $openRepair = $openRepairsByCase !== null
            ? $openRepairsByCase->get($case->id)?->first()
            : RepairJobRecord::query()
                ->where('diagnosis_case_id', $case->id)
                ->whereNotIn('repair_status', ['completed', 'unrepairable', 'expired_cancelled', 'cancelled'])
                ->latest('id')
                ->first();

        $faults = $faultsByCase !== null
            ? ($faultsByCase->get($case->id) ?? collect())->pluck('label_snapshot')->all()
            : DiagnosisCaseFaultRecord::query()
                ->where('diagnosis_case_id', $case->id)
                ->orderBy('id')
                ->pluck('label_snapshot')
                ->all();

        return [
            'id' => $case->id,
            'shop_id' => $case->shop_id,
            'customer_name' => $customer['name'] ?? null,
            'walk_in_name' => $case->walk_in_name,
            'device' => trim($case->device_make.' '.$case->device_model),
            'device_imei_serial' => $case->device_imei_serial,
            'status' => $case->status,
            'outcome' => $case->outcome,
            'open_repair_id' => $openRepair?->id,
            'open_repair_status' => $openRepair?->repair_status,
            'created_at' => $case->created_at->toIso8601String(),
            'faults' => $faults,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(DiagnosisCaseRecord $case, ActorContext $actor): array
    {
        $customer = $case->customer_id !== null ? $this->customers->find($case->customer_id) : null;
        $canViewDeviceLock = $actor->isOwner || $actor->staffId->value === $case->diagnosis_technician_staff_id;

        return [
            ...$this->summary($case),
            'customer_id' => $case->customer_id,
            'customer_phone' => $customer['phone'] ?? null,
            'customer_email' => $customer['email'] ?? null,
            'walk_in_phone' => $case->walk_in_phone,
            'walk_in_email' => $case->walk_in_email,
            'device_make' => $case->device_make,
            'device_model' => $case->device_model,
            'reported_issue' => $case->reported_issue,
            'device_lock_type' => $case->device_lock_type,
            'device_lock_present' => $case->device_lock_type !== 'none',
            'device_lock_value' => $canViewDeviceLock ? $case->device_lock_value : null,
            'device_lock_visible_to_you' => $canViewDeviceLock,
            'diagnosis_technician_staff_id' => $case->diagnosis_technician_staff_id,
            'sales_rep_staff_id' => $case->sales_rep_staff_id,
            'sales_rep_name' => $case->sales_rep_staff_id !== null
                ? StaffRecord::query()->whereKey($case->sales_rep_staff_id)->value('name')
                : null,
            'diagnosis_notes' => $case->diagnosis_notes,
            'diagnosis_fee_minor' => $case->diagnosis_fee_minor,
            'diagnosis_fee_paid' => $this->diagnosisFeePaid($case),
            'diagnosis_fee_payment_method' => $this->diagnosisFeePaymentMethod($case),
            'diagnosed_at' => $case->diagnosed_at?->toIso8601String(),
            'revealed_faults' => DiagnosisCaseFaultRecord::query()
                ->where('diagnosis_case_id', $case->id)
                ->orderBy('id')
                ->get()
                ->map(static fn (DiagnosisCaseFaultRecord $fault): array => [
                    'id' => $fault->id,
                    'device_problem_tag_id' => $fault->device_problem_tag_id,
                    'common_component_id' => $fault->common_component_id,
                    'label' => $fault->label_snapshot,
                    'notes' => $fault->notes,
                ])->all(),
            'photos' => DiagnosisCasePhotoRecord::query()
                ->where('diagnosis_case_id', $case->id)
                ->orderByDesc('created_at')
                ->get()
                ->map(static fn (DiagnosisCasePhotoRecord $photo): array => [
                    'id' => $photo->id,
                    'url' => Storage::disk('public')->url($photo->path),
                    'caption' => $photo->caption,
                ])->all(),
        ];
    }

    private function diagnosisFeePaid(DiagnosisCaseRecord $case): bool
    {
        if ($case->diagnosis_fee_minor === null) {
            return false;
        }

        $transaction = $this->paymentLookup->latestTransactionForPurpose('diagnosis_case', $case->id, 'repair_diagnosis_fee');

        return ($transaction['status'] ?? null) === 'confirmed';
    }

    private function diagnosisFeePaymentMethod(DiagnosisCaseRecord $case): ?string
    {
        $transaction = $this->paymentLookup->latestTransactionForPurpose('diagnosis_case', $case->id, 'repair_diagnosis_fee');

        return ($transaction['status'] ?? null) === 'confirmed' ? $transaction['method'] : null;
    }

    /** @return array<int, array{id:int, name:string}> */
    private function technicians(int $shopId): array
    {
        return $this->staff->paginate(search: null, status: 'active', role: 'Technician', page: 1, perPage: 100, shopId: $shopId)['data'];
    }

    /** @return array<int, array{id:int, name:string}> */
    private function salesReps(int $shopId): array
    {
        return $this->staff->paginate(
            search: null,
            status: 'active',
            role: (string) config('afprospos.sales_rep_role_name', 'Sales Rep'),
            page: 1,
            perPage: 100,
            shopId: $shopId,
        )['data'];
    }

    private function validateTechnicianForShop(?int $technicianId, int $shopId, string $errorField = 'diagnosis_technician_staff_id'): void
    {
        if ($technicianId === null) {
            return;
        }

        $isAvailable = collect($this->technicians($shopId))->contains(
            static fn (array $technician): bool => $technician['id'] === $technicianId,
        );

        if (! $isAvailable) {
            throw ValidationException::withMessages([
                $errorField => 'Select an active technician assigned to this shop.',
            ]);
        }
    }

    private function validateSalesRepForShop(?int $salesRepId, int $shopId, string $errorField = 'sales_rep_staff_id'): void
    {
        if ($salesRepId === null) {
            return;
        }

        $isAvailable = collect($this->salesReps($shopId))->contains(
            static fn (array $salesRep): bool => $salesRep['id'] === $salesRepId,
        );

        if (! $isAvailable) {
            throw ValidationException::withMessages([
                $errorField => 'Select an active sales rep assigned to this shop.',
            ]);
        }
    }

    /** @return array<int, array{id:int, status:string, display_label:string, opened_at:string, created_at:string, reopened_from_repair_job_id:int|null}> */
    private function relatedRepairs(int $diagnosisCaseId): array
    {
        return RepairJobRecord::query()
            ->where('diagnosis_case_id', $diagnosisCaseId)
            ->orderByDesc('created_at')
            ->get()
            ->map(static fn (RepairJobRecord $repair): array => [
                'id' => $repair->id,
                'status' => $repair->repair_status,
                'display_label' => trim($repair->device_make.' '.$repair->device_model).' work order',
                'opened_at' => $repair->created_at->toFormattedDateString(),
                'created_at' => $repair->created_at->toIso8601String(),
                'reopened_from_repair_job_id' => $repair->reopened_from_repair_job_id,
            ])->all();
    }
}
