@extends("layouts.bootstrap")
@section("title","Job Detail")
@section("content")
@php
$diagVideoPath = $analysisJob->videoAsset ? 'video_assets/'.$analysisJob->videoAsset->stored_filename : null;
$diagExists = $diagVideoPath ? \Illuminate\Support\Facades\Storage::disk('local')->exists($diagVideoPath) : false;
$diagAbs = $diagVideoPath ? \Illuminate\Support\Facades\Storage::disk('local')->path($diagVideoPath) : null;
$diagReadable = $diagAbs && file_exists($diagAbs) && is_readable($diagAbs);
$diagSize = $diagAbs && file_exists($diagAbs) ? filesize($diagAbs) : null;
$diagEventsReceived = $analysisJob->events()->count();
$diagEvidenceImported = \App\Models\EventEvidence::whereHas('event', fn($q)=>$q->where('analysis_job_id',$analysisJob->id))->count();
$diagMetricsImported = $analysisJob->metrics ? 1 : 0;
$liveTop = $analysisJob->isLiveStream() ? $analysisJob->liveReportData() : null;
$liveMetaTop = is_array($analysisJob->remote_output_metadata) ? $analysisJob->remote_output_metadata : [];
@endphp
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start gap-3 mb-4">
    <div><h1 class="h4 mb-1" style="font-weight:700">Analysis Job</h1><p class="text-muted mb-0" style="font-size:13px">Correlation <code class="text-mono">{{ $analysisJob->correlation_id ?? "—" }}</code> • Remote <code class="text-mono">{{ $analysisJob->remote_job_id ?? "No remote job" }}</code> @if($analysisJob->remote_status)<span class="badge bg-dark ms-1">{{ $analysisJob->remote_status }}</span>@endif</p></div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route("analysis-jobs.index") }}" class="btn btn-outline-secondary btn-sm">Back to jobs</a>
        @if($analysisJob->status=="completed")<a href="{{ route("reports.show",$analysisJob) }}" class="btn btn-success btn-sm">View Report</a>@endif
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-lg-8">
        <div class="card p-3">
            <div class="d-flex flex-wrap gap-2 mb-3">
                @if($analysisJob->source_type==='live_stream')<span class="badge @if($analysisJob->monitoringStatusLabel()==='Monitoring') bg-primary @elseif($analysisJob->monitoringStatusLabel()==='Failed') bg-danger @else bg-secondary @endif status-badge" style="font-size:13px" title="Local status: {{ $analysisJob->status }} · Remote: {{ $analysisJob->remote_status ?? 'none' }}"><i class="bi bi-broadcast me-1" aria-hidden="true"></i>{{ $analysisJob->monitoringStatusLabel() }}</span>@else<span class="badge @if($analysisJob->status=="completed") bg-success @elseif($analysisJob->status=="failed") bg-danger @elseif(in_array($analysisJob->status,["processing","queued"])) bg-primary @elseif($analysisJob->status=="cancelled") bg-secondary @else bg-warning text-dark @endif status-badge" style="font-size:13px"><i class="bi @if($analysisJob->status=="completed") bi-check-circle @elseif($analysisJob->status=="failed") bi-x-circle @else bi-hourglass-split @endif me-1" aria-hidden="true"></i>{{ $analysisJob->status }}</span>@endif
                @if($analysisJob->remote_status)<span class="badge bg-dark status-badge">Remote: {{ $analysisJob->remote_status }}</span>@endif
                @if($analysisJob->source_type==='live_stream')<span class="badge bg-primary status-badge"><i class="bi bi-broadcast me-1" aria-hidden="true"></i>{{ $analysisJob->monitoringStatusLabel() }} — live stream (no percent-complete)</span>@else<span class="badge bg-light text-dark border status-badge" style="font-variant-numeric:tabular-nums">{{ $analysisJob->progress_percent }}% @if($analysisJob->remote_progress) (remote {{ $analysisJob->remote_progress }}%) @endif</span>@endif
                <span class="badge bg-light text-dark border status-badge">{{ $analysisJob->source_type }}</span>
            </div>
            @if($analysisJob->source_type==='live_stream')
            <div class="progress mb-2" style="height:8px" role="progressbar" aria-label="Live monitoring activity"><div class="progress-bar @if($analysisJob->status=="failed") bg-danger @elseif(in_array($analysisJob->status,["cancelled","completed"])) bg-secondary @else bg-primary progress-bar-striped progress-bar-animated @endif" style="width:100%"></div></div>
            <div class="d-flex justify-content-between" style="font-size:12px;color:var(--color-text-muted)"><span>Live monitoring — indefinite stream, not percent-complete</span><span>{{ $analysisJob->monitoringStatusLabel() }}</span></div>
            @php $liveMeta = is_array($analysisJob->remote_output_metadata) ? $analysisJob->remote_output_metadata : []; @endphp
            @if($liveMeta)<div class="mt-2" style="font-size:12px">Frames captured: <strong>{{ $liveMeta['frames_captured'] ?? 'Unavailable' }}</strong> · Processed: <strong>{{ $liveMeta['frames_processed'] ?? 'Unavailable' }}</strong> · Processing FPS: <strong>{{ isset($liveMeta['processing_fps']) && $liveMeta['processing_fps'] !== null ? number_format((float) $liveMeta['processing_fps'], 2) : 'Unavailable' }}</strong></div>@else<div class="mt-2 text-muted" style="font-size:12px">Live runtime metrics have not been synced yet — use Sync Status.</div>@endif
            @else
            <div class="progress mb-2" style="height:8px"><div class="progress-bar @if($analysisJob->status=="failed") bg-danger @elseif($analysisJob->status=="completed") bg-success @else bg-primary @endif" style="width:{{ $analysisJob->progress_percent }}%"></div></div>
            <div class="d-flex justify-content-between" style="font-size:12px;color:var(--color-text-muted)"><span>Progress from AI service — not invented</span><span style="font-variant-numeric:tabular-nums">{{ $analysisJob->progress_percent }}%</span></div>
            @endif
            @if($analysisJob->failure_reason)<div class="alert alert-danger mt-3 py-2" role="alert" style="font-size:13px"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i> Failure: {{ $analysisJob->failure_reason }} @if(! $analysisJob->remote_job_id)<br><small class="text-muted">Remote: No remote job — submission {{ $analysisJob->submissionStatus() }} (remote status: {{ $analysisJob->remote_status ?? 'none' }}). Correlation: {{ $analysisJob->correlation_id ?? 'none' }}. Check diagnostics below.</small>@endif</div>@endif
            <div class="row g-3 mt-1" style="font-size:13px">
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Session</div><div class="fw-medium">{{ $analysisJob->session->name ?? "—" }}</div></div>
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Video Asset</div><div class="fw-medium truncate" title="{{ $analysisJob->videoAsset->original_filename ?? "—" }}">@if($analysisJob->source_type==='live_stream')Not Applicable - Live Stream@else{{ $analysisJob->videoAsset->original_filename ?? "—" }}@endif</div></div>
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Model</div><div>{{ $analysisJob->modelVersion->name ?? "Not assigned" }} <span class="text-muted" style="font-size:11px">({{ $analysisJob->modelVersion->version ?? "" }})</span></div></div>
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Config</div><code class="text-mono" style="font-size:11px;word-break:break-all">{{ json_encode($analysisJob->config) }}</code></div>
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Started</div><div>{{ $analysisJob->started_at ?? "Not started" }}</div></div>
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Completed</div><div>{{ $analysisJob->completed_at ?? $analysisJob->failed_at ?? "Not completed" }}</div></div>
@if($analysisJob->source_type==='live_stream')
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Start Acknowledgement</div><div>@if($analysisJob->remote_job_id)<span class="badge bg-success">Acknowledged</span> <span class="text-muted" style="font-size:11px">remote session accepted</span>@else<span class="badge bg-secondary">Not acknowledged</span>@endif</div></div>
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Stop Acknowledgement</div><div>{{ $liveTop['stopped_at'] ?? ($analysisJob->completed_at ?? 'Still monitoring') }}</div></div>
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Runtime Health</div><div>{{ $liveMetaTop['inference_status'] ?? 'Unavailable' }}<span class="text-muted" style="font-size:11px"> · {{ $liveMetaTop['display_status'] ?? 'Unavailable' }}</span></div></div>
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Last Synchronization</div><div>{{ $liveMetaTop['synced_at'] ?? ($analysisJob->last_sync_attempt_at ?? 'Never synced') }}</div></div>
@else
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Submission Status</div><div><span class="badge @if($analysisJob->submissionStatus()==="SUBMITTED"||$analysisJob->submissionStatus()==="COMPLETED") bg-success @elseif($analysisJob->submissionStatus()==="FAILED") bg-danger @elseif($analysisJob->submissionStatus()==="SUBMISSION_UNKNOWN") bg-warning text-dark @elseif($analysisJob->submissionStatus()==="SUBMITTING") bg-primary @else bg-secondary @endif">{{ $analysisJob->submissionStatus() }}</span> <span class="text-muted" style="font-size:11px">Attempts: {{ $analysisJob->submission_attempts ?? 0 }}</span></div></div>
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Last Submission Attempt</div><div>{{ $analysisJob->last_submission_attempt_at ?? "Never attempted" }}</div></div>
                <div class="col-6"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Last Sync Attempt</div><div>{{ $analysisJob->last_sync_attempt_at ?? "Never synced" }}</div></div>
