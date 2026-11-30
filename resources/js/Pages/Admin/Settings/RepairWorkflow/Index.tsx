import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AdminShell from '../../../../Components/Admin/AdminShell';
import AdminPageHead from '../../../../Components/Admin/AdminPageHead';
import SettingsSubNav from '../../../../Components/Admin/SettingsSubNav';
import AdminButton from '../../../../Components/Admin/AdminButton';

interface RepairWorkflowProps {
    qcFailAction: 'diagnosis' | 'cancel';
    repairDurationDays: number | null;
}

const OPTIONS = [
    {
        value: 'diagnosis',
        label: 'Send it back to diagnosis',
        description: 'The device returns to diagnosis so the fault can be found and fixed again. The repair stays open.',
    },
    {
        value: 'cancel',
        label: 'Cancel the repair',
        description: 'The repair is closed and reserved parts go back to stock. The customer must be told and a new repair opened.',
    },
] as const;

/** Settings → Repair workflow. Configures QC-fail handling and the expected repair turnaround timer (in days). */
export default function RepairWorkflowIndex({ qcFailAction, repairDurationDays }: RepairWorkflowProps) {
    const [action, setAction] = useState<'diagnosis' | 'cancel'>(qcFailAction);
    const [durationDays, setDurationDays] = useState(repairDurationDays !== null ? String(repairDurationDays) : '');
    const [busy, setBusy] = useState(false);

    const parsedDuration = durationDays.trim() === '' ? null : parseInt(durationDays, 10);
    const durationDirty = parsedDuration !== repairDurationDays;
    const isDirty = action !== qcFailAction || durationDirty;

    function save() {
        setBusy(true);
        router.put(
            '/admin/settings/repair-workflow',
            {
                action,
                repair_duration_days: durationDays.trim() === '' ? null : parseInt(durationDays, 10),
            },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }

    return (
        <AdminShell>
            <Head title="Repair workflow" />

            <AdminPageHead title="Repair workflow" description="How the shop handles failed quality checks and expected repair turnaround timelines." />

            <SettingsSubNav />

            <div className="max-w-2xl space-y-8">
                <div>
                    <h2 className="text-sm font-semibold text-admin-text mb-3">When a quality check fails</h2>
                    <div className="flex flex-col gap-3">
                        {OPTIONS.map((option) => (
                            <label
                                key={option.value}
                                className={`flex items-start gap-3 rounded-admin-card border p-4 cursor-pointer ${
                                    action === option.value ? 'border-admin-blue bg-admin-blue-soft' : 'border-admin-border bg-admin-surface'
                                }`}
                            >
                                <input
                                    type="radio"
                                    name="qc-fail-action"
                                    className="mt-1"
                                    checked={action === option.value}
                                    onChange={() => setAction(option.value)}
                                />
                                <span>
                                    <span className="block text-sm font-medium text-admin-text">{option.label}</span>
                                    <span className="block text-xs text-admin-text2 mt-0.5">{option.description}</span>
                                </span>
                            </label>
                        ))}
                    </div>

                    <p className="text-xs text-admin-text2 mt-4">
                        A quality check can also be marked “not testable” with a note. That completes the repair, so the device can be handed over.
                    </p>
                </div>

                <div className="border-t border-admin-border pt-6">
                    <h2 className="text-sm font-semibold text-admin-text mb-1">Repair turnaround timer (days)</h2>
                    <p className="text-xs text-admin-text2 mb-3">
                        Maximum number of days a repair job should last before staff are notified and prompted to cancel it with reason <code className="font-mono">expired</code>. Leave blank to disable the timer.
                    </p>
                    <div className="flex items-center gap-2 max-w-xs">
                        <input
                            type="number"
                            min={1}
                            max={365}
                            step={1}
                            value={durationDays}
                            onChange={(e) => setDurationDays(e.target.value)}
                            placeholder="No timer (e.g. 7)"
                            className="w-full border border-admin-border-strong rounded-admin-button px-3 py-2 text-sm bg-admin-surface outline-none focus:border-admin-blue focus:ring-2 focus:ring-admin-focus"
                        />
                        <span className="text-xs text-admin-text2 shrink-0">days</span>
                    </div>
                </div>

                <div>
                    <AdminButton type="button" onClick={save} disabled={busy || !isDirty}>
                        {busy ? 'Saving…' : 'Save'}
                    </AdminButton>
                </div>
            </div>
        </AdminShell>
    );
}
