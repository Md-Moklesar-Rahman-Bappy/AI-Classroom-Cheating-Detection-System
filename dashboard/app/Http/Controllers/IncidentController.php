<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\IncidentGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class IncidentController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Schema::hasTable('incident_groups'), 503, 'Incident grouping not migrated yet.');

        $query = IncidentGroup::with(['job.videoAsset', 'bestEvidence', 'events'])
            ->orderByRaw("CASE review_priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")
            ->orderBy('started_at_seconds');

        if ($request->filled('event_type')) {
            $query->where('event_type', $request->event_type);
        }
        if ($request->filled('priority')) {
            $query->where('review_priority', $request->priority);
        } elseif (! $request->boolean('show_all') && ! $request->filled('event_type')) {
            // Default queue: pending high/medium incidents only. Low priority
            // (incl. informational D3 and diagnostic S3) stays one filter away.
            $query->whereIn('review_priority', ['high', 'medium'])
                ->where('review_status', '!=', 'reviewed');
        }
        if ($request->filled('track_id')) {
            $query->where('temporary_track_id', $request->track_id);
        }
        if ($request->filled('review_status')) {
            $query->where('review_status', $request->review_status);
        }
        if ($request->filled('evidence_quality')) {
            $query->where('evidence_quality', $request->evidence_quality);
        }
        if ($request->filled('job_id')) {
            $query->where('analysis_job_id', $request->job_id);
        }
        if ($request->filled('from_seconds')) {
            $query->where('started_at_seconds', '>=', (float) $request->from_seconds);
        }
        if ($request->filled('to_seconds')) {
            $query->where('started_at_seconds', '<=', (float) $request->to_seconds);
        }

        $incidents = $query->paginate(15)->withQueryString();

        $statsQuery = IncidentGroup::query();
        if ($request->filled('job_id')) {
            $statsQuery->where('analysis_job_id', $request->job_id);
        }
        $stats = [
            'raw_events' => DetectionEvent::when($request->filled('job_id'), fn ($q) => $q->where('analysis_job_id', $request->job_id))->count(),
            'grouped_incidents' => (clone $statsQuery)->count(),
            'high' => (clone $statsQuery)->where('review_priority', 'high')->count(),
            'medium' => (clone $statsQuery)->where('review_priority', 'medium')->count(),
            'low' => (clone $statsQuery)->where('review_priority', 'low')->count(),
            'pending' => (clone $statsQuery)->where('review_status', '!=', 'reviewed')->count(),
            'reviewed' => (clone $statsQuery)->where('review_status', 'reviewed')->count(),
        ];
        $jobs = AnalysisJob::orderByDesc('id')->limit(100)->get();

        return view('incidents.index', compact('incidents', 'stats', 'jobs'));
    }

    public function show(IncidentGroup $incident)
    {
        $incident->load(['events.evidences', 'events.reviewDecisions.reviewer', 'bestEvidence', 'job.videoAsset']);
        AuditHelper::log('incident_viewed', 'incident_group', (string) $incident->id);

        return view('incidents.show', compact('incident'));
    }
}
