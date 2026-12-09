<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('incident_groups')) {
            Schema::create('incident_groups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
                $table->foreignId('analysis_job_id')->constrained('analysis_jobs')->cascadeOnDelete();
                $table->string('event_type', 10);
                $table->integer('temporary_track_id')->nullable();
                $table->char('grouping_key', 64)->unique();
                $table->string('grouping_config_version', 50)->default('incident-grouping-v1');
                $table->integer('started_at_frame')->nullable();
                $table->integer('ended_at_frame')->nullable();
                $table->float('started_at_seconds')->nullable();
                $table->float('ended_at_seconds')->nullable();
                $table->unsignedInteger('raw_event_count')->default(0);
                $table->enum('evidence_quality', ['high', 'medium', 'low', 'insufficient'])->default('insufficient');
                $table->enum('review_priority', ['high', 'medium', 'low'])->default('low');
                $table->json('priority_reasons')->nullable();
                $table->foreignId('best_evidence_id')->nullable()->constrained('event_evidence')->nullOnDelete();
                $table->enum('review_status', ['pending', 'partially_reviewed', 'reviewed'])->default('pending');
                $table->timestamps();
                $table->index(['analysis_job_id', 'review_priority']);
                $table->index(['analysis_job_id', 'event_type']);
                $table->index(['exam_session_id', 'event_type']);
            });
        }

        if (! Schema::hasColumn('detection_events', 'incident_group_id')) {
            Schema::table('detection_events', function (Blueprint $table) {
                $table->foreignId('incident_group_id')->nullable()->after('analysis_job_id')
                    ->constrained('incident_groups')->nullOnDelete();
                $table->enum('evidence_quality', ['high', 'medium', 'low', 'insufficient'])->nullable();
                $table->enum('review_priority', ['high', 'medium', 'low'])->nullable();
                $table->json('priority_reasons')->nullable();
                $table->string('grouping_config_version', 50)->nullable();
                $table->index('incident_group_id');
                $table->index(['analysis_job_id', 'review_priority']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('detection_events', 'incident_group_id')) {
            Schema::table('detection_events', function (Blueprint $table) {
                $table->dropForeign(['incident_group_id']);
                $table->dropColumn([
                    'incident_group_id', 'evidence_quality', 'review_priority',
                    'priority_reasons', 'grouping_config_version',
                ]);
            });
        }
        Schema::dropIfExists('incident_groups');
    }
};
