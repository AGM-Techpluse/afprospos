import { useState } from 'react';
import {
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    ChartOptions,
    Filler,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import { Bar, Line } from 'react-chartjs-2';
import AdminSectionCard from '../../Components/Admin/AdminSectionCard';
import { AnalyticsData, formatMoneyDisplay, hexToRgba, RepairsSummary, RevenueStats } from './types';

ChartJS.register(CategoryScale, LinearScale, BarElement, PointElement, LineElement, Filler, Tooltip, Legend);

interface AnalyticsPanelProps {
    rangeLabel: string;
    revenue: RevenueStats | null;
    analytics: AnalyticsData;
    repairsSummary: RepairsSummary | null;
    secondaryColor: string;
    primaryColor: string;
    canViewSales: boolean;
    canViewRepairs: boolean;
}

export default function AnalyticsPanel({
    rangeLabel,
    revenue,
    analytics,
    repairsSummary,
    secondaryColor,
    primaryColor,
    canViewSales,
    canViewRepairs,
}: AnalyticsPanelProps) {
    const defaultTab: 'revenue' | 'volume' = canViewSales ? 'revenue' : 'volume';
    const [tab, setTab] = useState<'revenue' | 'volume'>(defaultTab);

    const surfaceInk = '#0F172A';
    const seriesASolid = secondaryColor || primaryColor;
    const seriesBSolid = surfaceInk;

    const revenueLabels = analytics.labels;
    const posValues = analytics.pos_series_minor.map((m) => Math.round(m / 100));
    const repairValues = analytics.repair_series_minor.map((m) => Math.round(m / 100));

    const barData = {
        labels: revenueLabels,
        datasets: [
            ...(canViewSales
                ? [
                      {
                          label: 'POS Sales',
                          data: posValues,
                          backgroundColor: hexToRgba(seriesASolid, 0.85),
                          hoverBackgroundColor: seriesASolid,
                          borderRadius: 5,
                          barPercentage: 0.68,
                          categoryPercentage: 0.66,
                      },
                  ]
                : []),
            ...(canViewRepairs
                ? [
                      {
                          label: 'Repair Billing',
                          data: repairValues,
                          backgroundColor: hexToRgba(seriesBSolid, 0.85),
                          hoverBackgroundColor: seriesBSolid,
                          borderRadius: 5,
                          barPercentage: 0.68,
                          categoryPercentage: 0.66,
                      },
                  ]
                : []),
        ],
    };

    const lineData = {
        labels: analytics.labels,
        datasets: [
            {
                label: 'New Check-Ins',
                data: analytics.checkins_series,
                borderColor: seriesASolid,
                backgroundColor: hexToRgba(seriesASolid, 0.16),
                fill: true,
                tension: 0.35,
                borderWidth: 2.2,
                pointRadius: 3,
                pointHoverRadius: 5,
                pointBackgroundColor: seriesASolid,
            },
            {
                label: 'Completed Repairs',
                data: analytics.completed_series,
                borderColor: seriesBSolid,
                backgroundColor: hexToRgba(seriesBSolid, 0.12),
                fill: true,
                tension: 0.35,
                borderWidth: 2.2,
                pointRadius: 3,
                pointHoverRadius: 5,
                pointBackgroundColor: seriesBSolid,
            },
        ],
    };

    const barOptions: ChartOptions<'bar'> = {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#0F172A',
                titleColor: '#F8FAFC',
                bodyColor: '#E2E8F0',
                borderColor: '#334155',
                borderWidth: 1,
                padding: 10,
                cornerRadius: 8,
                callbacks: {
                    label: (ctx) => {
                        const rawMinor = Math.round((ctx.parsed.y ?? 0) * 100);
                        return ` ${ctx.dataset.label}: ${formatMoneyDisplay(rawMinor)}`;
                    },
                },
            },
        },
        scales: {
            x: {
                grid: { display: false },
                border: { display: false },
                ticks: { color: '#64748B', font: { size: 11 } },
            },
            y: {
                beginAtZero: true,
                border: { display: false },
                grid: { color: '#F1F5F9' },
                ticks: {
                    color: '#64748B',
                    font: { size: 11 },
                    callback: (value) => {
                        const num = Number(value);
                        if (num >= 1_000_000) {
                            return `₦${(num / 1_000_000).toFixed(1)}M`;
                        }
                        if (num >= 1_000) {
                            return `₦${Math.round(num / 1_000)}k`;
                        }
                        return `₦${num}`;
                    },
                },
            },
        },
    };

    const lineOptions: ChartOptions<'line'> = {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#0F172A',
                titleColor: '#F8FAFC',
                bodyColor: '#E2E8F0',
                borderColor: '#334155',
                borderWidth: 1,
                padding: 10,
                cornerRadius: 8,
                callbacks: {
                    label: (ctx) => ` ${ctx.dataset.label}: ${ctx.parsed.y ?? 0} tickets`,
                },
            },
        },
        scales: {
            x: {
                grid: { display: false },
                border: { display: false },
                ticks: { color: '#64748B', font: { size: 11 } },
            },
            y: {
                beginAtZero: true,
                border: { display: false },
                grid: { color: '#F1F5F9' },
                ticks: { color: '#64748B', precision: 0, font: { size: 11 } },
            },
        },
    };

    return (
        <AdminSectionCard className="p-5 flex flex-col justify-between h-full">
            <div className="flex flex-wrap items-center justify-between gap-2 mb-4">
                <h2 className="text-[15px] font-semibold text-admin-text whitespace-nowrap">
                    Revenue Analytics <span className="text-xs font-normal text-admin-text3">· {rangeLabel}</span>
                </h2>

                {canViewRepairs && (
                    <div className="inline-flex items-center p-0.5 rounded-admin-button bg-admin-bg border border-admin-border shrink-0">
                        <button
                            type="button"
                            onClick={() => setTab('revenue')}
                            className={`px-2.5 py-1 rounded-md text-xs font-medium whitespace-nowrap transition-all ${
                                tab === 'revenue'
                                    ? 'bg-admin-surface text-admin-text font-semibold shadow-2xs'
                                    : 'text-admin-text2 hover:text-admin-text'
                            }`}
                        >
                            Revenue
                        </button>
                        <button
                            type="button"
                            onClick={() => setTab('volume')}
                            className={`px-2.5 py-1 rounded-md text-xs font-medium whitespace-nowrap transition-all ${
                                tab === 'volume'
                                    ? 'bg-admin-surface text-admin-text font-semibold shadow-2xs'
                                    : 'text-admin-text2 hover:text-admin-text'
                            }`}
                        >
                            Repair Volume
                        </button>
                    </div>
                )}
            </div>

            {/* 3-Column Metric Strip */}
            <div className="grid grid-cols-3 gap-3 pb-4 mb-4 border-b border-admin-border tabular-nums">
                {tab === 'revenue' ? (
                    <>
                        <div>
                            <div className="text-[11px] font-medium text-admin-text3">Gross Revenue</div>
                            <div className="text-[18px] sm:text-[20px] font-bold text-admin-text mt-0.5">
                                {formatMoneyDisplay(revenue?.total_minor ?? 0)}
                            </div>
                        </div>
                        <div>
                            <div className="text-[11px] font-medium text-admin-text3">Avg Ticket Value</div>
                            <div className="text-[18px] sm:text-[20px] font-bold text-admin-text mt-0.5">
                                {formatMoneyDisplay(analytics.avg_ticket_minor)}
                            </div>
                        </div>
                        <div>
                            <div className="text-[11px] font-medium text-admin-text3">Completion Rate</div>
                            <div className="text-[18px] sm:text-[20px] font-bold text-admin-green mt-0.5">
                                {repairsSummary ? `${repairsSummary.completion_rate.toFixed(1)}%` : '—'}
                            </div>
                        </div>
                    </>
                ) : (
                    <>
                        <div>
                            <div className="text-[11px] font-medium text-admin-text3">Devices Checked In</div>
                            <div className="text-[18px] sm:text-[20px] font-bold text-admin-text mt-0.5">
                                {repairsSummary?.checkins_in_range_count ?? 0} tickets
                            </div>
                        </div>
                        <div>
                            <div className="text-[11px] font-medium text-admin-text3">Avg Turnaround</div>
                            <div className="text-[18px] sm:text-[20px] font-bold text-admin-text mt-0.5">
                                {repairsSummary?.avg_turnaround_label ?? '—'}
                            </div>
                        </div>
                        <div>
                            <div className="text-[11px] font-medium text-admin-text3">Completed Output</div>
                            <div className="text-[18px] sm:text-[20px] font-bold text-admin-green mt-0.5">
                                {repairsSummary?.completed_in_range_count ?? 0} repaired
                            </div>
                        </div>
                    </>
                )}
            </div>

            <div className="relative h-[265px] w-full">
                {tab === 'revenue' ? <Bar data={barData} options={barOptions} /> : <Line data={lineData} options={lineOptions} />}
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2 pt-3 mt-3 border-t border-admin-border text-xs text-admin-text2">
                <div className="flex items-center gap-4">
                    {(tab === 'revenue' ? canViewSales : true) && (
                        <span className="inline-flex items-center gap-1.5">
                            <span className="w-2.5 h-2.5 rounded-xs" style={{ backgroundColor: seriesASolid }} />
                            <span>{tab === 'revenue' ? 'POS Sales (₦)' : 'New Check-Ins'}</span>
                        </span>
                    )}
                    {(tab === 'revenue' ? canViewRepairs : true) && (
                        <span className="inline-flex items-center gap-1.5">
                            <span className="w-2.5 h-2.5 rounded-xs" style={{ backgroundColor: seriesBSolid }} />
                            <span>{tab === 'revenue' ? 'Repair Billing (₦)' : 'Completed Repairs'}</span>
                        </span>
                    )}
                </div>
                <span className="text-[11px] text-admin-text3">Hover chart points for exact breakdown</span>
            </div>
        </AdminSectionCard>
    );
}
