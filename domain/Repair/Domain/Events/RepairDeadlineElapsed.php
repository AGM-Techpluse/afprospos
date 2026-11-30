<?php

declare(strict_types=1);

namespace Domain\Repair\Domain\Events;

use Carbon\CarbonImmutable;

/** Fired once when an open repair job's expected turnaround deadline elapses so staff are prompted to cancel it with reason `expired`. */
final readonly class RepairDeadlineElapsed
{
    public function __construct(
        public int $repairJobId,
        public int $shopId,
        public ?int $salesRepStaffId,
        public CarbonImmutable $deadlineAt,
        public CarbonImmutable $occurredAt,
    ) {}
}
