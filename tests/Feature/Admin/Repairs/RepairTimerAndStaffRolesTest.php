<?php

declare(strict_types=1);

namespace Tests\Feature\Admin\Repairs;

use Database\Seeders\RolePermissionSeeder;
use Domain\Repair\Infrastructure\Persistence\Eloquent\DiagnosisCaseRecord;
use Domain\Repair\Infrastructure\Persistence\Eloquent\RepairJobRecord;
use Domain\Shared\Infrastructure\Persistence\Eloquent\CustomerRecord;
use Domain\Shared\Infrastructure\Persistence\Eloquent\ShopRecord;
use Domain\Shared\Infrastructure\Persistence\Eloquent\StaffRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RepairTimerAndStaffRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_configure_repair_turnaround_days_under_repair_workflow_settings(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $owner = StaffRecord::factory()->create();
        $owner->assignRole('Shop Owner');

        $this->actingAs($owner, 'staff')
            ->put('/admin/settings/repair-workflow', [
                'action' => 'diagnosis',
                'repair_duration_days' => 5,
            ])
            ->assertRedirect();

        $this->actingAs($owner, 'staff')
            ->get('/admin/settings/repair-workflow')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Settings/RepairWorkflow/Index')
                ->where('qcFailAction', 'diagnosis')
                ->where('repairDurationDays', 5));

        $this->actingAs($owner, 'staff')
            ->put('/admin/settings/repair-workflow', [
                'action' => 'cancel',
                'repair_duration_days' => null,
            ])
            ->assertRedirect();

        $this->actingAs($owner, 'staff')
            ->get('/admin/settings/repair-workflow')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('qcFailAction', 'cancel')
                ->where('repairDurationDays', null));
    }

    public function test_repair_captures_sales_rep_two_technicians_and_deadline_from_diagnosis_case(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $shop = ShopRecord::factory()->create();
        $customer = CustomerRecord::factory()->create();

        $owner = StaffRecord::factory()->create();
        $owner->assignRole('Shop Owner');

        $cashier = StaffRecord::factory()->create(['name' => 'Kemi Cashier']);
        $cashier->assignRole('Cashier');
        $this->grantShopAccess($cashier, $shop->id);

        $salesRep = StaffRecord::factory()->create(['name' => 'Ada Sales']);
        $salesRep->assignRole('Sales Rep');
        $this->grantShopAccess($salesRep, $shop->id);

        $reassignedSalesRep = StaffRecord::factory()->create(['name' => 'Bola Sales']);
        $reassignedSalesRep->assignRole('Sales Rep');
        $this->grantShopAccess($reassignedSalesRep, $shop->id);

        $diagTech = StaffRecord::factory()->create(['name' => 'Chidi Diagnosis']);
        $diagTech->assignRole('Technician');
        $this->grantShopAccess($diagTech, $shop->id);

        $repairTech = StaffRecord::factory()->create(['name' => 'Tunde Repair']);
        $repairTech->assignRole('Technician');
        $this->grantShopAccess($repairTech, $shop->id);

        $this->actingAs($owner, 'staff')->put('/admin/settings/repair-workflow', [
            'action' => 'diagnosis',
            'repair_duration_days' => 3,
        ])->assertRedirect();

        Carbon::setTestNow(Carbon::parse('2026-11-30 10:00:00'));

        try {
            $case = DiagnosisCaseRecord::query()->create([
                'shop_id' => $shop->id,
                'customer_id' => $customer->id,
                'diagnosis_technician_staff_id' => $diagTech->id,
                'sales_rep_staff_id' => $salesRep->id,
                'created_by_staff_id' => $cashier->id,
                'device_make' => 'Apple',
                'device_model' => 'iPhone 15',
                'reported_issue' => 'No power',
                'status' => 'diagnosed',
                'outcome' => 'repairable',
                'diagnosed_at' => now(),
            ]);

            $this->actingAs($cashier, 'staff')
                ->post("/admin/repairs/diagnosis-cases/{$case->id}/repairs", [
                    'repair_technician_staff_id' => $repairTech->id,
                ])
                ->assertRedirect();

            $repair = RepairJobRecord::query()->where('diagnosis_case_id', $case->id)->firstOrFail();

            $this->assertSame($salesRep->id, $repair->sales_rep_staff_id);
            $this->assertSame($diagTech->id, $repair->diagnosis_technician_staff_id);
            $this->assertSame($repairTech->id, $repair->technician_staff_id);
            $this->assertSame('2026-12-03 10:00:00', $repair->repair_deadline_at?->format('Y-m-d H:i:s'));

            $this->actingAs($cashier, 'staff')
                ->get("/admin/repairs/{$repair->id}")
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('Admin/Repairs/Show')
                    ->where('repair.sales_rep_name', 'Ada Sales')
                    ->where('repair.diagnosis_technician_name', 'Chidi Diagnosis')
                    ->where('repair.repair_technician_name', 'Tunde Repair'));

            // Reassigning the sales rep on the repair job updates it on both show and receipt.
            $this->actingAs($cashier, 'staff')
                ->post("/admin/repairs/{$repair->id}/assign-sales-rep", [
                    'sales_rep_staff_id' => $reassignedSalesRep->id,
                ])
                ->assertRedirect();

            $this->assertSame($reassignedSalesRep->id, $repair->fresh()->sales_rep_staff_id);

            $this->actingAs($cashier, 'staff')
                ->get("/admin/repairs/{$repair->id}/receipt")
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('Admin/Repairs/Receipt')
                    ->where('repair.sales_rep_name', 'Bola Sales'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_unassigned_sales_rep_does_not_fall_back_to_cashier_creator(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $shop = ShopRecord::factory()->create();
        $customer = CustomerRecord::factory()->create();

        $cashier = StaffRecord::factory()->create(['name' => 'Kemi Cashier']);
        $cashier->assignRole('Cashier');
        $this->grantShopAccess($cashier, $shop->id);

        $case = DiagnosisCaseRecord::query()->create([
            'shop_id' => $shop->id,
            'customer_id' => $customer->id,
            'sales_rep_staff_id' => null,
            'created_by_staff_id' => $cashier->id,
            'device_make' => 'Apple',
            'device_model' => 'iPhone 15',
            'reported_issue' => 'Cracked glass',
            'status' => 'diagnosed',
            'outcome' => 'repairable',
            'diagnosed_at' => now(),
        ]);

        $this->actingAs($cashier, 'staff')
            ->post("/admin/repairs/diagnosis-cases/{$case->id}/repairs", [])
            ->assertRedirect();

        $repair = RepairJobRecord::query()->where('diagnosis_case_id', $case->id)->firstOrFail();
        $this->assertNull($repair->sales_rep_staff_id);

        $this->actingAs($cashier, 'staff')
            ->get("/admin/repairs/{$repair->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('repair.sales_rep_staff_id', null)
                ->where('repair.sales_rep_name', null));
    }

    public function test_elapsed_repair_deadline_command_notifies_sales_rep_once_and_prompts_expiry_cancel(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $shop = ShopRecord::factory()->create();
        $salesRep = StaffRecord::factory()->create(['name' => 'Ada Sales']);
        $salesRep->assignRole('Cashier');
        $this->grantShopAccess($salesRep, $shop->id);

        $overdueRepair = RepairJobRecord::factory()->create([
            'shop_id' => $shop->id,
            'sales_rep_staff_id' => $salesRep->id,
            'repair_status' => 'in_progress',
            'repair_deadline_at' => now()->subHour(),
            'deadline_notified_at' => null,
        ]);

        $futureRepair = RepairJobRecord::factory()->create([
            'shop_id' => $shop->id,
            'sales_rep_staff_id' => $salesRep->id,
            'repair_status' => 'in_progress',
            'repair_deadline_at' => now()->addDay(),
            'deadline_notified_at' => null,
        ]);

        $closedOverdueRepair = RepairJobRecord::factory()->create([
            'shop_id' => $shop->id,
            'sales_rep_staff_id' => $salesRep->id,
            'repair_status' => 'completed',
            'repair_deadline_at' => now()->subDay(),
            'deadline_notified_at' => null,
        ]);

        $this->artisan('afprospos:repairs:notify-elapsed-deadlines')
            ->assertExitCode(0);

        $this->assertNotNull($overdueRepair->fresh()->deadline_notified_at);
        $this->assertNull($futureRepair->fresh()->deadline_notified_at);
        $this->assertNull($closedOverdueRepair->fresh()->deadline_notified_at);

        $this->assertDatabaseHas('notification_events', [
            'event_type' => 'RepairDeadlineElapsed',
            'source_module' => 'Repair',
            'source_id' => $overdueRepair->id,
            'recipient_type' => 'staff',
            'recipient_id' => $salesRep->id,
        ]);

        // Re-running must be idempotent and not create duplicate notifications.
        $countBefore = DB::table('notification_events')
            ->where('event_type', 'RepairDeadlineElapsed')
            ->where('source_id', $overdueRepair->id)
            ->count();

        $this->artisan('afprospos:repairs:notify-elapsed-deadlines')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notification_events', $countBefore);
    }

    public function test_repair_detail_exposes_down_payment_required_and_paid_timestamps(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $shop = ShopRecord::factory()->create();
        $owner = StaffRecord::factory()->create();
        $owner->assignRole('Shop Owner');

        Carbon::setTestNow(Carbon::parse('2026-11-30 12:30:00'));

        try {
            $repair = RepairJobRecord::factory()->create([
                'shop_id' => $shop->id,
                'repair_status' => 'awaiting_authorization',
            ]);

            $this->actingAs($owner, 'staff')
                ->post("/admin/repairs/{$repair->id}/authorize", [
                    'repair_cost_minor' => 2500000,
                    'down_payment_required_minor' => 1000000,
                    'down_payment_method' => 'cash',
                ])
                ->assertRedirect();

            $this->actingAs($owner, 'staff')
                ->get("/admin/repairs/{$repair->id}")
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('Admin/Repairs/Show')
                    ->where('repair.down_payment_required_minor', 1000000)
                    ->where('repair.down_payment_paid_minor', 1000000)
                    ->where('repair.down_payment_required_at', fn ($value) => is_string($value) && str_contains($value, '2026-11-30'))
                    ->where('repair.down_payment_paid_at', fn ($value) => is_string($value) && str_contains($value, '2026-11-30')));
        } finally {
            Carbon::setTestNow();
        }
    }
}
