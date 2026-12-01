<?php

declare(strict_types=1);

namespace Domain\Repair\Application\Commands;

final readonly class AssignDiagnosisSalesRepCommand
{
    public function __construct(
        public int $diagnosisCaseId,
        public int $salesRepStaffId,
        public int $assignedByStaffId,
    ) {}
}
