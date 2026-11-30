<?php

declare(strict_types=1);

namespace Domain\Repair\Application\Handlers;

use App\Support\Transactions\Atomic;
use Carbon\CarbonImmutable;
use Domain\Audit\Application\Contracts\AuditWriter;
use Domain\Repair\Application\Commands\NotifyElapsedRepairDeadlineCommand;
use Domain\Repair\Domain\Events\RepairDeadlineElapsed;
use Domain\Repair\Domain\Repositories\RepairJobRepository;
use Domain\Repair\Domain\ValueObjects\RepairJobId;
use Illuminate\Support\Facades\Event;

final class NotifyElapsedRepairDeadlineHandler
{
    public function __construct(
        private readonly RepairJobRepository $repairJobs,
        private readonly AuditWriter $audit,
        private readonly Atomic $atomic,
    ) {}

    public function handle(NotifyElapsedRepairDeadlineCommand $command): void
    {
        $this->atomic->run(function () use ($command): void {
            $jobId = new RepairJobId($command->repairJobId);
            $job = $this->repairJobs->lockForUpdate($jobId);

            $now = CarbonImmutable::now();
            $deadline = $job->repairDeadlineAt();

            if ($job->isTerminal() || $job->deadlineNotifiedAt() !== null || $deadline === null || $deadline > $now) {
                return;
            }

            $job->markDeadlineNotified($now);
            $this->repairJobs->save($job);

            $this->audit->record(
                module: 'Repair',
                eventType: 'RepairDeadlineElapsed',
                actorStaffId: null,
                actorRoleSnapshot: null,
                subjectType: 'repair_job',
                subjectId: $jobId->value,
                beforeState: null,
                afterState: [
                    'repair_deadline_at' => $deadline->format(DATE_ATOM),
                    'notified_at' => $now->format(DATE_ATOM),
                ],
            );

            Event::dispatch(new RepairDeadlineElapsed(
                repairJobId: $jobId->value,
                shopId: $job->shopId()->value,
                salesRepStaffId: $job->salesRepStaffId()?->value,
                deadlineAt: CarbonImmutable::instance($deadline),
                occurredAt: $now,
            ));
        });
    }
}
