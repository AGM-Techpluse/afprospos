<?php

declare(strict_types=1);

namespace Domain\Repair\Application\Handlers;

use App\Support\Transactions\Atomic;
use Domain\Audit\Application\Contracts\AuditWriter;
use Domain\Repair\Application\Commands\AssignSalesRepCommand;
use Domain\Repair\Domain\Repositories\RepairJobRepository;
use Domain\Repair\Domain\ValueObjects\RepairJobId;
use Domain\Shared\Domain\ValueObjects\StaffId;

final class AssignSalesRepHandler
{
    public function __construct(
        private readonly RepairJobRepository $repairJobs,
        private readonly AuditWriter $audit,
        private readonly Atomic $atomic,
    ) {}

    public function handle(AssignSalesRepCommand $command): void
    {
        $this->atomic->run(function () use ($command): void {
            $jobId = new RepairJobId($command->repairJobId);
            $job = $this->repairJobs->lockForUpdate($jobId);
            $before = $job->salesRepStaffId()?->value;

            $job->assignSalesRep(new StaffId($command->salesRepStaffId));
            $this->repairJobs->save($job);

            $this->audit->record(
                module: 'Repair',
                eventType: 'SalesRepAssigned',
                actorStaffId: new StaffId($command->assignedByStaffId),
                actorRoleSnapshot: null,
                subjectType: 'repair_job',
                subjectId: $jobId->value,
                beforeState: ['sales_rep_staff_id' => $before],
                afterState: ['sales_rep_staff_id' => $command->salesRepStaffId],
            );
        });
    }
}
