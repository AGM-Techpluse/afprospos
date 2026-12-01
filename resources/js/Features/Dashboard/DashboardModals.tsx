import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import AdminBadge from '../../Components/Admin/AdminBadge';
import AdminButton from '../../Components/Admin/AdminButton';
import AdminModal from '../../Components/Admin/AdminModal';
import Icon from '../../Components/Icons/Icon';
import {
    BranchPerformanceItem,
    DisputesSummary,
    formatMoneyDisplay,
    formatShortTimestamp,
    LowStockItem,
    RecentSaleItem,
    RepairQueueItem,
} from './types';

/* -------------------------------------------------------------------------- */
/*  1. Command Palette Modal (⌘K / Ctrl+K)                                    */
/* -------------------------------------------------------------------------- */

interface CommandPaletteModalProps {
    open: boolean;
    onClose: () => void;
    repairs: RepairQueueItem[];
    sales: RecentSaleItem[];
    branches: BranchPerformanceItem[];
    isOwner: boolean;
    canCreateRepair: boolean;
    canCreateSale: boolean;
    canViewInventory: boolean;
    onSelectRepair: (repair: RepairQueueItem) => void;
    onSelectSale: (sale: RecentSaleItem) => void;
    onOpenRestock: () => void;
    onOpenBranches: () => void;
}

interface CommandItem {
    id: string;
    type: 'Action' | 'Shop' | 'Repair' | 'Sale';
    title: string;
    subtitle: string;
    run: () => void;
}

