<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_problem_tags', function (Blueprint $table): void {
            $table->foreignId('source_tag_id')
                ->nullable()
                ->after('device_model_id')
                ->constrained('device_problem_tags')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
        });

        // Link existing model-specific rows that match an active type-level default by
        // (device_type_id, label) so deleting a type-level default cascades to previously
        // cloned copies too.
        $defaults = DB::table('device_problem_tags')
            ->whereNull('device_model_id')
            ->get(['id', 'device_type_id', 'label']);

        foreach ($defaults as $default) {
            DB::table('device_problem_tags')
                ->whereNotNull('device_model_id')
                ->whereNull('source_tag_id')
                ->where('device_type_id', $default->device_type_id)
                ->where('label', $default->label)
                ->update(['source_tag_id' => $default->id]);
        }
    }

    public function down(): void
    {
        Schema::table('device_problem_tags', function (Blueprint $table): void {
            $table->dropForeign(['source_tag_id']);
            $table->dropColumn('source_tag_id');
        });
    }
};
