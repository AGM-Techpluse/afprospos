<?php

declare(strict_types=1);

namespace Domain\Repair\Application\Commands;

final readonly class UpdateRepairDurationPolicyCommand
{
    public function __construct(
        public ?int $days,
        public int $updatedByStaffId,
    ) {}
}
