@extends("layouts.bootstrap")
@section("title","Review Center")
@section("content")
@php
    $tabDefs = [
        'smart' => ['label' => 'Smart Review Queue', 'count' => $stats['smart_queue'] ?? 0],
        'pending' => ['label' => 'Pending Reviews', 'count' => $stats['pending'] ?? 0],
        'reviewed' => ['label' => 'Reviewed Incidents', 'count' => $stats['reviewed'] ?? 0],
        'needs_review' => ['label' => 'Needs Further Review', 'count' => $stats['needs_review'] ?? 0],
        'history' => ['label' => 'Review History', 'count' => null],
        'all' => ['label' => 'All Incidents', 'count' => $stats['grouped_incidents'] ?? 0],
    ];
    $filterParams = request()->except(['tab', 'page']);
@endphp

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <div>
        <h2 class="h5 mb-1" style="font-weight:700;">Review Center</h2>
        <p class="text-muted mb-0" style="font-size:13px;">Unified human review of grouped incidents. Priority means <strong>review sooner</strong> — never a cheating probability. An AI alert is not proof of misconduct; only an authorized reviewer records a decision.</p>
    </div>
    <span class="badge bg-dark status-badge flex-shrink-0"><i class="bi bi-shield-check me-1" aria-hidden="true"></i> {{ $stats['grouped_incidents'] ?? 0 }} incidents</span>
</div>

<div class="row g-3 mb-3">
    @foreach(['raw_events'=>'Raw events','grouped_incidents'=>'Grouped incidents','high'=>'High priority','medium'=>'Medium priority','low'=>'Low priority','pending'=>'Pending','reviewed'=>'Reviewed','needs_review'=>'Needs further review'] as $k=>$label)
    <div class="col-6 col-md-3 col-xl-auto flex-xl-fill"><div class="card p-2 text-center h-100"><div class="text-muted" style="font-size:11px;text-transform:uppercase;">{{ $label }}</div><div style="font-size:20px;font-weight:700;">{{ $stats[$k] ?? 0 }}</div></div></div>
    @endforeach
</div>

<nav aria-label="Review Center sections">
    <ul class="nav nav-tabs flex-nowrap mb-3" role="tablist" id="reviewTabs" style="overflow-x:auto;overflow-y:hidden;">
        @foreach($tabDefs as $key => $def)
        <li class="nav-item" role="presentation" style="white-space:nowrap;">
            <a class="nav-link {{ $tab === $key ? 'active' : '' }}" role="tab" id="tab-{{ $key }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @if($tab === $key) aria-current="page" @endif href="{{ route('reviews.index', array_merge($filterParams, ['tab' => $key])) }}">{{ $def['label'] }}@if($def['count'] !== null) <span class="badge {{ $tab === $key ? 'bg-primary' : 'bg-secondary' }} ms-1">{{ $def['count'] }}</span>@endif</a>
        </li>
        @endforeach
    </ul>
</nav>

@if(session('success'))<div class="alert alert-success py-2" role="alert" style="font-size:13px;">{{ session('success') }}</div>@endif

