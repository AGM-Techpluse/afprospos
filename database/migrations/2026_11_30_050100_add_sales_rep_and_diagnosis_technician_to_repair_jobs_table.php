<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repair_jobs', function (Blueprint $table): void {
            $table->foreignId('sales_rep_staff_id')
                ->nullable()
                ->after('technician_staff_id')
                ->constrained('staff')
                ->nullOnDelete()
                ->restrictOnUpdate();

            $table->foreignId('diagnosis_technician_staff_id')
                ->nullable()
                ->after('sales_rep_staff_id')
                ->constrained('staff')
                ->nullOnDelete()
                ->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('repair_jobs', function (Blueprint $table): void {
            $table->dropForeign(['sales_rep_staff_id']);
            $table->dropForeign(['diagnosis_technician_staff_id']);
            $table->dropColumn(['sales_rep_staff_id', 'diagnosis_technician_staff_id']);
        });
    }
};
