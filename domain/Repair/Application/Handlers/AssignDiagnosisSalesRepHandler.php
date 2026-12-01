<?php

declare(strict_types=1);

namespace Domain\Repair\Application\Handlers;

use App\Support\Transactions\Atomic;
use Domain\Audit\Application\Contracts\AuditWriter;
use Domain\Repair\Application\Commands\AssignDiagnosisSalesRepCommand;
use Domain\Repair\Domain\Exceptions\InvalidDiagnosisCaseTransition;
use Domain\Repair\Infrastructure\Persistence\Eloquent\DiagnosisCaseRecord;
use Domain\Shared\Domain\ValueObjects\StaffId;

final class AssignDiagnosisSalesRepHandler
{
    private const ASSIGNABLE_STATUSES = ['received', 'diagnosed'];

    public function __construct(
        private readonly AuditWriter $audit,
        private readonly Atomic $atomic,
    ) {}

    public function handle(AssignDiagnosisSalesRepCommand $command): void
    {
        $this->atomic->run(function () use ($command): void {
            $case = DiagnosisCaseRecord::query()->lockForUpdate()->findOrFail($command->diagnosisCaseId);

            if (! in_array($case->status, self::ASSIGNABLE_STATUSES, true)) {
                throw InvalidDiagnosisCaseTransition::forCase($command->diagnosisCaseId, $case->status);
            }

            $before = $case->sales_rep_staff_id;
            $case->update(['sales_rep_staff_id' => $command->salesRepStaffId]);

            $this->audit->record(
                module: 'Repair',
                eventType: 'DiagnosisSalesRepAssigned',
                actorStaffId: new StaffId($command->assignedByStaffId),
                actorRoleSnapshot: null,
                subjectType: 'diagnosis_case',
                subjectId: $command->diagnosisCaseId,
                beforeState: ['sales_rep_staff_id' => $before],
                afterState: ['sales_rep_staff_id' => $command->salesRepStaffId],
            );
        });
    }
}
