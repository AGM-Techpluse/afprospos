<?php

declare(strict_types=1);

namespace Tests\Feature\Admin\Dashboard;

use Database\Seeders\RolePermissionSeeder;
use Domain\Inventory\Infrastructure\Persistence\Eloquent\InventoryStockLevelRecord;
use Domain\Inventory\Infrastructure\Persistence\Eloquent\ProductRecord;
use Domain\Inventory\Infrastructure\Persistence\Eloquent\SkuRecord;
use Domain\Payments\Infrastructure\Persistence\Eloquent\PaymentTransactionRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairJobRecord;
use Domain\Sales\Infrastructure\Persistence\Eloquent\SaleRecord;
use Domain\Sales\Infrastructure\Persistence\Eloquent\SalesCheckoutItemRecord;
use Domain\Sales\Infrastructure\Persistence\Eloquent\SalesCheckoutRecord;
use Domain\Shared\Infrastructure\Persistence\Eloquent\CustomerRecord;
use Domain\Shared\Infrastructure\Persistence\Eloquent\ShopRecord;
use Domain\Shared\Infrastructure\Persistence\Eloquent\StaffRecord;
use Domain\Warranty\Infrastructure\Persistence\Eloquent\WarrantyClaimRecord;
use Domain\Warranty\Infrastructure\Persistence\Eloquent\WarrantyPolicyRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExecutiveDashboardTelemetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_owner_sees_executive_dashboard_telemetry_and_range_filtering(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $owner = StaffRecord::factory()->create();
        $owner->assignRole('Shop Owner');

        $shop = ShopRecord::factory()->create(['name' => 'Ikeja Flagship']);
        $customer = CustomerRecord::factory()->create(['name' => 'Chidinma Ekile']);

        $product = ProductRecord::factory()->create([
            'brand' => 'Apple',
            'model' => 'iPhone 15 OLED',
            'category' => 'OLED Displays',
        ]);
        $sku = SkuRecord::factory()->create([
            'product_id' => $product->id,
            'is_serialized' => false,
            'low_stock_threshold' => 5,
            'cost_price_minor' => 2500000,
            'selling_price_minor' => 3500000,
        ]);
        InventoryStockLevelRecord::factory()->create([
            'sku_id' => $sku->id,
            'shop_id' => $shop->id,
            'on_hand' => 2,
            'reserved' => 0,
        ]);

        $checkout = SalesCheckoutRecord::factory()->create([
            'shop_id' => $shop->id,
            'customer_id' => $customer->id,
            'cashier_staff_id' => $owner->id,
            'status' => 'completed',
        ]);
        SalesCheckoutItemRecord::factory()->create([
            'sales_checkout_id' => $checkout->id,
            'sku_id' => $sku->id,
            'quantity' => 1,
            'unit_price_minor' => 3500000,
        ]);
        SaleRecord::factory()->create([
            'sales_checkout_id' => $checkout->id,
            'shop_id' => $shop->id,
            'customer_id' => $customer->id,
            'cashier_staff_id' => $owner->id,
            'total_minor' => 3500000,
            'payment_method' => 'cash',
        ]);

        $repair = RepairJobRecord::factory()->create([
            'shop_id' => $shop->id,
            'customer_id' => $customer->id,
            'repair_status' => 'in_progress',
            'repair_cost_minor' => 4500000,
        ]);

        PaymentTransactionRecord::factory()->create([
            'payable_type' => 'repair_job',
            'payable_id' => $repair->id,
            'purpose' => 'repair_down_payment',
            'method' => 'bank_transfer',
            'amount_minor' => 1500000,
            'status' => 'confirmed',
        ]);

        PaymentTransactionRecord::factory()->create([
            'payable_type' => 'repair_job',
            'payable_id' => $repair->id,
            'purpose' => 'repair_final_payment',
            'method' => 'card',
            'amount_minor' => 500000,
            'status' => 'disputed',
        ]);

        $policy = WarrantyPolicyRecord::factory()->create();
        WarrantyClaimRecord::factory()->create([
            'warranty_policy_id' => $policy->id,
            'originating_repair_job_id' => $repair->id,
            'customer_id' => $customer->id,
            'resolution_state' => 'submitted',
        ]);

        $this->actingAs($owner, 'staff')
            ->get('/admin/dashboard?range=7d')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('executive.range', '7d')
                ->where('executive.revenue.pos_minor', 3500000)
                ->where('executive.revenue.repair_minor', 1500000)
                ->where('executive.revenue.total_minor', 5000000)
                ->where('executive.repairs_summary.open_count', 1)
                ->where('executive.repairs_summary.in_progress_count', 1)
                ->where('executive.inventory.low_stock_count', 1)
                ->where('executive.disputes.total_count', 2)
                ->where('executive.disputes.payment_count', 1)
                ->where('executive.disputes.warranty_count', 1)
                ->where('executive.repair_queue.0.id', $repair->id)
                ->where('executive.recent_sales.0.items.0.name', 'Apple iPhone 15 OLED')
                ->where('executive.branches.0.name', 'Ikeja Flagship')
            );
    }

    public function test_invalid_range_defaults_safely_to_last_7_days(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $owner = StaffRecord::factory()->create();
        $owner->assignRole('Shop Owner');

        $this->actingAs($owner, 'staff')
            ->get('/admin/dashboard?range=invalid-window')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('executive.range', '7d')
                ->where('executive.range_label', 'Last 7 days')
            );
    }
}
