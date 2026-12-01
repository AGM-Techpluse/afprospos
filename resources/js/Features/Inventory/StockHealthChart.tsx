import { ArcElement, Chart as ChartJS, Tooltip } from 'chart.js';
import { Doughnut } from 'react-chartjs-2';

ChartJS.register(ArcElement, Tooltip);

// Matches the Dashboard's existing status-color convention (danger=red, warning=yellow, success=green) — same hex values as tokens.css's --a-red/--a-yellow/--a-green, hardcoded like RevenueBreakdownChart's revenueStreamColors.ts since this card sits on the fixed dark admin-text background, not a theme-colored surface.
const WELL_STOCKED_COLOR = '#16A34A';
const LOW_STOCK_COLOR = '#F5A623';
const OUT_OF_STOCK_COLOR = '#D92D20';

export type StockHealthCounts = { total_skus: number; low_stock_count: number; out_of_stock_count: number };

interface StockHealthChartProps {
    counts: StockHealthCounts;
    variant?: 'compact' | 'executive';
    tone?: 'dark' | 'light';
}

/** Compact doughnut summarizing SKU stock health for the Dashboard "Inventory health" card, total SKU count shown in the center. */
export default function StockHealthChart({ counts, variant = 'compact', tone = 'dark' }: StockHealthChartProps) {
    const wellStocked = Math.max(counts.total_skus - counts.low_stock_count - counts.out_of_stock_count, 0);
    const healthyPercent = counts.total_skus > 0 ? Math.round((wellStocked / counts.total_skus) * 100) : 100;
    const isExecutive = variant === 'executive';
    const isLight = tone === 'light';

    const data = {
        labels: ['Well stocked', 'Low stock', 'Out of stock'],
        datasets: [
            {
                data: [wellStocked, counts.low_stock_count, counts.out_of_stock_count],
                backgroundColor: [WELL_STOCKED_COLOR, LOW_STOCK_COLOR, OUT_OF_STOCK_COLOR],
                borderColor: isLight ? '#F8FAFC' : '#101323',
                borderWidth: 2,
            },
        ],
    };

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '72%',
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: (context: { label: string; parsed: number }) =>
                        `${context.label}: ${context.parsed} (${counts.total_skus > 0 ? Math.round((context.parsed / counts.total_skus) * 100) : 0}%)`,
                },
            },
        },
    };

    const legend: { label: string; value: number; color: string }[] = [
        { label: 'Well stocked', value: wellStocked, color: WELL_STOCKED_COLOR },
        { label: 'Low stock', value: counts.low_stock_count, color: LOW_STOCK_COLOR },
        { label: 'Out of stock', value: counts.out_of_stock_count, color: OUT_OF_STOCK_COLOR },
    ];

    return (
        <div
            className={`flex items-center ${
                isExecutive
                    ? isLight
                        ? 'gap-4 bg-admin-bg/70 rounded-xl p-3.5 border border-admin-border'
                        : 'gap-4 bg-white/[0.04] rounded-xl p-3.5 border border-white/10'
                    : 'gap-3'
            }`}
        >
            <div className={`relative shrink-0 ${isExecutive ? 'h-[108px] w-[108px]' : 'h-20 w-20'}`}>
                <Doughnut data={data} options={options} />
                <div className="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                    <span
                        className={`${isExecutive ? 'text-[21px]' : 'text-sm'} font-bold leading-none tabular-nums ${
                            isLight ? 'text-admin-text' : 'text-white'
                        }`}
                    >
                        {counts.total_skus}
                    </span>
                    <span
                        className={`${isExecutive ? 'text-[10px] mt-1' : 'text-[9px] mt-0.5'} leading-none ${
                            isLight ? 'text-admin-text3' : 'text-white/60'
                        }`}
                    >
                        SKUs
                    </span>
                    {isExecutive && (
                        <span className="text-[10px] font-semibold text-admin-green mt-0.5">{healthyPercent}% Healthy</span>
                    )}
                </div>
            </div>
            <ul className={`flex flex-col ${isExecutive ? 'gap-2.5 flex-1' : 'gap-1'} min-w-0 tabular-nums`}>
                {legend.map((item) => (
                    <li key={item.label} className="flex items-center gap-2 text-xs">
                        <span className="h-2 w-2 rounded-full shrink-0" style={{ backgroundColor: item.color }} aria-hidden="true" />
                        <span className={`truncate ${isLight ? 'text-admin-text2' : 'text-white/75'}`}>{item.label}</span>
                        <span className={`font-semibold ml-auto ${isLight ? 'text-admin-text' : 'text-white'}`}>{item.value}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
