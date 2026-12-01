export type DashboardRange = 'today' | '7d' | '30d' | '90d';

export interface RevenueStats {
    total_minor: number;
    pos_minor: number;
    repair_minor: number;
    delta_percent: number | null;
    sparkline: number[];
}

export interface AnalyticsData {
    labels: string[];
    pos_series_minor: number[];
    repair_series_minor: number[];
    checkins_series: number[];
    completed_series: number[];
    avg_ticket_minor: number;
}

export interface RepairsSummary {
    open_count: number;
    in_progress_count: number;
    awaiting_count: number;
    ready_count: number;
    overdue_count: number;
    checkins_in_range_count: number;
    completed_in_range_count: number;
    completion_rate: number;
    avg_turnaround_label: string;
}

export interface InventoryCategoryStat {
    name: string;
    total_skus: number;
    low_count: number;
    healthy_percent: number;
}

export interface LowStockItem {
    sku_id: number;
    product_id: number;
    sku_code: string;
    name: string;
    category: string;
    shop_id: number;
    shop_name: string;
    available: number;
    threshold: number;
    cost_price_minor: number;
    is_serialized: boolean;
}

export interface InventoryExecutiveData {
    total_skus: number;
    well_stocked_count: number;
    low_stock_count: number;
    out_of_stock_count: number;
    healthy_percent: number;
    categories: InventoryCategoryStat[];
    low_stock_items: LowStockItem[];
}

export interface DisputeItem {
    id: string;
    kind: 'Payment' | 'Warranty';
    reference: string;
    customer_name: string;
    shop_name: string;
    summary: string;
    status: string;
    amount_minor: number | null;
    created_at: string;
    href: string;
}

export interface DisputesSummary {
    total_count: number;
    warranty_count: number;
    payment_count: number;
    items: DisputeItem[];
}

export type RepairQueueBucket = 'In Progress' | 'Awaiting Parts' | 'Ready' | 'Overdue' | 'Completed';

export interface RepairQueueItem {
    id: number;
    shop_id: number;
    shop_name: string;
    customer_name: string;
    customer_phone: string;
    device_name: string;
    reported_issue: string;
    imei_serial: string;
    technician_name: string;
    sales_rep_name: string | null;
    repair_status: string;
    queue_bucket: RepairQueueBucket;
    stage_index: number;
    financial_status: string;
    cost_minor: number;
    is_paid: boolean;
    is_overdue: boolean;
    parts: string[];
    created_at: string;
    href: string;
}

export interface RecentSaleLineItem {
    name: string;
    quantity: number;
    line_total_minor: number;
}

export interface RecentSaleItem {
    id: number;
    invoice_number: string;
    shop_id: number;
    shop_name: string;
    customer_name: string;
    payment_method: string;
    total_minor: number;
    created_at: string;
    items: RecentSaleLineItem[];
    href: string;
    receipt_href: string;
}

export interface BranchPerformanceItem {
    id: number;
    name: string;
    short_code: string;
    address: string;
    contact_phone: string;
    is_warehouse: boolean;
    pos_revenue_minor: number;
    repair_revenue_minor: number;
    total_revenue_minor: number;
    sales_count: number;
    open_repairs_count: number;
    low_stock_count: number;
    staff_count: number;
    href: string;
}

export interface LoginActivityItem {
    id: number;
    event_type: string;
    actor_staff_id: number | null;
    actor_name: string | null;
    ip_address: string | null;
    shop_names: string[];
    created_at: string;
}

export interface ExecutiveDashboardData {
    range: DashboardRange;
    range_label: string;
    date_label: string;
    revenue: RevenueStats | null;
    analytics: AnalyticsData | null;
    repairs_summary: RepairsSummary | null;
    inventory: InventoryExecutiveData | null;
    disputes: DisputesSummary | null;
    repair_queue: RepairQueueItem[];
    recent_sales: RecentSaleItem[];
    branches: BranchPerformanceItem[];
}

export function formatMoneyDisplay(minor: number, compact = false): string {
    const naira = minor / 100;
    if (compact) {
        if (naira >= 1_000_000) {
            return `₦${(naira / 1_000_000).toFixed(2).replace(/\.00$/, '')}M`;
        }
        if (naira >= 1_000) {
            return `₦${Math.round(naira / 1_000)}k`;
        }
    }
    return `₦${naira.toLocaleString('en-NG', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;
}

export function hexToRgba(hex: string, alpha: number): string {
    const clean = hex.replace('#', '');
    if (clean.length !== 6) {
        return `rgba(30, 86, 232, ${alpha})`;
    }
    const r = parseInt(clean.slice(0, 2), 16);
    const g = parseInt(clean.slice(2, 4), 16);
    const b = parseInt(clean.slice(4, 6), 16);
    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

export function formatShortTimestamp(iso: string): string {
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return iso;
    }
    const now = new Date();
    const sameDay = date.toDateString() === now.toDateString();
    if (sameDay) {
        return date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
    }
    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
}
