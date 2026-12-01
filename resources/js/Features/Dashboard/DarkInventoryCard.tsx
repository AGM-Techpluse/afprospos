import AdminBadge, { AdminBadgeStatus } from '../../Components/Admin/AdminBadge';
import AdminButton from '../../Components/Admin/AdminButton';
import AdminSectionCard from '../../Components/Admin/AdminSectionCard';
import StockHealthChart from '../Inventory/StockHealthChart';
import { InventoryExecutiveData } from './types';

interface DarkInventoryCardProps {
    inventory: InventoryExecutiveData;
    onOpenRestock: () => void;
}

export default function DarkInventoryCard({ inventory, onOpenRestock }: DarkInventoryCardProps) {
    const statusLabel =
        inventory.out_of_stock_count > 0
            ? 'Action needed'
            : inventory.low_stock_count > 0
              ? 'Watch closely'
              : 'Healthy';

    const badgeStatus: AdminBadgeStatus =
        inventory.out_of_stock_count > 0
            ? 'danger'
            : inventory.low_stock_count > 0
              ? 'warning'
              : 'success';

    return (
        <AdminSectionCard className="p-5 flex flex-col justify-between h-full">
            <div>
                <div className="flex items-center justify-between gap-2 mb-4">
                    <h2 className="text-[15px] font-semibold text-admin-text">Inventory Health</h2>
                    <AdminBadge status={badgeStatus}>{statusLabel}</AdminBadge>
                </div>

                <StockHealthChart counts={inventory} variant="executive" tone="light" />

                {/* Category Breakdown */}
                {inventory.categories.length > 0 && (
                    <div className="mt-4 space-y-2.5">
                        {inventory.categories.map((cat) => {
                            const barColor =
                                cat.healthy_percent >= 90
                                    ? 'bg-admin-green'
                                    : cat.healthy_percent >= 75
                                      ? 'bg-admin-yellow'
                                      : 'bg-admin-secondary';
                            return (
                                <div key={cat.name}>
                                    <div className="flex items-center justify-between text-[11px] mb-1 tabular-nums">
                                        <span className="text-admin-text2 font-medium truncate pr-2">{cat.name}</span>
                                        <span className="text-admin-text2 shrink-0">
                                            {cat.healthy_percent}%{' '}
                                            <span className={cat.low_count > 0 ? 'text-admin-yellow-text' : 'text-admin-green'}>
                                                ({cat.low_count > 0 ? `${cat.low_count} low` : 'OK'})
                                            </span>
                                        </span>
                                    </div>
                                    <div className="w-full h-1.5 rounded-full bg-admin-bg overflow-hidden">
                                        <div
                                            className={`h-full rounded-full transition-all duration-300 ${barColor}`}
                                            style={{ width: `${cat.healthy_percent}%` }}
                                        />
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
            </div>

            {/* Footer Actions */}
            <div className="grid grid-cols-2 gap-2.5 mt-5 pt-4 border-t border-admin-border">
                <AdminButton type="button" variant="neutral" size="sm" onClick={onOpenRestock} className="h-9">
                    Low-stock ({inventory.low_stock_count}) →
                </AdminButton>
                <AdminButton type="button" variant="secondary" size="sm" onClick={onOpenRestock} className="h-9">
                    Quick Restock →
                </AdminButton>
            </div>
        </AdminSectionCard>
    );
}
