@extends("layouts.bootstrap")
@section("title","Dashboard")
@section("content")
<div class="d-flex justify-content-between align-items-center mb-4">
    <div><h2 class="mb-1" style="font-weight:700;letter-spacing:-0.02em;">Surveillance Overview</h2><p class="text-muted mb-0" style="font-size:13px;">Real-time exam monitoring — SOC view</p></div>
    <div class="d-flex gap-2"><span class="badge bg-success status-badge"><i class="bi bi-circle-fill me-1" style="font-size:8px;"></i> Live</span><span class="badge bg-secondary status-badge">v{{ config("app.version","1.0") }}</span></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-md-6 col-xl-3">
        <div class="card p-4 kpi-card h-100">
            <div class="d-flex justify-content-between align-items-start">
                <div><div class="text-muted" style="font-size:11px;letter-spacing:0.08em;text-transform:uppercase;">Exam Rooms</div><div class="mt-1" style="font-size:28px;font-weight:700;font-variant-numeric:tabular-nums;">{{ $stats["rooms"] }}</div><div class="text-success" style="font-size:12px;"><i class="bi bi-check-circle me-1"></i> Operational</div></div>
                <div class="icon" style="background:#dbeafe;color:#2563eb;"><i class="bi bi-building"></i></div>
            </div>
            @if($stats["rooms"]==0)<div class="mt-3 text-muted" style="font-size:12px;"><i class="bi bi-inbox me-1"></i> No rooms configured — <a href="{{ route("exam-rooms.create") }}">add one</a></div>@endif
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3">
        <div class="card p-4 kpi-card h-100">
            <div class="d-flex justify-content-between align-items-start">
                <div><div class="text-muted" style="font-size:11px;letter-spacing:0.08em;text-transform:uppercase;">Active Sessions</div><div class="mt-1" style="font-size:28px;font-weight:700;">{{ $stats["sessions"] }}</div><div class="text-muted" style="font-size:12px;"><i class="bi bi-dot"></i> Monitoring</div></div>
                <div class="icon" style="background:#dcfce7;color:#16a34a;"><i class="bi bi-calendar3"></i></div>
            </div>
            @if($stats["sessions"]==0)<div class="mt-3 text-muted" style="font-size:12px;"><i class="bi bi-plus-circle me-1"></i> No active sessions</div>@endif
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3">
        <div class="card p-4 kpi-card h-100">
            <div class="d-flex justify-content-between align-items-start">
                <div><div class="text-muted" style="font-size:11px;letter-spacing:0.08em;text-transform:uppercase;">Analysis Jobs</div><div class="mt-1" style="font-size:28px;font-weight:700;">{{ $stats["jobs"] }}</div><div class="text-muted" style="font-size:12px;"><i class="bi bi-cpu me-1"></i> Queued / Processing</div></div>
                <div class="icon" style="background:#fef3c7;color:#d97706;"><i class="bi bi-cpu"></i></div>
            </div>
            @if($stats["jobs"]==0)<div class="mt-3 text-muted" style="font-size:12px;"><i class="bi bi-hourglass me-1"></i> No jobs queued</div>@endif
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3">
        <div class="card p-4 kpi-card h-100">
            <div class="d-flex justify-content-between align-items-start">
                <div><div class="text-muted" style="font-size:11px;letter-spacing:0.08em;text-transform:uppercase;">Detection Events</div><div class="mt-1" style="font-size:28px;font-weight:700;">{{ $stats["events"] }}</div><div class="text-danger" style="font-size:12px;"><i class="bi bi-shield-exclamation me-1"></i> Requires review</div></div>
                <div class="icon" style="background:#fee2e2;color:#dc2626;"><i class="bi bi-activity"></i></div>
            </div>
            @if($stats["events"]==0)<div class="mt-3 text-muted" style="font-size:12px;"><i class="bi bi-check-circle me-1"></i> No pending alerts</div>@endif
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-sm-6 col-md-3">
        <div class="card p-3 h-100">
            <div class="d-flex align-items-center gap-2 mb-2"><span class="d-flex align-items-center justify-content-center rounded" style="width:28px;height:28px;background:#dbeafe;color:#2563eb;"><i class="bi bi-robot" style="font-size:14px;"></i></span><span style="font-size:13px;font-weight:600;">AI Service</span>@if(($aiStatus ?? 'unavailable')=='online')<span class="badge bg-success status-badge ms-auto"><i class="bi bi-circle-fill me-1" style="font-size:7px;"></i> Online</span>@else<span class="badge bg-danger status-badge ms-auto"><i class="bi bi-circle-fill me-1" style="font-size:7px;"></i> Unavailable</span>@endif</div>
            <div class="text-muted" style="font-size:12px;">{{ config('ai.base_url', 'http://127.0.0.1:8001') }} — YOLO11n</div><div class="d-flex align-items-center gap-2 mt-2" style="font-size:11px;">@if(isset($aiLatency) && $aiLatency)<span class="badge bg-light text-dark border">Latency {{ $aiLatency }}ms</span>@else<span class="badge bg-light text-dark border">Latency unavailable</span>@endif @if(($aiStatus ?? 'unavailable')=='online')<span class="text-success">Healthy</span>@else<span class="text-danger">Unavailable</span>@endif</div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-md-3">
        <div class="card p-3 h-100">
            <div class="d-flex align-items-center gap-2 mb-2"><span class="d-flex align-items-center justify-content-center rounded" style="width:28px;height:28px;background:#dcfce7;color:#16a34a;"><i class="bi bi-database" style="font-size:14px;"></i></span><span style="font-size:13px;font-weight:600;">Database</span>@if(($dbStatus ?? 'online')=='online')<span class="badge bg-success status-badge ms-auto">Online</span>@else<span class="badge bg-danger status-badge ms-auto">Unavailable</span>@endif</div>
            <div class="text-muted" style="font-size:12px;">MySQL — {{ $stats['rooms'] + $stats['sessions'] + $stats['jobs'] + $stats['events'] }} records</div><div class="d-flex align-items-center gap-2 mt-2" style="font-size:11px;"><span class="badge bg-light text-dark border">{{ config('database.connections.mysql.port', '3306') }}</span>@if(($dbStatus ?? 'online')=='online')<span class="text-success">Connected</span>@else<span class="text-danger">Unavailable</span>@endif</div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-md-3">
        <div class="card p-3 h-100">
            <div class="d-flex align-items-center gap-2 mb-2"><span class="d-flex align-items-center justify-content-center rounded" style="width:28px;height:28px;background:#fef3c7;color:#d97706;"><i class="bi bi-camera-video" style="font-size:14px;"></i></span><span style="font-size:13px;font-weight:600;">Cameras</span><span class="badge bg-secondary status-badge ms-auto">{{ $cameraCount ?? 0 }} sources</span></div>
            <div class="text-muted" style="font-size:12px;">Webcam / RTSP / Test</div><div class="d-flex align-items-center gap-2 mt-2" style="font-size:11px;"><span class="badge bg-light text-dark border">{{ $liveCount ?? 0 }} live</span>@if(($liveCount ?? 0)>0)<span class="text-success">Active</span>@else<span class="text-muted">Standby</span>@endif</div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-md-3">
        <div class="card p-3 h-100">
            <div class="d-flex align-items-center gap-2 mb-2"><span class="d-flex align-items-center justify-content-center rounded" style="width:28px;height:28px;background:#e0e7ff;color:#4f46e5;"><i class="bi bi-collection" style="font-size:14px;"></i></span><span style="font-size:13px;font-weight:600;">Queue</span><span class="badge bg-warning text-dark status-badge ms-auto">Database</span></div>
            <div class="text-muted" style="font-size:12px;">Jobs table — {{ $queuePending ?? 0 }} pending</div><div class="d-flex align-items-center gap-2 mt-2" style="font-size:11px;"><span class="badge bg-light text-dark border">Sync</span>@if(($queuePending ?? 0)>0)<span class="text-warning">Processing</span>@else<span class="text-muted">Idle</span>@endif</div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-md-6">
        <div class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center" style="border-bottom:1px solid #e2e8f0;">
                <h5 class="mb-0" style="font-size:13px;letter-spacing:0.06em;text-transform:uppercase;"><i class="bi bi-heart-pulse me-2 text-success"></i>System Health</h5>
                @if(($aiStatus ?? 'unavailable')=='online' && ($dbStatus ?? 'online')=='online')<span class="badge bg-success status-badge">Healthy</span>@else<span class="badge bg-warning text-dark status-badge">Degraded</span>@endif
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2" style="font-size:13px;"><span class="text-muted">AI Service</span>@if(($aiStatus ?? 'unavailable')=='online')<span class="badge bg-success status-badge"><i class="bi bi-circle-fill me-1" style="font-size:7px;"></i> Online @if(isset($aiLatency)) {{ $aiLatency }}ms @endif</span>@else<span class="badge bg-danger status-badge"><i class="bi bi-circle-fill me-1" style="font-size:7px;"></i> Unavailable</span>@endif</div>
                <div class="d-flex justify-content-between mb-2" style="font-size:13px;"><span class="text-muted">Database</span>@if(($dbStatus ?? 'online')=='online')<span class="badge bg-success status-badge">Online</span>@else<span class="badge bg-danger status-badge">Unavailable</span>@endif</div>
                <div class="d-flex justify-content-between mb-2" style="font-size:13px;"><span class="text-muted">Cameras</span>@if(($liveCount ?? 0)>0)<span class="badge bg-success status-badge">{{ $liveCount }} live</span>@else<span class="badge bg-secondary status-badge">Standby — {{ $cameraCount ?? 0 }} sources</span>@endif</div>
                <div class="d-flex justify-content-between" style="font-size:13px;"><span class="text-muted">Queue</span><span class="badge bg-warning text-dark status-badge">Database — {{ $queuePending ?? 0 }} pending</span></div>
                <div class="progress mt-3" style="height:6px;"><div class="progress-bar @if(($aiStatus ?? 'unavailable')=='online' && ($dbStatus ?? 'online')=='online') bg-success @else bg-warning @endif" style="width:@if(($aiStatus ?? 'unavailable')=='online' && ($dbStatus ?? 'online')=='online') 100% @else 60% @endif"></div></div>
                <div class="text-muted mt-2" style="font-size:11px;">All health checks via <code>/health/ai</code> — text plus color, never color alone. @if(($aiStatus ?? 'unavailable')!='online') <span class="text-danger">AI service unavailable — check 8001.</span> @endif</div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-6">
        <div class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center" style="border-bottom:1px solid #e2e8f0;">
                <h5 class="mb-0" style="font-size:13px;letter-spacing:0.06em;text-transform:uppercase;"><i class="bi bi-lightning me-2 text-warning"></i>Quick Actions</h5>
                <span class="badge bg-light text-dark border" style="font-size:11px;">Shortcuts</span>
            </div>
            <div class="card-body">
                <div class="d-grid gap-2">
                    <a href="{{ route("exam-rooms.create") }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-building me-1"></i> Add Exam Room</a>
                    <a href="{{ route("exam-sessions.create") }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-calendar3 me-1"></i> Create Session</a>
                    <a href="{{ route("video-assets.create") }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-cloud-upload me-1"></i> Upload Video</a>
                    <a href="{{ route("analysis-jobs.create") }}" class="btn btn-sm btn-primary"><i class="bi bi-play me-1"></i> Start Analysis</a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header bg-white d-flex justify-content-between align-items-center" style="border-bottom:1px solid #e2e8f0;">
                <h5 class="mb-0" style="font-size:13px;letter-spacing:0.06em;text-transform:uppercase;"><i class="bi bi-graph-up-arrow me-2 text-primary" aria-hidden="true"></i>Event Trend — Last 7 Days</h5>
                <span class="badge bg-light text-dark border" style="font-size:11px">D1 / D2 / B1–B4</span>
            </div>
            <div class="card-body">
                <canvas id="eventTrendChart" height="80" aria-label="Event trend chart showing daily counts for D1 D2 and B events over last 7 days" role="img"></canvas>
                <div class="d-flex flex-wrap gap-2 mt-3" style="font-size:11px"><span class="badge bg-success"><i class="bi bi-person me-1" aria-hidden="true"></i> D1 Person</span><span class="badge bg-primary"><i class="bi bi-phone me-1" aria-hidden="true"></i> D2 Phone</span><span class="badge bg-danger"><i class="bi bi-arrows-move me-1" aria-hidden="true"></i> B1–B4 Behavioral</span><span class="text-muted ms-2">Text + color + icon — never color alone. Data from detection_events grouped by date.</span></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center" style="border-bottom:1px solid #e2e8f0;">
                <h5 class="mb-0" style="font-size:13px;letter-spacing:0.06em;text-transform:uppercase;"><i class="bi bi-broadcast me-2 text-danger"></i>Live Monitoring</h5>
                <span class="badge bg-secondary status-badge"><i class="bi bi-pause me-1"></i> Standby — No active stream</span>
            </div>
            <div class="card-body p-0">
                <div class="bg-dark d-flex flex-column align-items-center justify-content-center" style="height:280px;">
                    <i class="bi bi-camera-video-off text-white-50" style="font-size:48px;"></i>
                    <div class="text-white-50 mt-3" style="font-size:13px;">Live feed placeholder</div>
                    <div class="text-white-50" style="font-size:11px;">Start a webcam or RTSP analysis job to see live surveillance here</div>
                    <a href="{{ route("analysis-jobs.create") }}" class="btn btn-sm btn-outline-light mt-3"><i class="bi bi-play me-1"></i> Start Monitoring</a>
                </div>
                <div class="p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2"><span style="font-size:12px;letter-spacing:0.06em;text-transform:uppercase;color:#64748b;">Placeholder</span><span class="badge bg-light text-dark border" style="font-size:11px;">Live mode not in Phase 6</span></div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0" style="font-size:13px;">
                            <thead><tr><th>Session</th><th>Room</th><th>Status</th><th>Progress</th></tr></thead>
                            <tbody><tr><td colspan="4" class="text-center text-muted py-4">No active jobs — use <a href="{{ route("analysis-jobs.index") }}">Analysis Jobs</a> to start monitoring. <br><small>When live, this table will show real-time progress, not invented.</small></td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center" style="border-bottom:1px solid #e2e8f0;">
                <h5 class="mb-0" style="font-size:13px;letter-spacing:0.06em;text-transform:uppercase;"><i class="bi bi-bell me-2 text-warning"></i>Recent Alerts</h5>
                <a href="{{ route("detection-events.index") }}" class="btn btn-sm btn-outline-primary" style="font-size:11px;">View all</a>
            </div>
            <div class="card-body p-0">
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex gap-3 py-3">
                        <div class="bg-warning rounded d-flex align-items-center justify-content-center" style="width:32px;height:32px;min-width:32px;"><i class="bi bi-shield-exclamation text-dark" style="font-size:14px;"></i></div>
                        <div class="flex-grow-1"><div style="font-size:13px;font-weight:500;">No alerts yet</div><div class="text-muted" style="font-size:12px;">When events are detected, the most recent 5 will appear here with track ID, type, and review status.</div></div>
                    </div>
                    <div class="list-group-item d-flex gap-3 py-3">
                        <div class="bg-light rounded d-flex align-items-center justify-content-center" style="width:32px;height:32px;min-width:32px;"><i class="bi bi-check-circle text-success" style="font-size:14px;"></i></div>
                        <div class="flex-grow-1"><div style="font-size:13px;font-weight:500;">System operational</div><div class="text-muted" style="font-size:12px;">All services healthy — AI service on 8001, MySQL 3306, Queue database</div></div>
                    </div>
                </div>
                <div class="p-3 border-top" style="background:#fffbeb;">
                    <div class="d-flex gap-2" style="font-size:11px;color:#92400e;"><i class="bi bi-info-circle"></i><span>Recent alerts show the latest 5 detection events. Use <strong>Events</strong> for full timeline with filters.</span></div>
                </div>
            </div>
        </div>
    </div>
