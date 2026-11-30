<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\FlashesToast;
use App\Http\Requests\Admin\UpdateQcFailPolicyRequest;
use Domain\Repair\Application\Commands\UpdateQcFailPolicyCommand;
use Domain\Repair\Application\Commands\UpdateRepairDurationPolicyCommand;
use Domain\Repair\Application\Handlers\UpdateQcFailPolicyHandler;
use Domain\Repair\Application\Handlers\UpdateRepairDurationPolicyHandler;
use Domain\Repair\Application\Queries\QcFailPolicyQuery;
use Domain\Repair\Application\Queries\RepairDurationPolicyQuery;
use Domain\Shared\Application\DTOs\ActorContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Repair workflow: QC-fail handling and the default repair turnaround timer. */
final class RepairWorkflowSettingsController
{
    use FlashesToast;

    public function __construct(
        private readonly QcFailPolicyQuery $policy,
        private readonly UpdateQcFailPolicyHandler $update,
        private readonly RepairDurationPolicyQuery $durationPolicy,
        private readonly UpdateRepairDurationPolicyHandler $updateDuration,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Settings/RepairWorkflow/Index', [
            'qcFailAction' => $this->policy->current(),
            'repairDurationDays' => $this->durationPolicy->current(),
        ]);
    }

    public function update(UpdateQcFailPolicyRequest $request): RedirectResponse
    {
        $actor = app(ActorContext::class);

        $this->update->handle(new UpdateQcFailPolicyCommand($request->string('action')->toString(), $actor->staffId->value));

        if ($request->exists('repair_duration_days')) {
            $days = $request->filled('repair_duration_days') ? $request->integer('repair_duration_days') : null;
            $this->updateDuration->handle(new UpdateRepairDurationPolicyCommand($days, $actor->staffId->value));
        }

        $this->flashSuccess('Repair workflow saved');

        return redirect()->back();
    }
}
