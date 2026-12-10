@extends("layouts.bootstrap")
@section("title","Incident #".$incident->id)
@section("content")
@php $canReview = auth()->user()->can('reviewIncidents', \App\Models\IncidentGroup::class); @endphp
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <h2 class="h5 mb-0" style="font-weight:700;">Incident #{{ $incident->id }} — {{ $incident->event_type }} <span class="badge @if($incident->review_status==='reviewed') bg-success @elseif($incident->review_status==='partially_reviewed') bg-info text-dark @else bg-warning text-dark @endif align-middle">{{ $incident->review_status }}</span></h2>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('reviews.index') }}" class="btn btn-sm btn-outline-primary focus-ring">Review Center</a>
        <a href="{{ route('incidents.index') }}" class="btn btn-sm btn-outline-secondary focus-ring">Back to queue</a>
    </div>
</div>
<p class="text-muted" style="font-size:13px;">
    Priority <strong>{{ $incident->review_priority }}</strong> (review sooner — not a cheating probability) ·
    Evidence <strong>{{ $incident->evidence_quality }}</strong> ·
    Reasons: {{ implode(', ', $incident->priority_reasons ?? []) }} ·
    Grouping: {{ $incident->grouping_config_version }} ·
    Job {{ $incident->analysis_job_id }}
    @if($incident->job?->video_asset_id)· <a href="{{ route('playback.show', [$incident->job->video_asset_id, 'job_id' => $incident->analysis_job_id]) }}">Open playback for this job</a>@endif
</p>
<div class="alert alert-warning py-2" role="note" style="font-size:12px;"><i class="bi bi-shield-exclamation me-1" aria-hidden="true"></i> AI observation only — not proof of misconduct. A human decision below is recorded per raw event and never overwrites earlier decisions.</div>

@if($incident->bestEvidence)
<div class="card p-3 mb-3">
    <h3 class="h6">Best evidence</h3>
    <a href="{{ route('evidence.show', $incident->bestEvidence) }}">Evidence #{{ $incident->bestEvidence->id }}</a>
    <span class="text-muted" style="font-size:12px;">frame {{ $incident->bestEvidence->frame_number }} · {{ $incident->bestEvidence->width }}×{{ $incident->bestEvidence->height }}</span>
    <div class="mt-2"><a href="{{ route('evidence.show', $incident->bestEvidence) }}"><img src="{{ route('evidence.show', $incident->bestEvidence) }}" alt="Best evidence for incident {{ $incident->id }}" loading="lazy" style="max-width:480px;width:100%;height:auto;border-radius:8px;border:1px solid var(--color-border);display:block;"></a></div>
</div>
@endif

<div class="card mb-3">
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
                <td style="font-size:12px;">
                    @forelse($e->reviewDecisions as $d)
                        <div><span class="badge @if($d->decision==='confirmed_suspicious') bg-danger @elseif($d->decision==='dismissed_normal') bg-success @else bg-info text-dark @endif">{{ $d->decision }}</span> {{ $d->reviewer->name ?? '' }} @if($d->note)· {{ $d->note }}@endif <span class="text-muted">{{ $d->created_at?->format('Y-m-d H:i') }}</span></div>
                    @empty — @endforelse
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-muted p-3">No raw events linked.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>

<div class="card" id="review">
    <div class="card-header bg-white"><h3 class="h6 mb-0"><i class="bi bi-person-check me-2 text-info" aria-hidden="true"></i>Human Review</h3></div>
    <div class="card-body">
        @if($canReview)
        <p class="text-muted" style="font-size:12px;">Record a decision for a raw event. Confirming suspicious means the observation warrants escalation — it does not by itself determine academic misconduct.</p>
        @foreach($incident->events as $e)
        <form method="POST" action="{{ route('detection-events.review', $e) }}" class="border rounded p-3 mb-3">
            @csrf
            <input type="hidden" name="from_review_center" value="1">
            <input type="hidden" name="tab" value="{{ request('tab', 'smart') }}">
            <div class="d-flex flex-column flex-md-row justify-content-between gap-1 mb-2">
                <strong style="font-size:13px;">Event #{{ $e->id }} — {{ $e->event_type }} · Track {{ $e->temporary_track_id ?? '—' }}</strong>
                <span class="text-muted" style="font-size:12px;">Current status: {{ $e->review_status }} · <a href="{{ route('detection-events.show', $e) }}">Open event detail</a></span>
            </div>
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4"><label class="form-label" for="decision-{{ $e->id }}" style="font-size:12px;">Decision</label>
                    <select id="decision-{{ $e->id }}" name="decision" class="form-select form-select-sm" required>
                        <option value="confirmed_suspicious">Confirm suspicious</option>
                        <option value="dismissed_normal">Dismiss as normal</option>
                        <option value="needs_further_review">Needs further review</option>
                    </select></div>
                <div class="col-12 col-md-5"><label class="form-label" for="note-{{ $e->id }}" style="font-size:12px;">Reviewer notes</label>
                    <input id="note-{{ $e->id }}" type="text" name="note" class="form-control form-control-sm" maxlength="500" placeholder="Optional note (max 500 characters)"></div>
                <div class="col-12 col-md-3 d-grid"><button type="submit" class="btn btn-sm btn-primary focus-ring"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Record decision</button></div>
            </div>
        </form>
        @endforeach
        @else
        <p class="text-muted mb-0" style="font-size:13px;"><i class="bi bi-lock me-1" aria-hidden="true"></i>Your role can view this incident and its evidence, but cannot record review decisions. Decisions require the reviewer, system administrator, or exam administrator role.</p>
        @endif
    </div>
</div>
@endsection
