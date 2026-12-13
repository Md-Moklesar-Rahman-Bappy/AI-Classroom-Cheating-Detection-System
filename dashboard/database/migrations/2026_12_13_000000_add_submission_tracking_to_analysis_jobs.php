<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('analysis_jobs', function (Blueprint $table) {
            if (! Schema::hasColumn('analysis_jobs', 'submission_status')) {
                // PENDING|QUEUED|SUBMITTING|SUBMITTED|FAILED|SUBMISSION_UNKNOWN.
                // NULL on legacy rows: AnalysisJob::submissionStatus() derives it.
                $table->string('submission_status', 20)->nullable()->after('remote_status')->index();
            }
            if (! Schema::hasColumn('analysis_jobs', 'submission_attempts')) {
                $table->unsignedSmallInteger('submission_attempts')->default(0)->after('submission_status');
            }
            if (! Schema::hasColumn('analysis_jobs', 'last_submission_attempt_at')) {
                $table->dateTime('last_submission_attempt_at')->nullable()->after('submission_attempts');
            }
            if (! Schema::hasColumn('analysis_jobs', 'last_sync_attempt_at')) {
                $table->dateTime('last_sync_attempt_at')->nullable()->after('last_submission_attempt_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('analysis_jobs', function (Blueprint $table) {
            $columns = array_filter(['submission_status', 'submission_attempts', 'last_submission_attempt_at', 'last_sync_attempt_at'], fn ($c) => Schema::hasColumn('analysis_jobs', $c));
            if ($columns) {
                $table->dropColumn(array_values($columns));
            }
        });
    }
};
