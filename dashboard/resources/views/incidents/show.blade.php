@extends("layouts.bootstrap")
@section("title","Incident #".$incident->id)
@section("content")
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h5 mb-0" style="font-weight:700;">Incident #{{ $incident->id }} — {{ $incident->event_type }}</h2>
    <a href="{{ route('incidents.index') }}" class="btn btn-sm btn-outline-secondary">Back to queue</a>
</div>
<p class="text-muted" style="font-size:13px;">
    Priority <strong>{{ $incident->review_priority }}</strong> (review sooner — not a cheating probability) ·
    Evidence <strong>{{ $incident->evidence_quality }}</strong> ·
    Reasons: {{ implode(', ', $incident->priority_reasons ?? []) }} ·
    Grouping: {{ $incident->grouping_config_version }} ·
    Job {{ $incident->analysis_job_id }}
    @if($incident->job?->video_asset_id)· <a href="{{ route('playback.show', [$incident->job->video_asset_id, 'job_id' => $incident->analysis_job_id]) }}">Open playback for this job</a>@endif
</p>

@if($incident->bestEvidence)
<div class="card p-3 mb-3">
    <h3 class="h6">Best evidence</h3>
    <a href="{{ route('evidence.show', $incident->bestEvidence) }}">Evidence #{{ $incident->bestEvidence->id }}</a>
    <span class="text-muted" style="font-size:12px;">frame {{ $incident->bestEvidence->frame_number }} · {{ $incident->bestEvidence->width }}×{{ $incident->bestEvidence->height }}</span>
</div>
@endif

<div class="card">
    <div class="card-header bg-white"><h3 class="h6 mb-0">Linked raw events ({{ $incident->raw_event_count }})</h3></div>
    <div class="table-responsive">
    <table class="table table-sm mb-0">
        <thead><tr><th>Event</th><th>Time (s)</th><th>Track</th><th>Evidence</th><th>Review status</th><th>Decisions</th></tr></thead>
        <tbody>
        @forelse($incident->events as $e)
            <tr>
                <td><a href="{{ route('detection-events.show', $e) }}">#{{ $e->id }}</a> {{ $e->event_type }}</td>
                <td>{{ $e->started_at_seconds !== null ? number_format($e->started_at_seconds, 2) : '—' }}</td>
                <td>{{ $e->temporary_track_id }}</td>
                <td>{{ $e->evidences->count() }}</td>
                <td>{{ $e->review_status }}</td>
                <td style="font-size:12px;">{{ $e->reviewDecisions->pluck('decision')->implode(', ') ?: '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-muted p-3">No raw events linked.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>
@endsection
