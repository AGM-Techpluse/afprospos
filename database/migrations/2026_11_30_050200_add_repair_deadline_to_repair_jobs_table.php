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
            $table->dateTime('repair_deadline_at')->nullable()->after('down_payment_deadline_at');
            $table->timestamp('deadline_notified_at')->nullable()->after('repair_deadline_at');

            $table->index(['repair_status', 'repair_deadline_at'], 'repair_jobs_status_deadline_idx');
        });
    }

    public function down(): void
    {
        Schema::table('repair_jobs', function (Blueprint $table): void {
            $table->dropIndex('repair_jobs_status_deadline_idx');
            $table->dropColumn(['repair_deadline_at', 'deadline_notified_at']);
        });
    }
};