export function CommandPaletteModal({
    open,
    onClose,
    repairs,
    sales,
    branches,
    isOwner,
    canCreateRepair,
    canCreateSale,
    canViewInventory,
    onSelectRepair,
    onSelectSale,
    onOpenRestock,
    onOpenBranches,
}: CommandPaletteModalProps) {
    const [query, setQuery] = useState('');
    const [activeIdx, setActiveIdx] = useState(0);
    const inputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (open) {
            setQuery('');
            setActiveIdx(0);
            setTimeout(() => inputRef.current?.focus(), 40);
        }
    }, [open]);

    const items = useMemo<CommandItem[]>(() => {
        const list: CommandItem[] = [];

        if (canCreateSale) {
            list.push({
                id: 'action-pos',
                type: 'Action',
                title: 'New Sale (POS Checkout)',
                subtitle: 'Open point-of-sale checkout terminal',
                run: () => {
                    onClose();
                    router.visit('/admin/sales/checkout');
                },
            });
        }
        if (canCreateRepair) {
            list.push({
                id: 'action-repair',
                type: 'Action',
                title: 'New Repair Intake / Diagnosis',
                subtitle: 'Check in a device for repair or diagnosis',
                run: () => {
                    onClose();
                    router.visit('/admin/repairs/create');
                },
            });
        }
        if (canViewInventory) {
            list.push({
                id: 'action-restock',
                type: 'Action',
                title: 'Restock Low Inventory',
                subtitle: 'View and replenish low-stock SKUs',
                run: () => {
                    onClose();
                    onOpenRestock();
                },
            });
        }
        if (branches.length > 0) {
            list.push({
                id: 'action-branches',
                type: 'Action',
                title: 'Inspect Branches',
                subtitle: 'Compare branch revenue, staff & stock risk',
                run: () => {
                    onClose();
                    onOpenBranches();
                },
            });
        }

        if (isOwner && branches.length > 1) {
            list.push({
                id: 'shop-all',
                type: 'Shop',
                title: `Switch to All Shops (${branches.length})`,
                subtitle: 'Enterprise-wide scope across every branch',
                run: () => {
                    onClose();
                    router.post('/admin/shops/switch', { shop_id: null }, { preserveScroll: true });
                },
            });
        }

        for (const branch of branches) {
            list.push({
                id: `shop-${branch.id}`,
                type: 'Shop',
                title: `Switch Shop: ${branch.name}`,
                subtitle: branch.address || branch.short_code,
                run: () => {
                    onClose();
                    router.post('/admin/shops/switch', { shop_id: branch.id }, { preserveScroll: true });
                },
            });
        }

        for (const repair of repairs.slice(0, 8)) {
            list.push({
                id: `repair-${repair.id}`,
                type: 'Repair',
                title: `#AFP-${repair.id} · ${repair.device_name}`,
                subtitle: `${repair.reported_issue} — ${repair.customer_name} (${repair.queue_bucket})`,
                run: () => {
                    onClose();
                    onSelectRepair(repair);
                },
            });
        }

        for (const sale of sales.slice(0, 5)) {
            list.push({
                id: `sale-${sale.id}`,
                type: 'Sale',
                title: `#${sale.invoice_number} · ${sale.customer_name}`,
                subtitle: `${sale.shop_name} · ${sale.payment_method}`,
                run: () => {
                    onClose();
                    onSelectSale(sale);
                },
            });
        }

        const needle = query.trim().toLowerCase();
        if (!needle) {
            return list.slice(0, 9);
        }
        return list
            .filter(
                (i) =>
                    i.title.toLowerCase().includes(needle) ||
                    i.subtitle.toLowerCase().includes(needle) ||
                    i.type.toLowerCase().includes(needle),
            )
            .slice(0, 9);
    }, [
        branches,
        canCreateRepair,
        canCreateSale,
        canViewInventory,
        isOwner,
        onClose,
        onOpenBranches,
        onOpenRestock,
        onSelectRepair,
        onSelectSale,
        query,
        repairs,
        sales,
    ]);

    useEffect(() => {
        if (!open) {
            return;
        }
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                onClose();
            } else if (e.key === 'ArrowDown' && items.length > 0) {
                e.preventDefault();
                setActiveIdx((prev) => (prev + 1) % items.length);
            } else if (e.key === 'ArrowUp' && items.length > 0) {
                e.preventDefault();
                setActiveIdx((prev) => (prev - 1 + items.length) % items.length);
            } else if (e.key === 'Enter' && items[activeIdx]) {
                e.preventDefault();
                items[activeIdx].run();
            }
        };
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [open, items, activeIdx, onClose]);

    if (!open) {
        return null;
    }

    const badgeStyles: Record<CommandItem['type'], string> = {
        Action: 'bg-admin-secondary-soft text-admin-secondary',
        Shop: 'bg-admin-bg text-admin-text2',
        Repair: 'bg-admin-blue-soft text-admin-blue',
        Sale: 'bg-admin-green-soft text-admin-green',
    };

    return (
        <div className="fixed inset-0 z-50 flex items-start justify-center p-4 pt-16 sm:pt-24" role="dialog" aria-modal="true">
            <div className="fixed inset-0 bg-admin-overlay backdrop-blur-[1px]" onClick={onClose} />
            <div className="relative bg-admin-surface rounded-admin-modal border border-admin-border shadow-ui-modal w-full max-w-lg overflow-hidden">
                <div className="px-4 py-3 border-b border-admin-border flex items-center gap-3">
                    <Icon name="search" className="text-admin-text3 shrink-0" />
                    <input
                        ref={inputRef}
                        type="text"
                        value={query}
                        onChange={(e) => {
                            setQuery(e.target.value);
                            setActiveIdx(0);
                        }}
                        placeholder="Search repairs, receipts, shops, or quick actions..."
                        className="w-full text-sm text-admin-text bg-transparent focus:outline-none"
                    />
                    <kbd className="px-1.5 py-0.5 text-[10px] font-medium text-admin-text3 bg-admin-bg border border-admin-border rounded">
                        ESC
                    </kbd>
                </div>

                <div className="max-h-80 overflow-y-auto p-2 space-y-1">
                    {items.length === 0 ? (
                        <div className="py-8 text-center text-[13px] text-admin-text3">
                            No matching commands, tickets, or branches.
                        </div>
                    ) : (
                        items.map((item, idx) => (
                            <button
                                key={item.id}
                                type="button"
                                onMouseEnter={() => setActiveIdx(idx)}
                                onClick={item.run}
                                className={`w-full text-left px-3 py-2.5 rounded-lg flex items-center justify-between gap-3 transition-colors ${
                                    idx === activeIdx ? 'bg-admin-hover' : 'hover:bg-admin-hover/60'
                                }`}
                            >
                                <div className="min-w-0">
                                    <div className="text-[13px] font-medium text-admin-text truncate">{item.title}</div>
                                    <div className="text-[11px] text-admin-text2 truncate">{item.subtitle}</div>
                                </div>
                                <span
                                    className={`px-2 py-0.5 rounded text-[10px] font-semibold shrink-0 ${badgeStyles[item.type]}`}
                                >
                                    {item.type}
                                </span>
                            </button>
                        ))
                    )}
                </div>

                <div className="px-4 py-2 border-t border-admin-border bg-admin-table-head flex items-center justify-between text-[11px] text-admin-text3">
                    <span>↑↓ navigate · Enter execute</span>
                    <span>Esc close</span>
                </div>
            </div>
        </div>
    );
}

