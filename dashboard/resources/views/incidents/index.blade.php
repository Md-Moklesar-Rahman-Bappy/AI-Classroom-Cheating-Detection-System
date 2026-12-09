@extends("layouts.bootstrap")
@section("title","Smart Incident Review Queue")
@section("content")
<h2 class="h5 mb-3" style="font-weight:700;">Smart Incident Review Queue</h2>
<p class="text-muted" style="font-size:13px;">Grouped reviewable incidents. Priority means <strong>review sooner</strong> — never a cheating probability. D3 is informational, S3 is diagnostic, B4 stays experimental.</p>

<div class="row g-3 mb-3">
    @foreach(['raw_events'=>'Raw events','grouped_incidents'=>'Grouped incidents','high'=>'High priority','medium'=>'Medium priority','low'=>'Low priority','pending'=>'Pending review','reviewed'=>'Reviewed'] as $k=>$label)
    <div class="col-6 col-md-2"><div class="card p-2 text-center"><div class="text-muted" style="font-size:11px;text-transform:uppercase;">{{ $label }}</div><div style="font-size:20px;font-weight:700;">{{ $stats[$k] ?? 0 }}</div></div></div>
    @endforeach
</div>

<form method="GET" class="card p-3 mb-3">
    <div class="row g-2">
        <div class="col-md-2"><label class="form-label" style="font-size:12px;">Event type</label>
            <select name="event_type" class="form-select form-select-sm"><option value="">All</option>
            @foreach(['D1','D2','D3','B1','B2','B3','B4','B5','S1','S2','S3'] as $c)<option value="{{ $c }}" @selected(request('event_type')===$c)>{{ $c }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label" style="font-size:12px;">Priority</label>
            <select name="priority" class="form-select form-select-sm"><option value="">Default (pending high+medium)</option>
            @foreach(['high','medium','low'] as $p)<option value="{{ $p }}" @selected(request('priority')===$p)>{{ ucfirst($p) }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label" style="font-size:12px;">Evidence quality</label>
            <select name="evidence_quality" class="form-select form-select-sm"><option value="">All</option>
            @foreach(['high','medium','low','insufficient'] as $q)<option value="{{ $q }}" @selected(request('evidence_quality')===$q)>{{ ucfirst($q) }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label" style="font-size:12px;">Review status</label>
            <select name="review_status" class="form-select form-select-sm"><option value="">All</option>
            @foreach(['pending','partially_reviewed','reviewed'] as $s)<option value="{{ $s }}" @selected(request('review_status')===$s)>{{ $s }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label" style="font-size:12px;">Track ID</label><input type="number" name="track_id" class="form-control form-control-sm" value="{{ request('track_id') }}"></div>
        <div class="col-md-2"><label class="form-label" style="font-size:12px;">Analysis job</label>
            <select name="job_id" class="form-select form-select-sm"><option value="">All</option>
            @foreach($jobs as $j)<option value="{{ $j->id }}" @selected((string)request('job_id')===(string)$j->id)>Job {{ $j->id }} ({{ $j->status }})</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label" style="font-size:12px;">From (sec)</label><input type="number" step="0.1" name="from_seconds" class="form-control form-control-sm" value="{{ request('from_seconds') }}"></div>
        <div class="col-md-2"><label class="form-label" style="font-size:12px;">To (sec)</label><input type="number" step="0.1" name="to_seconds" class="form-control form-control-sm" value="{{ request('to_seconds') }}"></div>
        <div class="col-md-2 d-flex align-items-end gap-2"><button class="btn btn-sm btn-primary">Filter</button><a class="btn btn-sm btn-outline-secondary" href="{{ route('incidents.index', ['show_all'=>1]) }}">Show all incl. low</a></div>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Incident</th><th>Type</th><th>Priority</th><th>Evidence</th><th>Track</th><th>Raw events</th><th>Review</th><th>Best evidence</th></tr></thead>
        <tbody>
        @forelse($incidents as $inc)
            <tr>
                <td><a href="{{ route('incidents.show', $inc) }}">#{{ $inc->id }}</a><div class="text-muted" style="font-size:11px;">{{ $inc->started_at_seconds !== null ? number_format($inc->started_at_seconds,1).'s' : ('frame '.$inc->started_at_frame) }}</div></td>
                <td><span class="badge bg-dark">{{ $inc->event_type }}</span>@if($inc->event_type==='D3') <span class="text-muted" style="font-size:11px;">informational</span>@endif @if($inc->event_type==='S3') <span class="text-muted" style="font-size:11px;">diagnostic</span>@endif @if($inc->event_type==='B4') <span class="text-muted" style="font-size:11px;">experimental</span>@endif</td>
                <td><span class="badge @if($inc->review_priority==='high') bg-danger @elseif($inc->review_priority==='medium') bg-warning text-dark @else bg-secondary @endif">{{ $inc->review_priority }}</span><div class="text-muted" style="font-size:11px;">{{ implode(', ', $inc->priority_reasons ?? []) }}</div></td>
                <td>{{ $inc->evidence_quality }}</td>
                <td>{{ $inc->temporary_track_id ?? '—' }}</td>
                <td>{{ $inc->raw_event_count }}</td>
                <td>{{ $inc->review_status }}</td>
                <td>@if($inc->bestEvidence)<a href="{{ route('evidence.show', $inc->bestEvidence) }}">view</a>@else — @endif</td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-muted p-3">No incidents match. Raw events remain available under <a href="{{ route('detection-events.index') }}">Detection Events</a>.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    <div class="card-footer bg-white">{{ $incidents->links() }}</div>
</div>
@endsection
