<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Models\AnalysisJob;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public const REPORT_ROLES = ['system_admin', 'exam_admin', 'invigilator', 'reviewer', 'auditor'];

    public function index(Request $request)
    {
        $this->authorizeReportRoles();

        $status = $request->query('status');
        $sourceType = $request->query('source_type');
        $search = trim((string) $request->query('search', ''));

        $base = AnalysisJob::query();

        $summary = [
            'total' => (clone $base)->count(),
            'completed' => (clone $base)->where('status', 'completed')->count(),
            'failed' => (clone $base)->where('status', 'failed')->count(),
            'pendingReviews' => (clone $base)
                ->whereHas('events', fn ($q) => $q->where('review_status', 'pending'))
                ->count(),
            'reviewed' => (clone $base)
                ->whereHas('events')
                ->whereDoesntHave('events', fn ($q) => $q->where('review_status', 'pending'))
                ->count(),
        ];

        $query = AnalysisJob::with(['session.room', 'modelVersion', 'videoAsset'])
            ->withCount(['events', 'events as pending_events_count' => fn ($q) => $q->where('review_status', 'pending')])
            ->latest('completed_at')
            ->latest();

        if ($status) {
            $query->where('status', $status);
        }
        if ($sourceType) {
            $query->where('source_type', $sourceType);
        }
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like, $search) {
                $q->where('id', $search)
                    ->orWhere('correlation_id', 'like', $like)
                    ->orWhere('remote_job_id', 'like', $like)
                    ->orWhereHas('session', fn ($s) => $s->where('name', 'like', $like))
                    ->orWhereHas('modelVersion', fn ($m) => $m->where('name', 'like', $like)->orWhere('version', 'like', $like))
                    ->orWhereHas('videoAsset', fn ($v) => $v->where('original_filename', 'like', $like));
            });
        }

        $jobs = $query->paginate(15)->withQueryString();
        $statuses = AnalysisJob::query()->distinct()->orderBy('status')->pluck('status');
        $sourceTypes = AnalysisJob::query()->distinct()->orderBy('source_type')->pluck('source_type');

        AuditHelper::log('report_index_viewed', 'analysis_job', null, 'success', [
            'status_filter' => $status,
            'source_type_filter' => $sourceType,
            'has_search' => $search !== '',
        ]);

        return view('reports.index', compact('jobs', 'summary', 'statuses', 'sourceTypes', 'search', 'status', 'sourceType'));
    }

    public function show(AnalysisJob $analysisJob)
    {
        $this->authorizeReport($analysisJob);
        $analysisJob->load(['session.room', 'videoAsset', 'modelVersion', 'events.evidences', 'events.reviewDecisions', 'events.incidentGroup', 'metrics', 'session', 'cameraSource']);
        $liveReport = $analysisJob->isLiveStream() ? $analysisJob->liveReportData() : null;
        $reviewDecisionCount = $analysisJob->events->sum(fn ($e) => $e->reviewDecisions->count());
        $evidenceCount = $analysisJob->events->sum(fn ($e) => $e->evidences->count());
        AuditHelper::log('report_viewed', 'analysis_job', (string) $analysisJob->id, 'success');

        return view('reports.show', compact('analysisJob', 'liveReport', 'reviewDecisionCount', 'evidenceCount'));
    }

    public function download(AnalysisJob $analysisJob)
    {
        $this->authorizeReport($analysisJob);
        $analysisJob->load(['session', 'videoAsset', 'modelVersion', 'events.reviewDecisions', 'events.evidences', 'metrics', 'cameraSource']);
        $liveReport = $analysisJob->isLiveStream() ? $analysisJob->liveReportData() : null;
        $reviewDecisionCount = $analysisJob->events->sum(fn ($e) => $e->reviewDecisions->count());
        $evidenceCount = $analysisJob->events->sum(fn ($e) => $e->evidences->count());
        AuditHelper::log('report_downloaded', 'analysis_job', (string) $analysisJob->id, 'success');
        $html = view('reports.pdf', compact('analysisJob', 'liveReport', 'reviewDecisionCount', 'evidenceCount'))->render();
        if (class_exists(Pdf::class)) {
            $pdf = Pdf::loadHTML($html);

            return $pdf->download('report-'.$analysisJob->id.'.pdf');
        }

        return response($html)->header('Content-Type', 'text/html')->header('Content-Disposition', 'attachment; filename=report-'.$analysisJob->id.'.html');
    }

    private function authorizeReportRoles(): void
    {
        if (! auth()->user()->hasAnyRole(self::REPORT_ROLES)) {
            abort(403);
        }
    }

    private function authorizeReport(AnalysisJob $job)
    {
        $this->authorizeReportRoles();
    }
}
