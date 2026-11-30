<?php

declare(strict_types=1);

namespace Domain\Notifications\Infrastructure\Laravel\Listeners;

use Domain\Identity\Application\Contracts\StaffLookup;
use Domain\Notifications\Application\Commands\RequestNotificationCommand;
use Domain\Notifications\Application\Handlers\RequestNotificationHandler;
use Domain\Repair\Domain\Events\RepairDeadlineElapsed;

/**
 * Alerts the attached sales rep (plus staff who can authorize/manage repairs)
 * when a repair's turnaround timer elapses so they can decide whether to cancel
 * it with reason `expired`.
 */
final class OnRepairDeadlineElapsed
{
    public function __construct(
        private readonly StaffLookup $staff,
        private readonly RequestNotificationHandler $requestNotification,
    ) {}

    public function handle(RepairDeadlineElapsed $event): void
    {
        $recipientIds = [];

        if ($event->salesRepStaffId !== null && $this->staff->find($event->salesRepStaffId) !== null) {
            $recipientIds[$event->salesRepStaffId] = true;
        }

        foreach ($this->staff->findByPermission('repairs.authorize') as $authorizer) {
            $recipientIds[$authorizer['id']] = true;
        }

        foreach (array_keys($recipientIds) as $staffId) {
            $this->requestNotification->handle(new RequestNotificationCommand(
                eventType: 'RepairDeadlineElapsed',
                sourceModule: 'Repair',
                sourceId: $event->repairJobId,
                recipientType: 'staff',
                recipientId: $staffId,
                category: 'operational',
                payload: [
                    'shop_id' => $event->shopId,
                    'deadline_at' => $event->deadlineAt->format(DATE_ATOM),
                ],
            ));
        }
    }
}
