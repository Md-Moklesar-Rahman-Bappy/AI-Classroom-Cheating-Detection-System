<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\IncidentGroup;
use App\Models\ReviewDecision;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ReviewCenterController extends Controller
{
    public const TABS = ['smart', 'pending', 'reviewed', 'needs_review', 'history', 'all'];

    public function index(Request $request)
    {
        $this->authorize('viewAny', IncidentGroup::class);

        $tab = $request->input('tab', 'smart');
        if (! in_array($tab, self::TABS, true)) {
            $tab = 'smart';
        }

        abort_unless(Schema::hasTable('incident_groups'), 503, 'Incident grouping not migrated yet.');

        $canReview = auth()->user()->can('reviewIncidents', IncidentGroup::class);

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
            'pending' => (clone $statsQuery)->where('review_status', 'pending')->count(),
            'reviewed' => (clone $statsQuery)->where('review_status', 'reviewed')->count(),
            'needs_review' => (clone $statsQuery)->whereHas('events', fn ($q) => $q->where('review_status', 'needs_further_review'))->count(),
            'smart_queue' => (clone $statsQuery)->whereIn('review_priority', ['high', 'medium'])->where('review_status', '!=', 'reviewed')->count(),
        ];

        $jobs = AnalysisJob::orderByDesc('id')->limit(100)->get();

        if ($tab === 'history') {
            $decisions = ReviewDecision::with(['event.incidentGroup', 'reviewer'])
                ->when($request->filled('decision'), fn ($q) => $q->where('decision', $request->decision))
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString();

            return view('reviews.index', compact('tab', 'stats', 'jobs', 'canReview', 'decisions'));
        }

        $query = IncidentGroup::with(['job.videoAsset', 'bestEvidence', 'events'])
            ->orderByRaw("CASE review_priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")
            ->orderBy('started_at_seconds');

        switch ($tab) {
            case 'smart':
                $query->whereIn('review_priority', ['high', 'medium'])
                    ->where('review_status', '!=', 'reviewed');
                break;
            case 'pending':
                $query->where('review_status', 'pending');
                break;
            case 'reviewed':
                $query->where('review_status', 'reviewed');
                break;
            case 'needs_review':
                $query->whereHas('events', fn ($q) => $q->where('review_status', 'needs_further_review'));
                break;
            default:
                break;
        }

        if ($request->filled('event_type')) {
            $query->where('event_type', $request->event_type);
        }
        if ($request->filled('priority')) {
            $query->where('review_priority', $request->priority);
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

        return view('reviews.index', compact('tab', 'incidents', 'stats', 'jobs', 'canReview'));
    }
}
