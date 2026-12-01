import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import AdminBadge, { AdminBadgeStatus } from '../../Components/Admin/AdminBadge';
import AdminSectionCard from '../../Components/Admin/AdminSectionCard';
import {
    BranchPerformanceItem,
    formatMoneyDisplay,
    formatShortTimestamp,
    RecentSaleItem,
} from './types';

interface SalesAndBranchesPanelProps {
    recentSales: RecentSaleItem[];
    branches: BranchPerformanceItem[];
    activeShopId: number | null;
    canCreateSale: boolean;
    canViewSales: boolean;
    onInspectReceipt: (sale: RecentSaleItem) => void;
    onOpenBranchInspector: (shopId: number) => void;
}

export default function SalesAndBranchesPanel({
    recentSales,
    branches,
    activeShopId,
    canCreateSale,
    canViewSales,
    onInspectReceipt,
    onOpenBranchInspector,
}: SalesAndBranchesPanelProps) {
    const [tab, setTab] = useState<'sales' | 'branches'>(canViewSales ? 'sales' : 'branches');

    const methodBadgeStatus = (method: string): AdminBadgeStatus => {
        const lower = method.toLowerCase();
        if (lower.includes('transfer')) {
            return 'info';
        }
        if (lower.includes('cash')) {
            return 'success';
        }
        return 'neutral';
    };

    const maxBranchRevenue = Math.max(1, ...branches.map((b) => b.total_revenue_minor));

    function switchShop(shopId: number) {
        router.post('/admin/shops/switch', { shop_id: shopId }, { preserveScroll: true });
    }

    return (
        <AdminSectionCard className="flex flex-col overflow-hidden">
            {/* Header with Tabs */}
            <div className="px-5 pt-4 pb-3 border-b border-admin-border flex items-center justify-between gap-2">
                <div className="inline-flex items-center p-0.5 rounded-admin-button bg-admin-bg border border-admin-border">
                    {canViewSales && (
                        <button
                            type="button"
                            onClick={() => setTab('sales')}
                            className={`px-2.5 py-1 rounded-md text-xs font-medium whitespace-nowrap transition-all ${
                                tab === 'sales'
                                    ? 'bg-admin-surface text-admin-text font-semibold shadow-2xs'
                                    : 'text-admin-text2 hover:text-admin-text'
                            }`}
                        >
                            Recent POS Sales
                        </button>
                    )}
                    {branches.length > 0 && (
                        <button
                            type="button"
                            onClick={() => setTab('branches')}
                            className={`px-2.5 py-1 rounded-md text-xs font-medium whitespace-nowrap transition-all ${
                                tab === 'branches'
                                    ? 'bg-admin-surface text-admin-text font-semibold shadow-2xs'
                                    : 'text-admin-text2 hover:text-admin-text'
                            }`}
                        >
                            Branch Performance
                        </button>
                    )}
                </div>
                {canCreateSale && (
                    <Link
                        href="/admin/sales/checkout"
                        className="text-xs font-semibold text-admin-secondary hover:underline whitespace-nowrap"
                    >
                        + New POS
                    </Link>
                )}
            </div>

            {tab === 'sales' ? (
                <div className="divide-y divide-admin-border flex-1 overflow-y-auto max-h-[420px]">
                    {recentSales.length === 0 ? (
                        <div className="p-10 text-center text-[13px] text-admin-text3">
                            No POS sales recorded for this scope yet.
                        </div>
                    ) : (
                        recentSales.map((sale) => {
                            const itemSummary =
                                sale.items.length === 0
                                    ? `Invoice #${sale.invoice_number}`
                                    : sale.items.length === 1
                                      ? sale.items[0].name
                                      : `${sale.items[0].name} +${sale.items.length - 1} more`;

                            return (
                                <div
                                    key={sale.id}
                                    onClick={() => onInspectReceipt(sale)}
                                    className="px-5 py-3.5 hover:bg-admin-hover/60 cursor-pointer transition-colors flex items-center justify-between gap-3"
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <span className="text-xs font-semibold text-admin-text tabular-nums">
                                                #{sale.invoice_number}
                                            </span>
                                            <AdminBadge status={methodBadgeStatus(sale.payment_method)} className="uppercase">
                                                {sale.payment_method}
                                            </AdminBadge>
                                            <span className="text-[11px] text-admin-text3 truncate">
                                                {sale.shop_name}
                                            </span>
                                        </div>
                                        <div className="text-[13px] font-medium text-admin-text truncate mt-0.5">
                                            {itemSummary}
                                        </div>
                                        <div className="text-[11px] text-admin-text3 mt-0.5 truncate">
                                            {sale.customer_name} · {formatShortTimestamp(sale.created_at)}
                                        </div>
                                    </div>
                                    <div className="text-right shrink-0">
                                        <div className="tabular-nums text-[13px] font-bold text-admin-text">
                                            {formatMoneyDisplay(sale.total_minor)}
                                        </div>
                                        <div className="text-[11px] text-admin-secondary font-medium mt-0.5">
                                            Receipt →
                                        </div>
                                    </div>
                                </div>
                            );
                        })
                    )}
                </div>
            ) : (
                <div className="p-4 space-y-3 flex-1 overflow-y-auto max-h-[420px]">
                    {branches.map((branch) => {
                        const pct = Math.min(100, Math.round((branch.total_revenue_minor / maxBranchRevenue) * 100));
                        const isSelected = activeShopId === branch.id;

                        return (
                            <div
                                key={branch.id}
                                className={`p-3.5 rounded-lg border transition-colors ${
                                    isSelected
                                        ? 'border-admin-secondary bg-admin-secondary-soft'
                                        : 'border-admin-border hover:border-admin-border-strong'
                                }`}
                            >
                                <div className="flex items-center justify-between gap-2 mb-1.5">
                                    <div className="min-w-0">
                                        <div className="text-[13px] font-semibold text-admin-text truncate">
                                            {branch.name}
                                        </div>
                                        <div className="text-[11px] text-admin-text2">
                                            {branch.staff_count} staff · {branch.open_repairs_count} open repairs
                                        </div>
                                    </div>
                                    <div className="text-right tabular-nums shrink-0">
                                        <div className="text-[13px] font-bold text-admin-text">
                                            {formatMoneyDisplay(branch.total_revenue_minor)}
                                        </div>
                                        <div className="text-[11px] text-admin-text3">
                                            {branch.sales_count} sales
                                        </div>
                                    </div>
                                </div>

                                <div className="w-full h-2 rounded-full bg-admin-bg overflow-hidden mt-2">
                                    <div
                                        className={`h-full rounded-full ${
                                            pct >= 80
                                                ? 'bg-emerald-500'
                                                : pct >= 40
                                                  ? 'bg-admin-secondary'
                                                  : 'bg-admin-surface-dark'
                                        }`}
                                        style={{ width: `${Math.max(4, pct)}%` }}
                                    />
                                </div>

                                <div className="flex items-center justify-between text-[11px] text-admin-text2 mt-2 tabular-nums">
                                    <button
                                        type="button"
                                        onClick={() => onOpenBranchInspector(branch.id)}
                                        className="font-medium hover:text-admin-text underline-offset-2 hover:underline"
                                    >
                                        Inspect branch
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => switchShop(branch.id)}
                                        className="text-admin-secondary font-semibold hover:underline"
                                    >
                                        {isSelected ? 'Active scope ✓' : 'Filter branch →'}
                                    </button>
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
        </AdminSectionCard>
    );
}
