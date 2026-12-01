import { useEffect } from 'react';
import { Link } from '@inertiajs/react';
import AdminBadge from '../../Components/Admin/AdminBadge';
import AdminButton from '../../Components/Admin/AdminButton';
import Icon from '../../Components/Icons/Icon';
import { RepairStatusPill } from './RepairQueuePanel';
import { formatMoneyDisplay, formatShortTimestamp, RepairQueueItem } from './types';

interface RepairInspectorDrawerProps {
    repair: RepairQueueItem | null;
    onClose: () => void;
}

const REPAIR_STAGES = ['Checked In', 'Diagnosing', 'In Repair', 'Ready / QC', 'Completed'];

export default function RepairInspectorDrawer({ repair, onClose }: RepairInspectorDrawerProps) {
    useEffect(() => {
        if (!repair) {
            return;
        }
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                onClose();
            }
        };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [repair, onClose]);

    if (!repair) {
        return null;
    }

    return (
        <div className="fixed inset-0 z-50" role="dialog" aria-modal="true">
            <div className="fixed inset-0 bg-admin-overlay backdrop-blur-[1px]" onClick={onClose} />
            <aside className="fixed inset-y-0 right-0 w-full max-w-[460px] bg-admin-surface shadow-2xl border-l border-admin-border flex flex-col">
                {/* Header */}
                <div className="px-5 py-4 border-b border-admin-border flex items-center justify-between bg-admin-table-head shrink-0">
                    <div>
                        <div className="flex items-center gap-2 flex-wrap">
                            <span className="text-base font-bold text-admin-text tabular-nums">#AFP-{repair.id}</span>
                            <RepairStatusPill bucket={repair.queue_bucket} />
                        </div>
                        <p className="text-xs text-admin-text2 mt-0.5">
                            {repair.shop_name} · Logged {formatShortTimestamp(repair.created_at)}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="p-1.5 rounded-lg text-admin-text3 hover:bg-admin-hover hover:text-admin-text"
                        aria-label="Close inspector"
                    >
                        <Icon name="x-lg" />
                    </button>
                </div>

                {/* Body */}
                <div className="flex-1 overflow-y-auto p-5 space-y-5">
                    {/* 5-Stage Progress Stepper */}
                    <div className="p-4 rounded-[10px] border border-admin-border bg-admin-bg/50">
                        <div className="text-[11px] font-semibold uppercase tracking-wider text-admin-text3 mb-3">
                            Repair Workflow Progress
                        </div>
                        <div className="flex items-start justify-between gap-1 px-1">
                            {REPAIR_STAGES.map((stageName, idx) => {
                                const done = idx < repair.stage_index;
                                const current = idx === repair.stage_index;
                                const circleClass = done
                                    ? 'bg-admin-blue text-white border-admin-blue'
                                    : current
                                      ? 'bg-admin-secondary text-white border-admin-secondary ring-4 ring-admin-secondary-soft'
                                      : 'bg-admin-surface text-admin-text3 border-admin-border-strong';

                                return (
                                    <div key={stageName} className="flex-1 flex flex-col items-center relative min-w-0">
                                        {idx < REPAIR_STAGES.length - 1 && (
                                            <div
                                                className={`absolute top-3 left-1/2 w-full h-[2px] ${
                                                    done ? 'bg-admin-blue' : 'bg-admin-border'
                                                }`}
                                            />
                                        )}
                                        <div
                                            className={`relative z-10 w-6 h-6 rounded-full border text-[10px] font-bold flex items-center justify-center ${circleClass}`}
                                        >
                                            {done ? <Icon name="check-lg" className="text-[11px]" /> : idx + 1}
                                        </div>
                                        <span
                                            className={`mt-1.5 text-[10px] text-center leading-tight px-0.5 ${
                                                current ? 'font-semibold text-admin-text' : 'text-admin-text3'
                                            }`}
                                        >
                                            {stageName}
                                        </span>
                                    </div>
                                );
                            })}
                        </div>
                    </div>

                    {/* Customer & Device Grid */}
                    <div className="grid grid-cols-2 gap-3 text-xs">
                        <div className="p-3.5 rounded-lg border border-admin-border">
                            <div className="text-admin-text3 text-[11px]">Customer</div>
                            <div className="font-semibold text-admin-text mt-0.5 truncate">{repair.customer_name}</div>
                            <div className="text-admin-text2 tabular-nums mt-0.5 truncate">{repair.customer_phone}</div>
                        </div>
                        <div className="p-3.5 rounded-lg border border-admin-border">
                            <div className="text-admin-text3 text-[11px]">Device &amp; Serial / IMEI</div>
                            <div className="font-semibold text-admin-text mt-0.5 truncate">{repair.device_name}</div>
                            <div className="text-admin-text2 font-mono text-[11px] mt-0.5 truncate">
                                {repair.imei_serial}
                            </div>
                        </div>
                    </div>

                    {/* Issue & Billing */}
                    <div className="p-4 rounded-lg border border-admin-border space-y-2.5 text-[13px]">
                        <div className="flex items-center justify-between gap-3">
                            <span className="text-admin-text2 shrink-0">Reported Issue</span>
                            <span className="font-medium text-admin-text text-right">{repair.reported_issue}</span>
                        </div>
                        <div className="flex items-center justify-between gap-3">
                            <span className="text-admin-text2">Assigned Technician</span>
                            <span className="font-medium text-admin-text">{repair.technician_name}</span>
                        </div>
                        {repair.sales_rep_name && (
                            <div className="flex items-center justify-between gap-3">
                                <span className="text-admin-text2">Sales Rep</span>
                                <span className="font-medium text-admin-text">{repair.sales_rep_name}</span>
                            </div>
                        )}
                        <div className="flex items-center justify-between pt-2 border-t border-admin-border">
                            <span className="text-admin-text2">Repair Estimate / Total</span>
                            <div className="flex items-center gap-2">
                                <span className="tabular-nums text-[15px] font-bold text-admin-text">
                                    {formatMoneyDisplay(repair.cost_minor)}
                                </span>
                                <AdminBadge status={repair.is_paid ? 'success' : 'warning'}>
                                    {repair.is_paid ? 'Paid' : repair.financial_status.replace('_', ' ')}
                                </AdminBadge>
                            </div>
                        </div>
                    </div>

                    {/* Parts Allocated */}
                    <div>
                        <div className="text-xs font-semibold text-admin-text mb-2">Parts Allocated</div>
                        {repair.parts.length === 0 ? (
                            <div className="text-xs text-admin-text3 bg-admin-bg rounded-lg px-3 py-2.5 border border-admin-border">
                                No replacement parts reserved on this ticket yet.
                            </div>
                        ) : (
                            <div className="flex flex-wrap gap-1.5">
                                {repair.parts.map((part, idx) => (
                                    <span
                                        key={`${part}-${idx}`}
                                        className="px-2.5 py-1 rounded-md bg-admin-bg border border-admin-border text-xs text-admin-text2"
                                    >
                                        {part}
                                    </span>
                                ))}
                            </div>
                        )}
                    </div>
                </div>

                {/* Drawer Footer */}
                <div className="px-5 py-4 border-t border-admin-border bg-admin-table-head flex flex-wrap items-center justify-between gap-2 shrink-0">
                    <div className="flex items-center gap-2">
                        <Link href={`${repair.href}/diagnosis`}>
                            <AdminButton type="button" variant="neutral" size="sm">
                                Diagnosis
                            </AdminButton>
                        </Link>
                        <Link href={`${repair.href}/parts`}>
                            <AdminButton type="button" variant="neutral" size="sm">
                                Parts
                            </AdminButton>
                        </Link>
                    </div>
                    <Link href={repair.href}>
                        <AdminButton type="button" variant="secondary" size="sm">
                            Open Repair Job →
                        </AdminButton>
                    </Link>
                </div>
            </aside>
        </div>
    );
}