/* -------------------------------------------------------------------------- */
/*  2. Digital Receipt Modal (reuses AdminModal)                              */
/* -------------------------------------------------------------------------- */

export function DigitalReceiptModal({
    sale,
    onClose,
    appName,
}: {
    sale: RecentSaleItem | null;
    onClose: () => void;
    appName: string;
}) {
    const [copied, setCopied] = useState(false);

    function copyInvoice() {
        if (!sale) {
            return;
        }
        navigator.clipboard?.writeText(sale.invoice_number).catch(() => undefined);
        setCopied(true);
        setTimeout(() => setCopied(false), 1800);
    }

    return (
        <AdminModal
            open={sale !== null}
            onClose={onClose}
            maxWidthClass="sm:max-w-md"
            title={sale ? `Digital Receipt · #${sale.invoice_number}` : 'Digital Receipt'}
            description={sale ? `${appName} · ${sale.shop_name}` : undefined}
            footer={
                sale ? (
                    <div className="grid grid-cols-2 gap-2.5">
                        <AdminButton type="button" variant="neutral" size="sm" onClick={copyInvoice} className="h-9">
                            {copied ? 'Copied!' : 'Copy Invoice #'}
                        </AdminButton>
                        <Link href={sale.receipt_href} className="block">
                            <AdminButton type="button" variant="dark" size="sm" className="w-full h-9">
                                Printable Receipt →
                            </AdminButton>
                        </Link>
                    </div>
                ) : null
            }
        >
            {sale && (
                <div className="space-y-4 text-[13px] pb-2">
                    <div className="flex justify-between text-xs text-admin-text2 pb-3 border-b border-dashed border-admin-border">
                        <div>
                            <div className="font-semibold text-admin-text">Customer</div>
                            <div className="mt-0.5">{sale.customer_name}</div>
                        </div>
                        <div className="text-right tabular-nums">
                            <div>{formatShortTimestamp(sale.created_at)}</div>
                            <div className="uppercase mt-0.5">{sale.payment_method}</div>
                        </div>
                    </div>

                    <div className="space-y-2">
                        {sale.items.length === 0 ? (
                            <div className="text-xs text-admin-text3">
                                Line item details available on printable receipt.
                            </div>
                        ) : (
                            sale.items.map((item, idx) => (
                                <div key={`${item.name}-${idx}`} className="flex items-start justify-between gap-3">
                                    <div className="text-admin-text">
                                        <span className="font-medium">{item.name}</span>
                                        <span className="text-admin-text3 text-xs ml-1">×{item.quantity}</span>
                                    </div>
                                    <span className="tabular-nums font-semibold text-admin-text shrink-0">
                                        {formatMoneyDisplay(item.line_total_minor)}
                                    </span>
                                </div>
                            ))
                        )}
                    </div>

                    <div className="pt-3 border-t border-admin-border flex items-center justify-between">
                        <span className="font-semibold text-admin-text2 uppercase text-xs">
                            Total Paid ({sale.payment_method})
                        </span>
                        <span className="tabular-nums text-[19px] font-bold text-admin-text">
                            {formatMoneyDisplay(sale.total_minor)}
                        </span>
                    </div>
                </div>
            )}
        </AdminModal>
    );
}

