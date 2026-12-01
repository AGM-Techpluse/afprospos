import { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import AdminBadge, { AdminBadgeStatus } from '../../Components/Admin/AdminBadge';
import AdminSectionCard from '../../Components/Admin/AdminSectionCard';
import Icon from '../../Components/Icons/Icon';
import { formatMoneyDisplay, formatShortTimestamp, RepairQueueBucket, RepairQueueItem } from './types';

interface RepairQueuePanelProps {
    repairs: RepairQueueItem[];
    filter: 'All' | RepairQueueBucket;
    onFilterChange: (filter: 'All' | RepairQueueBucket) => void;
    onSelectRepair: (repair: RepairQueueItem) => void;
}

const FILTER_OPTIONS: ('All' | RepairQueueBucket)[] = [
    'All',
    'In Progress',
    'Awaiting Parts',
    'Ready',
    'Overdue',
    'Completed',
];

export function repairBucketToBadgeStatus(bucket: RepairQueueBucket): AdminBadgeStatus {
    switch (bucket) {
        case 'In Progress':
            return 'info';
        case 'Awaiting Parts':
            return 'warning';
        case 'Ready':
            return 'success';
        case 'Overdue':
            return 'danger';
        default:
            return 'neutral';
    }
}

export function RepairStatusPill({ bucket }: { bucket: RepairQueueBucket }) {
    return <AdminBadge status={repairBucketToBadgeStatus(bucket)}>{bucket}</AdminBadge>;
}

export default function RepairQueuePanel({
    repairs,
    filter,
    onFilterChange,
    onSelectRepair,
}: RepairQueuePanelProps) {
    const [search, setSearch] = useState('');

    const filteredRepairs = useMemo(() => {
        const needle = search.trim().toLowerCase();
        return repairs.filter((item) => {
            if (filter !== 'All' && item.queue_bucket !== filter) {
                return false;
            }
            if (!needle) {
                return true;
            }
            return (
                String(item.id).includes(needle) ||
                item.device_name.toLowerCase().includes(needle) ||
                item.reported_issue.toLowerCase().includes(needle) ||
                item.customer_name.toLowerCase().includes(needle) ||
                item.technician_name.toLowerCase().includes(needle) ||
                item.shop_name.toLowerCase().includes(needle)
            );
        });
    }, [repairs, filter, search]);

    return (
        <AdminSectionCard className="flex flex-col overflow-hidden">
            <div className="p-5 pb-3.5 border-b border-admin-border">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <h2 className="text-[15px] font-semibold text-admin-text">Live Repair Tracking Queue</h2>
                    <div className="relative">
                        <Icon
                            name="search"
                            className="text-admin-text3 text-xs absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"
                        />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Filter ID, device, tech..."
                            className="pl-8 pr-3 py-1.5 w-full sm:w-52 rounded-lg border border-admin-border text-xs text-admin-text bg-admin-bg/50 focus:bg-admin-surface focus:border-admin-blue focus:outline-none"
                        />
                    </div>
                </div>

                {/* Filter Pills */}
                <div className="flex items-center gap-1.5 flex-wrap mt-3.5">
                    {FILTER_OPTIONS.map((option) => {
                        const active = filter === option;
                        return (
                            <button
                                key={option}
                                type="button"
                                onClick={() => onFilterChange(option)}
                                className={`px-2.5 py-1 rounded-md text-xs font-medium transition-colors ${
                                    active
                                        ? 'bg-admin-surface-dark text-white font-semibold'
                                        : 'bg-admin-bg text-admin-text2 hover:bg-admin-hover hover:text-admin-text'
                                }`}
                            >
                                {option}
                            </button>
                        );
                    })}
                </div>
            </div>

            <div className="overflow-x-auto flex-1">
                <table className="w-full text-left border-collapse">
                    <thead>
                        <tr className="border-b border-admin-border bg-admin-table-head text-[11px] font-semibold uppercase tracking-wider text-admin-text3">
                            <th className="py-2.5 pl-5 pr-3">Ticket</th>
                            <th className="py-2.5 px-3">Device &amp; Fault</th>
                            <th className="py-2.5 px-3 hidden sm:table-cell">Shop / Tech</th>
                            <th className="py-2.5 px-3">Status</th>
                            <th className="py-2.5 pl-3 pr-5 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-admin-border text-[13px]">
                        {filteredRepairs.length === 0 ? (
                            <tr>
                                <td colSpan={5} className="py-12 text-center text-[13px] text-admin-text3">
                                    No repair tickets match the current filter.
                                </td>
                            </tr>
                        ) : (
                            filteredRepairs.slice(0, 10).map((repair) => (
                                <tr
                                    key={repair.id}
                                    onClick={() => onSelectRepair(repair)}
                                    className="hover:bg-admin-hover/60 cursor-pointer transition-colors group"
                                >
                                    <td className="py-3 pl-5 pr-3 align-middle whitespace-nowrap">
                                        <div className="font-semibold text-admin-text tabular-nums text-xs">
                                            #AFP-{repair.id}
                                        </div>
                                        <div className="text-[11px] text-admin-text3">
                                            {formatShortTimestamp(repair.created_at)}
                                        </div>
                                    </td>
                                    <td className="py-3 px-3 align-middle">
                                        <div className="font-medium text-admin-text leading-snug">{repair.device_name}</div>
                                        <div className="text-xs text-admin-text2 truncate max-w-[230px]">
                                            {repair.reported_issue}
                                        </div>
                                    </td>
                                    <td className="py-3 px-3 align-middle hidden sm:table-cell whitespace-nowrap">
                                        <div className="text-xs font-medium text-admin-text2">{repair.shop_name}</div>
                                        <div className="text-[11px] text-admin-text3">{repair.technician_name}</div>
                                    </td>
                                    <td className="py-3 px-3 align-middle">
                                        <RepairStatusPill bucket={repair.queue_bucket} />
                                    </td>
                                    <td className="py-3 pl-3 pr-5 align-middle text-right whitespace-nowrap">
                                        <div className="inline-flex items-center gap-2">
                                            <div>
                                                <div className="tabular-nums font-semibold text-admin-text">
                                                    {formatMoneyDisplay(repair.cost_minor)}
                                                </div>
                                                <div
                                                    className={`text-[10px] font-medium ${
                                                        repair.is_paid ? 'text-admin-green' : 'text-admin-text3'
                                                    }`}
                                                >
                                                    {repair.is_paid ? 'Paid' : 'Unpaid'}
                                                </div>
                                            </div>
                                            <Icon
                                                name="chevron-right"
                                                className="text-xs text-admin-text3 group-hover:text-admin-text transition-colors"
                                            />
                                        </div>
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>

            <div className="px-5 py-3 border-t border-admin-border bg-admin-table-head/60 flex items-center justify-between text-xs">
                <span className="text-admin-text3">
                    Showing {Math.min(10, filteredRepairs.length)} of {filteredRepairs.length} tickets
                </span>
                <Link href="/admin/repairs" className="font-semibold text-admin-secondary hover:underline">
                    View all repairs →
                </Link>
            </div>
        </AdminSectionCard>
    );
}
