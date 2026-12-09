<?php

namespace App\Console\Commands;

use App\Models\AnalysisJob;
use App\Services\Incidents\EventGroupingService;
use Illuminate\Console\Command;

class GroupIncidents extends Command
{
    protected $signature = 'incidents:group {jobId? : Analysis job id} {--all : Group every job}';

    protected $description = 'Group raw detection events into reviewable incidents (idempotent, preserves reviews)';

    public function handle(EventGroupingService $grouping): int
    {
        $jobs = $this->option('all')
            ? AnalysisJob::query()->get()
            : AnalysisJob::where('id', $this->argument('jobId'))->get();

        if ($jobs->isEmpty()) {
            $this->warn('No matching analysis job(s).');

            return self::FAILURE;
        }
        foreach ($jobs as $job) {
            $count = $grouping->groupJob($job);
            $this->info("Job {$job->id}: {$count} incident group(s).");
        }

        return self::SUCCESS;
    }
}
