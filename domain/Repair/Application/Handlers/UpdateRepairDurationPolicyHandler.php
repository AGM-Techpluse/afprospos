<?php

declare(strict_types=1);

namespace Domain\Repair\Application\Handlers;

use App\Support\Transactions\Atomic;
use Domain\Audit\Application\Contracts\AuditWriter;
use Domain\Repair\Application\Commands\UpdateRepairDurationPolicyCommand;
use Domain\Repair\Application\Queries\RepairDurationPolicyQuery;
use Domain\Shared\Domain\Contracts\SiteSettings;
use Domain\Shared\Domain\ValueObjects\StaffId;
use InvalidArgumentException;

final class UpdateRepairDurationPolicyHandler
{
    public function __construct(
        private readonly SiteSettings $settings,
        private readonly RepairDurationPolicyQuery $policy,
        private readonly AuditWriter $audit,
        private readonly Atomic $atomic,
    ) {}

    public function handle(UpdateRepairDurationPolicyCommand $command): void
    {
        if ($command->days !== null && $command->days < 1) {
            throw new InvalidArgumentException('Repair duration days must be at least 1, or null to disable.');
        }

        $this->atomic->run(function () use ($command): void {
            $before = $this->policy->current();

            if ($command->days === null) {
                $this->settings->forget(RepairDurationPolicyQuery::KEY);
            } else {
                $this->settings->put(RepairDurationPolicyQuery::KEY, $command->days, $command->updatedByStaffId);
            }

            $this->audit->record(
                module: 'Repair',
                eventType: 'RepairDurationPolicyChanged',
                actorStaffId: new StaffId($command->updatedByStaffId),
                actorRoleSnapshot: null,
                subjectType: 'site_setting',
                subjectId: 0,
                beforeState: ['expected_duration_days' => $before],
                afterState: ['expected_duration_days' => $command->days],
            );
        });
    }
}