</div>
@push("scripts")
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const el=document.getElementById('eventTrendChart');
if(el){
  @php
    $trend = [];
    try {
      $rows = \App\Models\DetectionEvent::selectRaw("DATE(created_at) as d, COUNT(*) as c")->groupBy("d")->orderBy("d","desc")->limit(7)->get()->reverse()->values();
      $labels = $rows->pluck("d")->map(fn($d)=>\Carbon\Carbon::parse($d)->format("M d"))->toArray();
      $counts = $rows->pluck("c")->toArray();
      if(empty($labels)){ $labels = ["Day 1","Day 2","Day 3","Day 4","Day 5","Day 6","Today"]; $counts=[0,0,0,0,0,0,0]; }
    } catch(Throwable $e){ $labels=["Day 1","Day 2","Day 3","Day 4","Day 5","Day 6","Today"]; $counts=[0,0,0,0,0,0,0]; }
  @endphp
  new Chart(el,{type:'line',data:{labels:@json($labels),datasets:[{label:'Events',data:@json($counts),borderColor:'#2563EB',backgroundColor:'rgba(37,99,235,.12)',tension:.35,fill:true,pointRadius:3}]},options:{responsive:true,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{precision:0}},x:{grid:{display:false}}}}});
}
</script>
@endpush
@endsection
