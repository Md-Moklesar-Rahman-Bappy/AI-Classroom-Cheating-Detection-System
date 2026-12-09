<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('detection_events', 'remote_event_id')) {
            Schema::table('detection_events', function (Blueprint $table) {
                $table->string('remote_event_id', 64)->nullable()->after('analysis_job_id');
                $table->index(['analysis_job_id', 'remote_event_id']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('detection_events', 'remote_event_id')) {
            Schema::table('detection_events', function (Blueprint $table) {
                $table->dropIndex(['analysis_job_id', 'remote_event_id']);
                $table->dropColumn('remote_event_id');
            });
        }
    }
};
