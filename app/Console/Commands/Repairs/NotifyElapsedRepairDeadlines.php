<?php

declare(strict_types=1);

namespace App\Console\Commands\Repairs;

use Domain\Repair\Application\Commands\NotifyElapsedRepairDeadlineCommand;
use Domain\Repair\Application\Handlers\NotifyElapsedRepairDeadlineHandler;
use Domain\Repair\Domain\Repositories\RepairJobRepository;
use Illuminate\Console\Command;

/** CPNC §2.2: parses CLI args, builds Commands, invokes the Handler, formats output — no business logic in the body itself. */
final class NotifyElapsedRepairDeadlines extends Command
{
    protected $signature = 'afprospos:repairs:notify-elapsed-deadlines {--limit=100}';

    protected $description = 'Sends an in-app prompt to cancel repairs whose configured turnaround deadline has elapsed.';

    public function __construct(
        private readonly RepairJobRepository $repairJobs,
        private readonly NotifyElapsedRepairDeadlineHandler $handler,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $ids = $this->repairJobs->findElapsedDeadlineIds((int) $this->option('limit'));

        if ($ids === []) {
            $this->info('No elapsed repair deadlines to notify.');

            return self::SUCCESS;
        }

        foreach ($ids as $id) {
            $this->handler->handle(new NotifyElapsedRepairDeadlineCommand($id));
        }

        $this->info(count($ids).' repair job(s) notified.');

        return self::SUCCESS;
    }
}