<form method="GET" action="{{ route('reviews.index') }}" class="card p-3 mb-3">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <div class="row g-2">
        @if($tab !== 'history')
        <div class="col-6 col-md-2"><label class="form-label" for="f-event-type" style="font-size:12px;">Event type</label>
            <select id="f-event-type" name="event_type" class="form-select form-select-sm"><option value="">All</option>
            @foreach(['D1','D2','D3','B1','B2','B3','B4','B5','S1','S2','S3'] as $c)<option value="{{ $c }}" @selected(request('event_type')===$c)>{{ $c }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label" for="f-priority" style="font-size:12px;">Priority</label>
            <select id="f-priority" name="priority" class="form-select form-select-sm"><option value="">All priorities</option>
            @foreach(['high','medium','low'] as $p)<option value="{{ $p }}" @selected(request('priority')===$p)>{{ ucfirst($p) }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label" for="f-quality" style="font-size:12px;">Evidence quality</label>
            <select id="f-quality" name="evidence_quality" class="form-select form-select-sm"><option value="">All</option>
            @foreach(['high','medium','low','insufficient'] as $q)<option value="{{ $q }}" @selected(request('evidence_quality')===$q)>{{ ucfirst($q) }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label" for="f-status" style="font-size:12px;">Review status</label>
            <select id="f-status" name="review_status" class="form-select form-select-sm"><option value="">All</option>
            @foreach(['pending','partially_reviewed','reviewed'] as $s)<option value="{{ $s }}" @selected(request('review_status')===$s)>{{ $s }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label" for="f-track" style="font-size:12px;">Track ID</label><input id="f-track" type="number" name="track_id" class="form-control form-control-sm" value="{{ request('track_id') }}"></div>
        <div class="col-6 col-md-2"><label class="form-label" for="f-job" style="font-size:12px;">Analysis job</label>
            <select id="f-job" name="job_id" class="form-select form-select-sm"><option value="">All</option>
            @foreach($jobs as $j)<option value="{{ $j->id }}" @selected((string)request('job_id')===(string)$j->id)>Job {{ $j->id }} ({{ $j->status }})</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label" for="f-from" style="font-size:12px;">From (sec)</label><input id="f-from" type="number" step="0.1" name="from_seconds" class="form-control form-control-sm" value="{{ request('from_seconds') }}"></div>
        <div class="col-6 col-md-2"><label class="form-label" for="f-to" style="font-size:12px;">To (sec)</label><input id="f-to" type="number" step="0.1" name="to_seconds" class="form-control form-control-sm" value="{{ request('to_seconds') }}"></div>
        @else
        <div class="col-6 col-md-3"><label class="form-label" for="f-decision" style="font-size:12px;">Decision</label>
            <select id="f-decision" name="decision" class="form-select form-select-sm"><option value="">All decisions</option>
            @foreach(['confirmed_suspicious','dismissed_normal','needs_further_review'] as $d)<option value="{{ $d }}" @selected(request('decision')===$d)>{{ $d }}</option>@endforeach</select></div>
        @endif
        <div class="col-12 col-md-2 d-flex align-items-end gap-2 flex-wrap"><button type="submit" class="btn btn-sm btn-primary focus-ring"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button><a class="btn btn-sm btn-outline-secondary focus-ring" href="{{ route('reviews.index', ['tab' => $tab]) }}">Reset</a></div>
    </div>
</form>

@if($tab === 'history')
<div class="card">
    <div class="card-header bg-white"><h3 class="h6 mb-0">Review History <span class="text-muted" style="font-weight:400;font-size:12px;">— append-only record of every human decision; earlier decisions are never overwritten</span></h3></div>
    <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Decision</th><th>Event</th><th>Incident</th><th>Reviewer</th><th>Note</th><th>Recorded</th></tr></thead>
        <tbody>
        @forelse($decisions as $d)
            <tr>
                <td><span class="badge @if($d->decision==='confirmed_suspicious') bg-danger @elseif($d->decision==='dismissed_normal') bg-success @else bg-info text-dark @endif">{{ $d->decision }}</span></td>
                <td>@if($d->event)<a href="{{ route('detection-events.show', $d->event) }}">#{{ $d->event->id }}</a> <span class="badge bg-dark">{{ $d->event->event_type }}</span>@else — @endif</td>
                <td>@if($d->event?->incidentGroup)<a href="{{ route('incidents.show', $d->event->incidentGroup) }}">Incident #{{ $d->event->incidentGroup->id }}</a>@else — @endif</td>
                <td>{{ $d->reviewer->name ?? '—' }}</td>
                <td style="font-size:12px;">{{ $d->note ?: '—' }}</td>
                <td style="font-size:12px;white-space:nowrap;">{{ $d->created_at?->format('Y-m-d H:i') ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-muted p-3">No review decisions recorded yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    <div class="card-footer bg-white">{{ $decisions->links() }}</div>
</div>
@else
<div class="card">
    <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Priority</th><th>Event Type</th><th>Track ID</th><th>Evidence Quality</th><th>Best Evidence</th><th>Review Status</th><th>Actions</th></tr></thead>
        <tbody>
        @forelse($incidents as $inc)
            <tr>
                <td><span class="badge @if($inc->review_priority==='high') bg-danger @elseif($inc->review_priority==='medium') bg-warning text-dark @else bg-secondary @endif">{{ $inc->review_priority }}</span><div class="text-muted" style="font-size:11px;">{{ implode(', ', $inc->priority_reasons ?? []) }}</div></td>
                <td><span class="badge bg-dark">{{ $inc->event_type }}</span>@if($inc->event_type==='D3') <span class="text-muted" style="font-size:11px;">informational</span>@endif @if($inc->event_type==='S3') <span class="text-muted" style="font-size:11px;">diagnostic</span>@endif @if($inc->event_type==='B4') <span class="text-muted" style="font-size:11px;">experimental</span>@endif<div class="text-muted" style="font-size:11px;">Incident <a href="{{ route('incidents.show', $inc) }}">#{{ $inc->id }}</a> · {{ $inc->raw_event_count }} raw event(s)<br>{{ $inc->started_at_seconds !== null ? number_format($inc->started_at_seconds,1).'s' : ('frame '.$inc->started_at_frame) }}</div></td>
                <td>{{ $inc->temporary_track_id ?? '—' }}</td>
                <td>{{ $inc->evidence_quality }}</td>
                <td>@if($inc->bestEvidence)<a href="{{ route('evidence.show', $inc->bestEvidence) }}"><img src="{{ route('evidence.show', $inc->bestEvidence) }}" alt="Best evidence for incident {{ $inc->id }}" loading="lazy" style="width:96px;height:auto;border-radius:6px;border:1px solid var(--color-border);display:block;"></a><a href="{{ route('evidence.show', $inc->bestEvidence) }}" style="font-size:12px;">View evidence</a>@else <span class="text-muted">—</span> @endif</td>
                <td><span class="badge @if($inc->review_status==='reviewed') bg-success @elseif($inc->review_status==='partially_reviewed') bg-info text-dark @else bg-warning text-dark @endif">{{ $inc->review_status }}</span></td>
                <td>
                    <div class="d-flex gap-1 flex-wrap">
                        <a class="btn btn-sm btn-outline-primary focus-ring" href="{{ route('incidents.show', $inc) }}">View incident</a>
                        @if($canReview)<a class="btn btn-sm btn-primary focus-ring" href="{{ route('incidents.show', $inc) }}#review">Review</a>@endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-muted p-3">No incidents in this section match the current filters. Raw events remain available under <a href="{{ route('detection-events.index') }}">Detection Events</a>, and the legacy queue remains at <a href="{{ route('incidents.index') }}">Incidents</a>.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    <div class="card-footer bg-white">{{ $incidents->links() }}</div>
</div>
@endif

<p class="text-muted mt-3 mb-0" style="font-size:12px;"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Low-priority and diagnostic (S3) incidents are available here under <em>All Incidents</em> or via the Priority filter, and at the preserved <a href="{{ route('incidents.index', ['show_all' => 1]) }}">Incidents queue</a>. @if(!$canReview)Your role can view incidents and evidence, but recording a decision requires the reviewer, system administrator, or exam administrator role.@endif</p>

@push("scripts")
<script>
(function(){var tabs=document.querySelectorAll('#reviewTabs [role="tab"]');if(!tabs.length)return;document.getElementById('reviewTabs').addEventListener('keydown',function(e){var i=Array.prototype.indexOf.call(tabs,document.activeElement);if(i<0)return;var n=null;if(e.key==='ArrowRight')n=tabs[(i+1)%tabs.length];else if(e.key==='ArrowLeft')n=tabs[(i-1+tabs.length)%tabs.length];else if(e.key==='Home')n=tabs[0];else if(e.key==='End')n=tabs[tabs.length-1];if(n){e.preventDefault();n.focus();}});})();
</script>
@endpush
@endsection
