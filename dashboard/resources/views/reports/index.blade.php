@extends("layouts.bootstrap")
@section("title","Reports")
@section("content")
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start gap-3 mb-3">
    <div>
        <h1 class="h4 mb-1" style="font-weight:700;letter-spacing:-.02em">Analysis Reports</h1>
        <p class="text-muted mb-0" style="font-size:13px">Reports generated from analysis jobs. AI alerts are observations requiring human review — not proof of academic misconduct.</p>
    </div>
    <a href="{{ route("analysis-jobs.index") }}" class="btn btn-outline-secondary btn-sm focus-ring"><i class="bi bi-cpu me-1" aria-hidden="true"></i> Analysis Jobs</a>
</div>

<div class="ai-notice" role="note" aria-label="Responsible AI notice">
    <i class="bi bi-shield-exclamation text-warning" aria-hidden="true" style="font-size:16px;flex-shrink:0"></i>
    <div><strong>Responsible AI:</strong> AI-generated alerts indicate observable events that require human review. An alert is not proof of academic misconduct. Final decisions remain with authorized human reviewers.</div>
</div>

<div class="row g-3 mb-4" aria-label="Report summary">
    @php
        $cards = [
            ['label'=>'Total Reportable Jobs','value'=>$summary['total'],'icon'=>'bi-file-text','bg'=>'bg-primary','text'=>'text-primary'],
            ['label'=>'Completed Reports','value'=>$summary['completed'],'icon'=>'bi-check-circle','bg'=>'bg-success','text'=>'text-success'],
            ['label'=>'Pending Reviews','value'=>$summary['pendingReviews'],'icon'=>'bi-hourglass-split','bg'=>'bg-warning','text'=>'text-warning'],
            ['label'=>'Reviewed Reports','value'=>$summary['reviewed'],'icon'=>'bi-eye','bg'=>'bg-info','text'=>'text-info'],
            ['label'=>'Failed Jobs','value'=>$summary['failed'],'icon'=>'bi-x-circle','bg'=>'bg-danger','text'=>'text-danger'],
        ];
    @endphp
    @foreach($cards as $card)
    <div class="col-6 col-lg">
        <div class="card h-100"><div class="card-body d-flex align-items-center gap-3">
            <span class="{{ $card['bg'] }} bg-opacity-10 {{ $card['text'] }} icon kpi-card rounded d-flex align-items-center justify-content-center flex-shrink-0" style="width:40px;height:40px"><i class="bi {{ $card['icon'] }}" aria-hidden="true"></i></span>
            <div style="min-width:0"><div style="font-size:20px;font-weight:700;font-variant-numeric:tabular-nums">{{ $card['value'] }}</div><div class="text-muted" style="font-size:11px">{{ $card['label'] }}</div></div>
        </div></div>
    </div>
    @endforeach
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('reports.index') }}" class="row g-2 align-items-end" role="search" aria-label="Filter reports">
            <div class="col-12 col-md">
                <label for="report-search" class="form-label" style="font-size:12px">Search</label>
                <input id="report-search" type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Job ID, session, model, video, correlation ID" aria-label="Search reports">
            </div>
            <div class="col-6 col-md-3">
                <label for="report-status" class="form-label" style="font-size:12px">Analysis Status</label>
                <select id="report-status" name="status" class="form-select form-select-sm" aria-label="Filter by analysis status">
                    <option value="">All statuses</option>
                    @foreach($statuses as $s)<option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label for="report-source" class="form-label" style="font-size:12px">Source Type</label>
                <select id="report-source" name="source_type" class="form-select form-select-sm" aria-label="Filter by source type">
                    <option value="">All sources</option>
                    @foreach($sourceTypes as $t)<option value="{{ $t }}" @selected($sourceType === $t)>{{ $t }}</option>@endforeach
                </select>
            </div>
            <div class="col-12 col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm focus-ring"><i class="bi bi-funnel me-1" aria-hidden="true"></i> Filter</button>
                <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary btn-sm focus-ring">Clear</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase"><i class="bi bi-file-text me-2 text-primary" aria-hidden="true"></i> Reportable Analysis Jobs</h2>
        <span class="text-muted" style="font-size:11px">{{ $jobs->total() }} result(s)</span>
    </div>
    @if($jobs->isEmpty())
        <div class="empty-state" role="status">
            <div class="empty-icon"><i class="bi bi-inbox" aria-hidden="true"></i></div>
            <p class="fw-semibold mb-1">No reports found</p>
            <p class="text-muted mb-3" style="font-size:13px">@if($search || $status || $sourceType) No analysis jobs match the current filters. @else No analysis jobs have been recorded yet. @endif</p>
            @if($search || $status || $sourceType)<a href="{{ route('reports.index') }}" class="btn btn-outline-secondary btn-sm focus-ring">Clear filters</a>@endif
        </div>
    @else
    <div class="table-responsive d-none d-md-block">
        <table class="table table-hover align-middle mb-0" style="font-size:13px">
            <caption class="visually-hidden">Reportable analysis jobs</caption>
            <thead><tr><th scope="col">SL</th><th scope="col">Report / Job ID</th><th scope="col">Exam Session</th><th scope="col">Source Type</th><th scope="col">Model Version</th><th scope="col">Analysis Status</th><th scope="col">Review Status</th><th scope="col">Completed Date</th><th scope="col">Actions</th></tr></thead>
            <tbody>
            @foreach($jobs as $i => $job)
                @php
                    $reviewLabel = $job->events_count === 0 ? 'No events' : ($job->pending_events_count > 0 ? 'Pending review' : 'Reviewed');
                    $reviewClass = $job->events_count === 0 ? 'bg-light text-dark' : ($job->pending_events_count > 0 ? 'bg-warning text-dark' : 'bg-success');
                    $hasReport = in_array($job->status, ['completed', 'failed'], true) || $job->source_type === 'live_stream';
                    $isLiveStream = $job->source_type === 'live_stream';
                    $statusClass = $isLiveStream
                        ? ($job->status === 'failed' ? 'bg-danger' : ($job->status === 'processing' ? 'bg-primary' : 'bg-secondary'))
                        : ($job->status === 'completed' ? 'bg-success' : ($job->status === 'failed' ? 'bg-danger' : 'bg-warning text-dark'));
                    $statusLabel = $isLiveStream ? $job->monitoringStatusLabel() : $job->status;
                @endphp
                <tr>
                    <td class="text-muted" style="font-variant-numeric:tabular-nums">{{ $jobs->firstItem() + $i }}</td>
                    <td><span class="fw-semibold">#{{ $job->id }}</span>@if($job->correlation_id)<div><code class="text-mono text-muted" style="font-size:11px" title="{{ $job->correlation_id }}">{{ Str::limit($job->correlation_id, 18) }}</code></div>@endif</td>
                    <td>{{ $job->session->name ?? 'Not assigned' }}@if($job->session?->room)<div class="text-muted" style="font-size:11px">{{ $job->session->room->name }}</div>@endif</td>
                    <td><span class="badge bg-light text-dark border status-badge">{{ $job->source_type }}</span></td>
                    <td>{{ $job->modelVersion ? trim(($job->modelVersion->name ?? '').' '.($job->modelVersion->version ?? '')) : 'Not assigned' }}</td>
                    <td><span class="badge {{ $statusClass }} status-badge">{{ $statusLabel }}</span>@if($job->status === 'failed' && $job->failure_reason)<div class="text-danger" style="font-size:11px;max-width:180px" title="{{ $job->failure_reason }}">{{ Str::limit($job->failure_reason, 60) }}</div>@endif</td>
                    <td><span class="badge {{ $reviewClass }} border status-badge">{{ $reviewLabel }}</span> <span class="text-muted" style="font-size:11px">({{ $job->events_count }} events)</span></td>
                    <td class="text-muted" style="font-size:12px;white-space:nowrap">{{ $job->completed_at?->format('Y-m-d H:i') ?? ($job->failed_at?->format('Y-m-d H:i') ?? '—') }}</td>
                    <td style="white-space:nowrap">
                        @if($hasReport)
                            <a href="{{ route('reports.show', $job) }}" class="btn btn-sm btn-primary focus-ring" aria-label="View report for job {{ $job->id }}"><i class="bi bi-file-text me-1" aria-hidden="true"></i>View Report</a>
                            <a href="{{ route('reports.download', $job) }}" class="btn btn-sm btn-outline-success focus-ring" aria-label="Download report for job {{ $job->id }}"><i class="bi bi-download me-1" aria-hidden="true"></i>Download</a>
                        @else
                            <span class="text-muted" style="font-size:12px">Report pending</span>
                        @endif
                        <a href="{{ route('analysis-jobs.show', $job) }}" class="btn btn-sm btn-outline-secondary focus-ring" aria-label="View analysis job {{ $job->id }}">Job</a>
                        <a href="{{ route('detection-events.index') }}?analysis_job_id={{ $job->id }}" class="btn btn-sm btn-outline-secondary focus-ring" aria-label="View events for job {{ $job->id }}">Events</a>
                        <a href="{{ route('evidence.index') }}?analysis_job_id={{ $job->id }}" class="btn btn-sm btn-outline-secondary focus-ring" aria-label="View evidence for job {{ $job->id }}">Evidence</a>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="d-md-none p-2">
        @foreach($jobs as $i => $job)
            @php
                $reviewLabel = $job->events_count === 0 ? 'No events' : ($job->pending_events_count > 0 ? 'Pending review' : 'Reviewed');
                $hasReport = in_array($job->status, ['completed', 'failed'], true) || $job->source_type === 'live_stream';
                $statusClass = $job->status === 'completed' ? 'bg-success' : ($job->status === 'failed' ? 'bg-danger' : 'bg-warning text-dark');
            @endphp
            <div class="card p-3 mb-2">
                <div class="d-flex justify-content-between gap-2">
                    <span class="fw-semibold">#{{ $job->id }} — {{ $job->session->name ?? 'Not assigned' }}</span>
                    <span class="badge {{ $statusClass }} status-badge">{{ $job->status }}</span>
                </div>
                <div class="text-muted mt-1" style="font-size:12px">{{ $job->source_type }} • {{ $job->modelVersion?->name ?? 'No model' }} {{ $job->modelVersion?->version ?? '' }} • {{ $reviewLabel }} ({{ $job->events_count }} events)</div>
                <div class="text-muted" style="font-size:12px">{{ $job->completed_at?->format('Y-m-d H:i') ?? ($job->failed_at?->format('Y-m-d H:i') ?? 'Not completed') }}</div>
                <div class="d-flex flex-wrap gap-1 mt-2">
                    @if($hasReport)
                        <a href="{{ route('reports.show', $job) }}" class="btn btn-sm btn-primary focus-ring">View Report</a>
                        <a href="{{ route('reports.download', $job) }}" class="btn btn-sm btn-outline-success focus-ring">Download</a>
                    @endif
                    <a href="{{ route('analysis-jobs.show', $job) }}" class="btn btn-sm btn-outline-secondary focus-ring">Job</a>
                    <a href="{{ route('detection-events.index') }}?analysis_job_id={{ $job->id }}" class="btn btn-sm btn-outline-secondary focus-ring">Events</a>
                    <a href="{{ route('evidence.index') }}?analysis_job_id={{ $job->id }}" class="btn btn-sm btn-outline-secondary focus-ring">Evidence</a>
                </div>
            </div>
        @endforeach
    </div>
    <div class="card-footer bg-white d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="text-muted" style="font-size:12px">Showing {{ $jobs->firstItem() }}–{{ $jobs->lastItem() }} of {{ $jobs->total() }}</span>
        {{ $jobs->links() }}
    </div>
    @endif
</div>
@endsection
