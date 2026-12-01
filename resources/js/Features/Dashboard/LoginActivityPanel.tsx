import { useMemo, useState } from 'react';
import AdminBadge from '../../Components/Admin/AdminBadge';
import AdminButton from '../../Components/Admin/AdminButton';
import AdminSectionCard from '../../Components/Admin/AdminSectionCard';
import Icon from '../../Components/Icons/Icon';
import { formatShortTimestamp, LoginActivityItem } from './types';

interface LoginActivityPanelProps {
    events: LoginActivityItem[];
    onToast?: (title: string) => void;
}

export default function LoginActivityPanel({ events }: LoginActivityPanelProps) {
    const [filter, setFilter] = useState<'all' | 'owner' | 'staff'>('all');

    const filteredEvents = useMemo(() => {
        if (filter === 'owner') {
            return events.filter((e) => e.shop_names.includes('All shops'));
        }
        if (filter === 'staff') {
            return events.filter((e) => !e.shop_names.includes('All shops'));
        }
        return events;
    }, [events, filter]);

    function exportCsv() {
        const headers = ['Staff Member', 'Event', 'Role Tier', 'Shop Scope', 'IP Address', 'Timestamp'];
        const rows = filteredEvents.map((ev) => [
            ev.actor_name ?? 'Unknown Staff',
            ev.event_type === 'StaffLoggedOut' ? 'Logged out' : 'Logged in',
            ev.shop_names.includes('All shops') ? 'Shop Owner' : 'Branch Staff',
            ev.shop_names.join('; ') || '—',
            ev.ip_address ?? '—',
            new Date(ev.created_at).toLocaleString(),
        ]);
        const csv = [headers, ...rows]
            .map((row) => row.map((v) => `"${String(v).replace(/"/g, '""')}"`).join(','))
            .join('\n');

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const anchor = document.createElement('a');
        anchor.href = url;
        anchor.download = 'afprospos-login-activity.csv';
        document.body.appendChild(anchor);
        anchor.click();
        anchor.remove();
        URL.revokeObjectURL(url);
    }

    return (
        <AdminSectionCard className="overflow-hidden">
            <div className="px-5 py-4 border-b border-admin-border flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div className="flex items-center gap-2.5">
                    <div className="w-8 h-8 rounded-lg bg-admin-bg border border-admin-border text-admin-text2 flex items-center justify-center shrink-0">
                        <Icon name="shield-check" />
                    </div>
                    <div>
                        <h2 className="text-[15px] font-semibold text-admin-text">Security &amp; Login Activity</h2>
                        <p className="text-xs text-admin-text3">
                            Verified staff authentication sessions across branches
                        </p>
                    </div>
                </div>

                <div className="flex items-center gap-2 flex-wrap">
                    <div className="inline-flex items-center p-0.5 rounded-admin-button bg-admin-bg border border-admin-border text-xs">
                        {(
                            [
                                ['all', 'All'],
                                ['owner', 'Shop Owner'],
                                ['staff', 'Branch Staff'],
                            ] as const
                        ).map(([key, label]) => (
                            <button
                                key={key}
                                type="button"
                                onClick={() => setFilter(key)}
                                className={`px-2.5 py-1 rounded-md font-medium whitespace-nowrap transition-colors ${
                                    filter === key
                                        ? 'bg-admin-surface text-admin-text font-semibold shadow-2xs'
                                        : 'text-admin-text2 hover:text-admin-text'
                                }`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>

                    <AdminButton
                        type="button"
                        variant="neutral"
                        size="sm"
                        onClick={exportCsv}
                        disabled={filteredEvents.length === 0}
                    >
                        <Icon name="download" />
                        Export CSV
                    </AdminButton>
                </div>
            </div>

            <div className="divide-y divide-admin-border">
                {filteredEvents.length === 0 ? (
                    <div className="px-5 py-10 text-center text-xs text-admin-text3">
                        No authentication activity recorded for this filter yet.
                    </div>
                ) : (
                    filteredEvents.map((ev) => {
                        const isLogin = ev.event_type !== 'StaffLoggedOut';
                        const isOwner = ev.shop_names.includes('All shops');
                        return (
                            <div
                                key={ev.id}
                                className="px-5 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 hover:bg-admin-hover/50 transition-colors"
                            >
                                <div className="flex items-center gap-3 min-w-0">
                                    <div
                                        className={`w-8 h-8 rounded-lg border flex items-center justify-center shrink-0 ${
                                            isLogin
                                                ? 'bg-admin-green-soft border-admin-border-success text-admin-green'
                                                : 'bg-admin-bg border-admin-border text-admin-text2'
                                        }`}
                                    >
                                        <Icon name={isLogin ? 'box-arrow-in-right' : 'box-arrow-left'} />
                                    </div>
                                    <div className="min-w-0">
                                        <div className="text-[13px] text-admin-text2 truncate">
                                            <span className="font-semibold text-admin-text">
                                                {ev.actor_name ?? 'Unknown staff'}
                                            </span>{' '}
                                            {isLogin ? 'logged in' : 'logged out'}
                                            <AdminBadge status={isLogin ? 'success' : 'neutral'} className="ml-2">
                                                {isLogin ? 'Verified' : 'Ended'}
                                            </AdminBadge>
                                        </div>
                                        <div className="text-[11px] text-admin-text3 tabular-nums mt-0.5 truncate">
                                            {isOwner ? 'Global · All shops' : ev.shop_names.join(', ') || 'Branch staff'}{' '}
                                            {ev.ip_address && (
                                                <>
                                                    · <span className="font-mono text-admin-text2">{ev.ip_address}</span>
                                                </>
                                            )}
                                        </div>
                                    </div>
                                </div>
                                <div className="text-xs text-admin-text3 tabular-nums shrink-0 sm:text-right pl-11 sm:pl-0">
                                    {formatShortTimestamp(ev.created_at)}
                                </div>
                            </div>
                        );
                    })
                )}
            </div>
        </AdminSectionCard>
    );
}
