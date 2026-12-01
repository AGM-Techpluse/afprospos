import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminBadge from '../../../Components/Admin/AdminBadge';
import AdminButton from '../../../Components/Admin/AdminButton';
import AdminPageHead from '../../../Components/Admin/AdminPageHead';
import AdminShell from '../../../Components/Admin/AdminShell';
import AdminStatCard from '../../../Components/Admin/AdminStatCard';
import Icon from '../../../Components/Icons/Icon';
import AnalyticsPanel from '../../../Features/Dashboard/AnalyticsPanel';
import DarkInventoryCard from '../../../Features/Dashboard/DarkInventoryCard';
import {
    BranchInspectorModal,
    CommandPaletteModal,
    DigitalReceiptModal,
    DisputesClaimsModal,
    LowStockModal,
} from '../../../Features/Dashboard/DashboardModals';
import LoginActivityPanel from '../../../Features/Dashboard/LoginActivityPanel';
import RepairInspectorDrawer from '../../../Features/Dashboard/RepairInspectorDrawer';
import RepairQueuePanel from '../../../Features/Dashboard/RepairQueuePanel';
import SalesAndBranchesPanel from '../../../Features/Dashboard/SalesAndBranchesPanel';
import {
    DashboardRange,
    ExecutiveDashboardData,
    formatMoneyDisplay,
    LoginActivityItem,
    RecentSaleItem,
    RepairQueueBucket,
    RepairQueueItem,
} from '../../../Features/Dashboard/types';

interface DashboardProps {
    quickActions: {
        canCreateRepair: boolean;
        canCreateSale: boolean;
        canViewShops: boolean;
        canViewRepairs?: boolean;
        canViewSales?: boolean;
        canViewPayments?: boolean;
        canViewInventory?: boolean;
        canViewWarranty?: boolean;
        activeShopId: number | null;
    };
    stats: {
        openRepairs: number | null;
        todaysSales: { sales_count: number; total_minor: number } | null;
        pendingDisputes: number | null;
        inventoryHealth: { total_skus: number; low_stock_count: number; out_of_stock_count: number } | null;
    };
    loginActivity: LoginActivityItem[] | null;
    executive: ExecutiveDashboardData;
}

const RANGE_BUTTONS: { key: DashboardRange; label: string }[] = [
    { key: 'today', label: 'Today' },
    { key: '7d', label: '7D' },
    { key: '30d', label: '30D' },
    { key: '90d', label: '90D' },
];

const REVENUE_CARD_LABELS: Record<DashboardRange, string> = {
    today: 'Daily Revenue',
    '7d': 'Weekly Revenue',
    '30d': 'Monthly Revenue',
    '90d': '90D Revenue',
};

const RANGE_SHORT_LABELS: Record<DashboardRange, string> = {
    today: 'Today',
    '7d': '7D',
    '30d': '30D',
    '90d': '90D',
};