/* -------------------------------------------------------------------------- */
/*  3. Low-Stock & Quick Restock Modal (reuses AdminModal)                    */
/* -------------------------------------------------------------------------- */

export function LowStockModal({
    open,
    onClose,
    items,
}: {
    open: boolean;
    onClose: () => void;
    items: LowStockItem[];
}) {
    return (
        <AdminModal
            open={open}
            onClose={onClose}
            maxWidthClass="sm:max-w-2xl"
            title="Low-Stock & Replenishment Queue"
            description="SKUs currently at or below their minimum stock threshold"
            footer={
                <div className="flex items-center justify-between">
                    <Link
                        href="/admin/inventory/stock/low"
                        className="text-xs font-semibold text-admin-secondary hover:underline"
                    >
                        Open Full Low-Stock Report →
                    </Link>
                    <AdminButton type="button" variant="neutral" size="sm" onClick={onClose}>
                        Close
                    </AdminButton>
                </div>
            }
        >
            {items.length === 0 ? (
                <div className="py-10 text-center">
                    <div className="inline-flex items-center justify-center w-10 h-10 rounded-full bg-admin-green-soft text-admin-green mb-2">
                        <Icon name="check-lg" />
                    </div>
                    <div className="text-sm font-semibold text-admin-text">All SKUs are well stocked</div>
                    <div className="text-xs text-admin-text2 mt-0.5">
                        No items are currently below minimum threshold for this scope.
                    </div>
                </div>
            ) : (
                <div className="-mx-6">
                    <table className="w-full text-left border-collapse">
                        <thead>
                            <tr className="border-b border-admin-border text-[11px] font-semibold uppercase tracking-wider text-admin-text3 bg-admin-table-head">
                                <th className="py-2.5 pl-6 pr-3">Part / Product</th>
                                <th className="py-2.5 px-3">Branch</th>
                                <th className="py-2.5 px-3">Available</th>
                                <th className="py-2.5 px-3 hidden sm:table-cell">Unit Cost</th>
                                <th className="py-2.5 pl-3 pr-6 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-admin-border text-[13px]">
                            {items.map((item) => (
                                <tr key={`${item.sku_id}-${item.shop_id}`} className="hover:bg-admin-hover/50">
                                    <td className="py-3 pl-6 pr-3">
                                        <div className="font-semibold text-admin-text text-xs">{item.name}</div>
                                        <div className="text-[11px] text-admin-text3 font-mono">
                                            {item.sku_code} · {item.category}
                                        </div>
                                    </td>
                                    <td className="py-3 px-3 text-xs text-admin-text2 whitespace-nowrap">
                                        {item.shop_name}
                                    </td>
                                    <td className="py-3 px-3 tabular-nums whitespace-nowrap">
                                        <AdminBadge status={item.available <= 0 ? 'danger' : 'warning'}>
                                            {item.available} / min {item.threshold}
                                        </AdminBadge>
                                    </td>
                                    <td className="py-3 px-3 tabular-nums text-xs text-admin-text2 hidden sm:table-cell whitespace-nowrap">
                                        {formatMoneyDisplay(item.cost_price_minor)}
                                    </td>
                                    <td className="py-3 pl-3 pr-6 text-right whitespace-nowrap">
                                        <Link
                                            href={
                                                item.is_serialized
                                                    ? `/admin/inventory/products/${item.product_id}`
                                                    : `/admin/inventory/stock/${item.sku_id}/${item.shop_id}/adjust`
                                            }
                                        >
                                            <AdminButton type="button" variant="dark" size="sm">
                                                Restock →
                                            </AdminButton>
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </AdminModal>
    );
}

/* -------------------------------------------------------------------------- */
/*  4. Branch Inspector Modal (reuses AdminModal)                             */
/* -------------------------------------------------------------------------- */

export function BranchInspectorModal({
    open,
    onClose,
    branches,
    initialShopId,
    rangeLabel,
}: {
    open: boolean;
    onClose: () => void;
    branches: BranchPerformanceItem[];
    initialShopId: number | null;
    rangeLabel: string;
}) {
    const [selectedId, setSelectedId] = useState<number | null>(initialShopId ?? branches[0]?.id ?? null);

    useEffect(() => {
        if (open) {
            setSelectedId(initialShopId ?? branches[0]?.id ?? null);
        }
    }, [open, initialShopId, branches]);

    const active = branches.find((b) => b.id === selectedId) ?? branches[0];

    function filterDashboardToBranch(shopId: number) {
        onClose();
        router.post('/admin/shops/switch', { shop_id: shopId }, { preserveScroll: true });
    }

    return (
        <AdminModal
            open={open && branches.length > 0 && Boolean(active)}
            onClose={onClose}
            maxWidthClass="sm:max-w-2xl"
            title="Branch Telemetry & Inspector"
            description={`Live staffing, repairs, inventory & revenue (${rangeLabel})`}
            footer={
                active ? (
                    <div className="flex items-center justify-between">
                        <Link href={active.href} className="text-xs font-semibold text-admin-secondary hover:underline">
                            Open Full Shop Analytics →
                        </Link>
                        <AdminButton type="button" variant="neutral" size="sm" onClick={onClose}>
                            Close
                        </AdminButton>
                    </div>
                ) : null
            }
        >
            {active && (
                <div className="space-y-4 pb-2">
                    <div className="flex flex-wrap gap-2">
                        {branches.map((branch) => {
                            const selected = branch.id === active.id;
                            return (
                                <button
                                    key={branch.id}
                                    type="button"
                                    onClick={() => setSelectedId(branch.id)}
                                    className={`px-3 py-1.5 rounded-admin-button border text-xs font-semibold transition-colors ${
                                        selected
                                            ? 'border-admin-surface-dark bg-admin-surface-dark text-white'
                                            : 'border-admin-border bg-admin-surface text-admin-text2 hover:bg-admin-hover'
                                    }`}
                                >
                                    {branch.name}
                                </button>
                            );
                        })}
                    </div>

                    <div className="p-4 rounded-admin-card border border-admin-border bg-admin-bg/50 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <div className="flex items-center gap-2 flex-wrap">
                                <h4 className="text-base font-bold text-admin-text">{active.name}</h4>
                                <AdminBadge status="success">Active</AdminBadge>
                                {active.is_warehouse && <AdminBadge status="neutral">Warehouse</AdminBadge>}
                            </div>
                            <p className="text-xs text-admin-text2 mt-1">{active.address || 'Branch location'}</p>
                            {active.contact_phone && (
                                <p className="text-[11px] text-admin-text3 mt-1">
                                    Phone: <span className="text-admin-text2 font-medium">{active.contact_phone}</span> ·{' '}
                                    {active.staff_count} assigned staff
                                </p>
                            )}
                        </div>
                        <AdminButton
                            type="button"
                            variant="secondary"
                            size="sm"
                            onClick={() => filterDashboardToBranch(active.id)}
                            className="shrink-0"
                        >
                            Filter Dashboard to Branch
                        </AdminButton>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 tabular-nums">
                        <div className="p-3.5 rounded-admin-card border border-admin-border">
                            <div className="text-[11px] text-admin-text3">POS + Repair Revenue</div>
                            <div className="text-lg font-bold text-admin-text mt-1">
                                {formatMoneyDisplay(active.total_revenue_minor)}
                            </div>
                            <div className="text-[11px] text-admin-text3 mt-0.5">
                                {active.sales_count} POS orders
                            </div>
                        </div>
                        <div className="p-3.5 rounded-admin-card border border-admin-border">
                            <div className="text-[11px] text-admin-text3">Active Repairs</div>
                            <div className="text-lg font-bold text-admin-text mt-1">
                                {active.open_repairs_count} open
                            </div>
                        </div>
                        <div className="p-3.5 rounded-admin-card border border-admin-border">
                            <div className="text-[11px] text-admin-text3">Low-Stock SKUs</div>
                            <div
                                className={`text-lg font-bold mt-1 ${
                                    active.low_stock_count > 0 ? 'text-admin-yellow-text' : 'text-admin-green'
                                }`}
                            >
                                {active.low_stock_count} items
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </AdminModal>
    );
}

/* -------------------------------------------------------------------------- */
/*  5. Pending Disputes & Warranty Claims Modal (reuses AdminModal)           */
/* -------------------------------------------------------------------------- */

export function DisputesClaimsModal({
    open,
    onClose,
    disputes,
}: {
    open: boolean;
    onClose: () => void;
    disputes: DisputesSummary;
}) {
    return (
        <AdminModal
            open={open}
            onClose={onClose}
            maxWidthClass="sm:max-w-xl"
            title="Pending Disputes & Warranty Claims"
            description="Active customer claims and disputed payment records requiring action"
            footer={
                <div className="flex justify-end">
                    <AdminButton type="button" variant="neutral" size="sm" onClick={onClose}>
                        Close
                    </AdminButton>
                </div>
            }
        >
            <div className="space-y-3 pb-2">
                {disputes.items.length === 0 ? (
                    <div className="py-10 text-center">
                        <div className="inline-flex items-center justify-center w-10 h-10 rounded-full bg-admin-green-soft text-admin-green mb-2">
                            <Icon name="check-lg" />
                        </div>
                        <div className="text-sm font-semibold text-admin-text">Zero Open Disputes</div>
                        <div className="text-xs text-admin-text2 mt-0.5">
                            All warranty claims and payment disputes have been resolved.
                        </div>
                    </div>
                ) : (
                    disputes.items.map((item) => (
                        <div key={item.id} className="p-4 rounded-admin-card border border-admin-border space-y-3">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <div className="flex items-center gap-2 flex-wrap">
                                        <span className="text-[13px] font-bold text-admin-text tabular-nums">
                                            #{item.id}
                                        </span>
                                        <AdminBadge status={item.kind === 'Warranty' ? 'warning' : 'danger'}>
                                            {item.kind}
                                        </AdminBadge>
                                        <span className="text-[11px] text-admin-text3">{item.shop_name}</span>
                                    </div>
                                    <div className="text-xs font-medium text-admin-text2 mt-1">
                                        {item.customer_name} · {item.reference}
                                    </div>
                                </div>
                                {item.amount_minor !== null && (
                                    <div className="tabular-nums text-[13px] font-bold text-admin-text">
                                        {formatMoneyDisplay(item.amount_minor)}
                                    </div>
                                )}
                            </div>
                            <p className="text-xs text-admin-text2 bg-admin-bg rounded-lg p-2.5 border border-admin-border">
                                {item.summary}
                            </p>
                            <div className="flex items-center justify-between pt-1">
                                <span className="text-[11px] text-admin-text3">
                                    Logged {formatShortTimestamp(item.created_at)}
                                </span>
                                <Link href={item.href}>
                                    <AdminButton type="button" variant="dark" size="sm">
                                        Open &amp; Resolve →
                                    </AdminButton>
                                </Link>
                            </div>
                        </div>
                    ))
                )}
            </div>
        </AdminModal>
    );
}