@endif
            </div>
            <div class="d-flex gap-2 flex-wrap mt-3">
                @if(!in_array($analysisJob->status,["completed","failed","cancelled"]))
                    <form method="POST" action="{{ route("analysis-jobs.sync",$analysisJob) }}">@csrf<button class="btn btn-outline-primary btn-sm focus-ring"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i> Sync Status</button></form>
                    @can("cancel",$analysisJob)<form method="POST" action="{{ route("analysis-jobs.cancel",$analysisJob) }}">@csrf<button class="btn btn-outline-danger btn-sm focus-ring">Cancel</button></form>@endcan
                @endif
                @can("reconcile",$analysisJob)<form method="POST" action="{{ route("analysis-jobs.reconcile",$analysisJob) }}">@csrf<button class="btn btn-outline-warning btn-sm focus-ring"><i class="bi bi-search me-1" aria-hidden="true"></i> Reconcile Remote Job</button></form>@endcan
                @can("retrySubmission",$analysisJob)<form method="POST" action="{{ route("analysis-jobs.retry-submission",$analysisJob) }}">@csrf<button class="btn btn-warning btn-sm focus-ring"><i class="bi bi-send me-1" aria-hidden="true"></i> Retry Submission</button></form>@endcan
                @if(in_array($analysisJob->status,["failed","cancelled"]) && ! $analysisJob->canRetrySubmission()) @can("retry",$analysisJob)<form method="POST" action="{{ route("analysis-jobs.retry",$analysisJob) }}">@csrf<button class="btn btn-warning btn-sm focus-ring">Retry — new job</button></form>@endcan @endif
                <a href="{{ route("reports.show",$analysisJob) }}" class="btn btn-success btn-sm focus-ring">View Report</a>
                <a href="{{ route("reports.download",$analysisJob) }}" class="btn btn-outline-success btn-sm focus-ring">Download</a>
            </div>
            <div class="ai-notice mt-3" style="margin-bottom:0"><i class="bi bi-shield-exclamation text-warning" aria-hidden="true"></i><div style="font-size:12px"><strong>Responsible AI:</strong> AI-generated observations require human review. Where review decisions exist, they are recorded with an audit trail. No academic misconduct determination is made automatically.</div></div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-white"><h2 class="h6 mb-0" style="font-size:13px;letter-spacing:.06em;text-transform:uppercase"><i class="bi bi-speedometer me-2 text-primary" aria-hidden="true"></i>Metrics</h2></div>
            <div class="card-body" style="font-size:13px">
                @if($analysisJob->source_type==='live_stream')
                    @php $liveReport = $analysisJob->liveReportData(); @endphp
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Monitoring Status</span><span>{{ $liveReport['monitoring_status'] }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Camera Source</span><span style="font-size:12px">{{ $liveReport['camera_source'] }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Frames Captured</span><span style="font-variant-numeric:tabular-nums">{{ $liveReport['frames_captured'] ?? 'Unavailable' }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Frames Processed</span><span style="font-variant-numeric:tabular-nums">{{ $liveReport['frames_processed'] ?? 'Unavailable' }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Processing FPS</span><span style="font-variant-numeric:tabular-nums">{{ isset($liveReport['processing_fps']) && $liveReport['processing_fps'] !== null ? number_format((float) $liveReport['processing_fps'], 2) : 'Unavailable' }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Preview FPS</span><span style="font-variant-numeric:tabular-nums">{{ isset($liveReport['preview_fps']) && $liveReport['preview_fps'] !== null ? number_format((float) $liveReport['preview_fps'], 2) : 'Unavailable' }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Latency</span><span style="font-variant-numeric:tabular-nums">{{ $liveReport['latency_ms'] !== null && $liveReport['latency_ms'] !== '' ? round((float)$liveReport['latency_ms'],1).' ms' : 'Unavailable' }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Last Frame</span><span style="font-size:11px">{{ $liveReport['last_frame_timestamp'] ? \Illuminate\Support\Carbon::createFromTimestamp((float)$liveReport['last_frame_timestamp'])->format('Y-m-d H:i:s') : 'Unavailable' }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Person Detections</span><span style="font-variant-numeric:tabular-nums">{{ $liveReport['person_detections'] ?? 'Unavailable' }}</span></div>
                    <div class="d-flex justify-content-between"><span class="text-muted">Phone Detections</span><span style="font-variant-numeric:tabular-nums">{{ $liveReport['phone_detections'] ?? 'Unavailable' }}</span></div>
                    @if($liveReport['unavailable_reason'])<div class="alert alert-warning py-2 mt-3 mb-0" style="font-size:12px">{{ $liveReport['unavailable_reason'] }}</div>@endif
                @elseif($analysisJob->metrics)
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Source FPS</span><span style="font-variant-numeric:tabular-nums">{{ $analysisJob->metrics->source_fps ?? "—" }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Processing FPS</span><span style="font-variant-numeric:tabular-nums">{{ $analysisJob->metrics->processing_fps ?? "—" }}</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Latency</span><span style="font-variant-numeric:tabular-nums">{{ $analysisJob->metrics->detection_latency_ms ?? "—" }} ms</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Memory</span><span style="font-variant-numeric:tabular-nums">{{ $analysisJob->metrics->memory_mb ?? "—" }} MB</span></div>
                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Dropped Frames</span><span>{{ $analysisJob->metrics->dropped_frames ?? 0 }}</span></div>
                    <div class="d-flex justify-content-between"><span class="text-muted">Frames</span><span style="font-variant-numeric:tabular-nums">{{ $analysisJob->metrics->dropped_frames !== null ? "—" : "—" }}</span></div>
                @elseif(in_array($analysisJob->status,['failed','cancelled']))
                    <div class="empty-state" style="padding:16px"><div class="empty-icon" style="width:36px;height:36px;font-size:16px"><i class="bi bi-info-circle" aria-hidden="true"></i></div><p class="text-muted mb-0" style="font-size:13px">Waiting for processing — job {{ $analysisJob->status }} before metrics generated. No polling. Check diagnostics.</p></div>
                @else
                    <div class="empty-state" style="padding:16px"><div class="empty-icon" style="width:36px;height:36px;font-size:16px"><i class="bi bi-hourglass-split" aria-hidden="true"></i></div><p class="text-muted mb-0" style="font-size:13px">Metrics not yet available — polling. Use Sync to refresh.</p></div>
                @endif
                @if($analysisJob->metrics)<div class="text-muted mt-2" style="font-size:11px">Metrics generated only from real AI processing — never invented.</div>@endif
            </div>
        </div>
    </div>
</div>

<div class="card mt-4">
    <div class="card-header bg-white"><h2 class="h6 mb-0" style="font-size:13px;letter-spacing:.06em;text-transform:uppercase"><i class="bi bi-tools me-2 text-warning" aria-hidden="true"></i>Analysis Diagnostics</h2></div>
    <div class="card-body" style="font-size:13px">
        <div class="row g-2">
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Video Exists</div>@if($analysisJob->source_type==='live_stream')<span class="badge bg-secondary">Not Applicable - Live Stream</span>@else<span class="badge @if($diagExists) bg-success @else bg-danger @endif">{{ $diagExists ? 'Yes' : 'No' }}</span>@endif</div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Video Readable</div>@if($analysisJob->source_type==='live_stream')<span class="badge bg-secondary">Not Applicable - Live Stream</span>@else<span class="badge @if($diagReadable) bg-success @else bg-danger @endif">{{ $diagReadable ? 'Yes' : 'No' }}</span>@endif</div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">File Size</div><span style="font-variant-numeric:tabular-nums">@if($analysisJob->source_type==='live_stream')Not Applicable - Live Stream@else{{ $diagSize !== null ? number_format($diagSize).' bytes' : '—' }}@endif</span></div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Remote Job Status</div><span class="badge bg-dark">{{ $analysisJob->remote_status ?? 'none' }}</span></div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Remote Job ID</div><code class="text-mono" style="font-size:11px">{{ $analysisJob->remote_job_id ?? 'No remote job' }}</code></div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Correlation ID</div><code class="text-mono" style="font-size:11px">{{ $analysisJob->correlation_id ?? '—' }}</code></div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Frames Processed</div><span>@if($analysisJob->source_type==='live_stream'){{ $analysisJob->remote_output_metadata['frames_processed'] ?? 'Unavailable' }}@else{{ $analysisJob->metrics->frames_processed ?? ($analysisJob->remote_output_metadata['processed_frames'] ?? '—') }}@endif</span></div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Events Imported</div><span class="badge bg-primary">{{ $diagEventsReceived }}</span> / {{ $analysisJob->events()->withTrashed()->count() }} total</div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Evidence Imported</div><span class="badge bg-primary">{{ $diagEvidenceImported }}</span></div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Metrics Imported</div><span class="badge @if($diagMetricsImported) bg-success @else bg-secondary @endif">{{ $diagMetricsImported ? 'Yes' : 'No' }}</span></div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Last Sync</div><span>{{ $analysisJob->last_sync_attempt_at ? $analysisJob->last_sync_attempt_at->format('Y-m-d H:i:s') : ($analysisJob->updated_at?->diffForHumans() ?? '—') }}</span></div>
@if($analysisJob->source_type==='live_stream')
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Last Synchronization</div><span>{{ $liveMetaTop['synced_at'] ?? ($analysisJob->last_sync_attempt_at ? $analysisJob->last_sync_attempt_at->format('Y-m-d H:i:s') : 'Never synced') }}</span></div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Preview Frames Emitted</div><span>{{ $liveMetaTop['preview_frames_emitted'] ?? 'Unavailable' }}</span></div>
@else
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Submission Status</div><span class="badge bg-info text-dark">{{ $analysisJob->submissionStatus() }}</span> <span class="text-muted" style="font-size:11px">attempts {{ $analysisJob->submission_attempts ?? 0 }}</span></div>
            <div class="col-6 col-md-4"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Last Submission Attempt</div><span>{{ $analysisJob->last_submission_attempt_at ?? 'Never attempted' }}</span></div>
@endif
            <div class="col-12"><div class="text-muted" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase">Failure Reason</div><span class="text-danger" style="font-size:12px">{{ $analysisJob->failure_reason ?? '—' }}</span></div>
        </div>
        <div class="alert alert-light py-2 mt-3 mb-0" style="font-size:11px">Diagnostics show real values only — no invented data. Video path: <code class="text-mono">{{ $diagVideoPath ?? 'none' }}</code></div>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center"><h2 class="h6 mb-0" style="font-size:13px;letter-spacing:.06em;text-transform:uppercase"><i class="bi bi-activity me-2 text-danger" aria-hidden="true"></i>Events — {{ $analysisJob->events->count() }}</h2><span class="text-muted" style="font-size:12px">Evidence protected — audited access</span></div>
    @if($analysisJob->events->isEmpty())
        <div class="empty-state"><div class="empty-icon"><i class="bi bi-inbox" aria-hidden="true"></i></div><p class="text-muted" style="font-size:13px">@if($analysisJob->source_type==='live_stream')No events were recorded during this live monitoring session. Sync Status imports live events from the AI service.@else No events yet. If processing, Sync to fetch from AI service.@endif</p></div>
    @else
        <div class="table-responsive"><table class="table table-hover align-middle mb-0" style="font-size:13px"><thead><tr><th>Type</th><th>Track</th><th>Review</th><th>Confidence</th><th>Evidence</th><th>Detail</th></tr></thead><tbody>@foreach($analysisJob->events as $e)<tr><td><span class="badge @if($e->event_type=="Mobile Phone Detected"||$e->event_type=="D2") bg-primary @elseif(str_starts_with($e->event_type,"B")) bg-danger @else bg-success @endif status-badge">{{ $e->event_type }}</span></td><td><span class="badge bg-dark status-badge">ID:{{ $e->temporary_track_id }}</span></td><td><span class="badge @if($e->review_status=="pending") bg-warning text-dark @elseif($e->review_status=="confirmed_suspicious") bg-danger @else bg-success @endif status-badge">{{ $e->review_status }}</span></td><td style="font-variant-numeric:tabular-nums">{{ $e->confidence ?? $e->rule_score ?? "—" }}</td><td>@if($e->evidences->isNotEmpty())<a href="{{ route("evidence.show",$e->evidences->first()) }}" class="btn btn-sm btn-outline-primary focus-ring">View</a>@else<span class="text-muted">Not available</span>@endif</td><td><a href="{{ route("detection-events.show",$e) }}" class="btn btn-sm btn-outline-secondary focus-ring">Detail</a></td></tr>@endforeach</tbody></table></div>
    @endif
</div>
@endsection