export default function DashboardIndex({ quickActions, loginActivity, executive }: DashboardProps) {
    const { app_name, shopSwitcher, site_theme_accent, site_theme_secondary } = usePage().props as any;
    const primaryColor: string = site_theme_accent || '#1E56E8';
    const secondaryColor: string = site_theme_secondary || '#F97316';

    const [repairFilter, setRepairFilter] = useState<'All' | RepairQueueBucket>('All');
    const [activeRepair, setActiveRepair] = useState<RepairQueueItem | null>(null);
    const [activeSale, setActiveSale] = useState<RecentSaleItem | null>(null);
    const [commandOpen, setCommandOpen] = useState(false);
    const [restockOpen, setRestockOpen] = useState(false);
    const [disputesOpen, setDisputesOpen] = useState(false);
    const [branchModalShopId, setBranchModalShopId] = useState<number | null>(null);
    const [branchModalOpen, setBranchModalOpen] = useState(false);
    const [switchingRange, setSwitchingRange] = useState(false);

    useEffect(() => {
        const handleGlobalShortcut = (e: KeyboardEvent) => {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setCommandOpen((open) => !open);
            }
        };
        document.addEventListener('keydown', handleGlobalShortcut);
        return () => document.removeEventListener('keydown', handleGlobalShortcut);
    }, []);

    function handleRangeChange(range: DashboardRange) {
        if (range === executive.range) {
            return;
        }
        setSwitchingRange(true);
        router.get(
            '/admin/dashboard',
            { range },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['executive'],
                onFinish: () => setSwitchingRange(false),
            },
        );
    }

    function openBranchInspector(shopId?: number) {
        setBranchModalShopId(shopId ?? quickActions.activeShopId ?? executive.branches[0]?.id ?? null);
        setBranchModalOpen(true);
    }

    const headerSearch = (
        <button
            type="button"
            onClick={() => setCommandOpen(true)}
            className="hidden md:flex items-center gap-2.5 w-64 lg:w-72 px-3 py-1.5 rounded-lg border border-admin-border bg-admin-bg/60 hover:bg-admin-bg text-xs text-admin-text3 transition-colors"
        >
            <Icon name="search" className="text-admin-text3 shrink-0" />
            <span className="flex-1 text-left truncate">Search repairs, SKUs, receipts...</span>
            <kbd className="px-1.5 py-0.5 text-[10px] font-medium text-admin-text2 bg-admin-surface border border-admin-border rounded">
                ⌘K
            </kbd>
        </button>
    );

    const rev = executive.revenue;
    const rep = executive.repairs_summary;
    const inv = executive.inventory;
    const disp = executive.disputes;

    return (
        <AdminShell headerSearch={headerSearch}>
            <Head title="Dashboard" />

            <div className="max-w-[1440px] mx-auto">
                {/* Page Title Bar + Date Range + Quick Action Bar */}
                <AdminPageHead
                    title={
                        <span className="inline-flex items-center gap-2.5 flex-wrap">
                            <span>Dashboard</span>
                            <AdminBadge status="success">Live Sync</AdminBadge>
                        </span>
                    }
                    actions={
                        <>
                            {/* Slim Date Range Switcher */}
                            <div
                                className={`inline-flex items-center p-0.5 rounded-admin-button bg-admin-surface border border-admin-border transition-opacity ${
                                    switchingRange ? 'opacity-60' : ''
                                }`}
                            >
                                {RANGE_BUTTONS.map((btn) => {
                                    const active = executive.range === btn.key;
                                    return (
                                        <button
                                            key={btn.key}
                                            type="button"
                                            onClick={() => handleRangeChange(btn.key)}
                                            className={`px-2.5 py-1 rounded-md text-xs font-medium whitespace-nowrap transition-all ${
                                                active
                                                    ? 'bg-admin-hover font-semibold text-admin-text shadow-2xs'
                                                    : 'text-admin-text2 hover:text-admin-text'
                                            }`}
                                        >
                                            {btn.label}
                                        </button>
                                    );
                                })}
                            </div>

                            {executive.branches.length > 0 && (
                                <AdminButton
                                    type="button"
                                    variant="neutral"
                                    size="sm"
                                    onClick={() => openBranchInspector()}
                                    className="h-9 px-3.5 gap-1.5"
                                >
                                    <Icon name="eye" />
                                    <span>View Shop</span>
                                </AdminButton>
                            )}

                            {quickActions.canCreateRepair && (
                                <Link href="/admin/repairs/create">
                                    <AdminButton type="button" variant="dark" size="sm" className="h-9 px-3.5 gap-1.5">
                                        <span>+ New Repair</span>
                                    </AdminButton>
                                </Link>
                            )}

                            {quickActions.canCreateSale && (
                                <Link href="/admin/sales/checkout">
                                    <AdminButton type="button" variant="secondary" size="sm" className="h-9 px-3.5 gap-1.5">
                                        <span>+ New Sale</span>
                                    </AdminButton>
                                </Link>
                            )}
                        </>
                    }
                />

                <div className="space-y-6">
                    {/* 4-Card KPI Strip using the original compact blue AdminStatCard design */}
                {(rev || rep || inv || disp) && (
                    <section className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                        {rev && (
                            <AdminStatCard
                                variant="blue"
                                fillHeight
                                label={REVENUE_CARD_LABELS[executive.range]}
                                value={formatMoneyDisplay(rev.total_minor)}
                                delta={
                                    rev.delta_percent !== null
                                        ? `${rev.delta_percent >= 0 ? '+' : ''}${rev.delta_percent}% vs prior`
                                        : undefined
                                }
                            />
                        )}

                        {rep && (
                            <AdminStatCard
                                variant="blue"
                                fillHeight
                                label="Active Repairs"
                                value={`${rep.open_count} open`}
                                delta={`${rep.in_progress_count} active · ${rep.overdue_count} overdue`}
                                onClick={() => {
                                    setRepairFilter('All');
                                    document
                                        .getElementById('live-repair-queue')
                                        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                }}
                            />
                        )}

                        {inv && (
                            <AdminStatCard
                                variant="blue"
                                fillHeight
                                onClick={() => setRestockOpen(true)}
                                label="Inventory Health"
                                value={`${inv.total_skus} SKUs`}
                                delta={`${inv.healthy_percent}% stocked (${inv.low_stock_count} low)`}
                            />
                        )}

                        {disp && (
                            <AdminStatCard
                                variant="blue"
                                fillHeight
                                onClick={() => setDisputesOpen(true)}
                                label="Pending Disputes & Claims"
                                value={`${disp.total_count} active`}
                                delta={
                                    disp.total_count === 0
                                        ? 'All clear'
                                        : `${disp.warranty_count} Warranty · ${disp.payment_count} Payment`
                                }
                            />
                        )}
                    </section>
                )}

                {/* Main Analytics & Dark Inventory Split */}
                {(executive.analytics || inv) && (
                    <section className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
                        {executive.analytics && (
                            <div className={inv ? 'lg:col-span-8 flex flex-col' : 'lg:col-span-12 flex flex-col'}>
                                <AnalyticsPanel
                                    rangeLabel={RANGE_SHORT_LABELS[executive.range]}
                                    revenue={rev}
                                    analytics={executive.analytics}
                                    repairsSummary={rep}
                                    secondaryColor={secondaryColor}
                                    primaryColor={primaryColor}
                                    canViewSales={Boolean(quickActions.canViewSales)}
                                    canViewRepairs={Boolean(quickActions.canViewRepairs)}
                                />
                            </div>
                        )}

                        {inv && (
                            <div className={executive.analytics ? 'lg:col-span-4 flex flex-col' : 'lg:col-span-12 flex flex-col'}>
                                <DarkInventoryCard inventory={inv} onOpenRestock={() => setRestockOpen(true)} />
                            </div>
                        )}
                    </section>
                )}

                {/* Operational Tables: Live Repair Queue + Recent POS Sales & Branch Performance */}
                {(quickActions.canViewRepairs || quickActions.canViewSales || executive.branches.length > 0) && (
                    <section className="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
                        {quickActions.canViewRepairs && (
                            <div
                                id="live-repair-queue"
                                className={
                                    quickActions.canViewSales || executive.branches.length > 0
                                        ? 'xl:col-span-7'
                                        : 'xl:col-span-12'
                                }
                            >
                                <RepairQueuePanel
                                    repairs={executive.repair_queue}
                                    filter={repairFilter}
                                    onFilterChange={setRepairFilter}
                                    onSelectRepair={setActiveRepair}
                                />
                            </div>
                        )}

                        {(quickActions.canViewSales || executive.branches.length > 0) && (
                            <div className={quickActions.canViewRepairs ? 'xl:col-span-5' : 'xl:col-span-12'}>
                                <SalesAndBranchesPanel
                                    recentSales={executive.recent_sales}
                                    branches={executive.branches}
                                    activeShopId={quickActions.activeShopId}
                                    canCreateSale={quickActions.canCreateSale}
                                    canViewSales={Boolean(quickActions.canViewSales)}
                                    onInspectReceipt={setActiveSale}
                                    onOpenBranchInspector={(id) => openBranchInspector(id)}
                                />
                            </div>
                        )}
                    </section>
                )}

                {/* Security & Login Activity (gated strictly on audit.view) */}
                {loginActivity !== null && <LoginActivityPanel events={loginActivity} />}
                </div>
            </div>

            {/* Interactive Slide-Over & Modals */}
            <RepairInspectorDrawer repair={activeRepair} onClose={() => setActiveRepair(null)} />

            <DigitalReceiptModal
                sale={activeSale}
                onClose={() => setActiveSale(null)}
                appName={app_name ?? 'AfProsPos'}
            />

            <LowStockModal
                open={restockOpen}
                onClose={() => setRestockOpen(false)}
                items={inv?.low_stock_items ?? []}
            />

            <BranchInspectorModal
                open={branchModalOpen}
                onClose={() => setBranchModalOpen(false)}
                branches={executive.branches}
                initialShopId={branchModalShopId}
                rangeLabel={executive.range_label}
            />

            {disp && (
                <DisputesClaimsModal open={disputesOpen} onClose={() => setDisputesOpen(false)} disputes={disp} />
            )}

            <CommandPaletteModal
                open={commandOpen}
                onClose={() => setCommandOpen(false)}
                repairs={executive.repair_queue}
                sales={executive.recent_sales}
                branches={executive.branches}
                isOwner={Boolean(
                    shopSwitcher?.accessible && shopSwitcher.accessible.length > 1 && quickActions.activeShopId === null,
                )}
                canCreateRepair={quickActions.canCreateRepair}
                canCreateSale={quickActions.canCreateSale}
                canViewInventory={Boolean(quickActions.canViewInventory)}
                onSelectRepair={setActiveRepair}
                onSelectSale={setActiveSale}
                onOpenRestock={() => setRestockOpen(true)}
                onOpenBranches={() => openBranchInspector()}
            />
        </AdminShell>
    );
}
