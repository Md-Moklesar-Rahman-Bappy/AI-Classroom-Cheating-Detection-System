<!DOCTYPE html><html><head><meta charset="utf-8"><title>Analysis Report</title></head><body>
<h1>Analysis Report</h1>
<p><strong>Responsible AI:</strong> AI-generated observations require human review. AI-generated alerts indicate observable events that require human review. Where review decisions exist, they are recorded with an audit trail. No academic misconduct determination is made automatically.</p>
<p>Session: {{ $analysisJob->session->name ?? "Not assigned" }}</p>
@if($analysisJob->source_type === 'live_stream')
<p>Monitoring Status: {{ $liveReport['monitoring_status'] ?? $analysisJob->monitoringStatusLabel() }} (live stream — not percent-complete)</p>
<p>Camera Source: {{ $liveReport['camera_source'] ?? 'Not recorded' }}</p>
<p>Started At: {{ $analysisJob->started_at ?? 'Not started' }} | Stopped At: {{ $liveReport['stopped_at'] ?? 'Still monitoring / not stopped' }} | Duration: {{ isset($liveReport['duration_seconds']) && $liveReport['duration_seconds'] !== null ? round((float) $liveReport['duration_seconds'], 1).' seconds' : 'Unavailable' }}</p>
<p>Frames Captured: {{ $liveReport['frames_captured'] ?? 'Unavailable' }} | Frames Processed: {{ $liveReport['frames_processed'] ?? 'Unavailable' }} | Processing FPS: {{ isset($liveReport['processing_fps']) && $liveReport['processing_fps'] !== null ? number_format((float) $liveReport['processing_fps'], 2) : 'Unavailable' }} | Preview FPS: {{ isset($liveReport['preview_fps']) && $liveReport['preview_fps'] !== null ? number_format((float) $liveReport['preview_fps'], 2) : 'Unavailable' }} | Person Detections: {{ $liveReport['person_detections'] ?? 'Unavailable' }} | Phone Detections: {{ $liveReport['phone_detections'] ?? 'Unavailable' }}</p>
<p>Latency: {{ isset($liveReport['latency_ms']) && $liveReport['latency_ms'] !== null ? round((float) $liveReport['latency_ms'], 1).' ms' : 'Unavailable' }} | Last Frame: {{ !empty($liveReport['last_frame_timestamp']) ? \Illuminate\Support\Carbon::createFromTimestamp((float) $liveReport['last_frame_timestamp'])->format('Y-m-d H:i:s') : 'Unavailable' }}</p>
@if(!empty($liveReport['unavailable_reason']))<p>Metrics unavailable reason: {{ $liveReport['unavailable_reason'] }}</p>@endif
<p>Evidence: {{ $evidenceCount ?? 0 }} | Human Reviews: {{ $reviewDecisionCount ?? 0 }} recorded</p>
@else
<p>Status: {{ $analysisJob->status }} ({{ $analysisJob->progress_percent }}%)</p>
<p>Model: {{ $analysisJob->modelVersion->name ?? "Not assigned" }} {{ $analysisJob->modelVersion->version ?? "" }}</p>
<p>Metrics: {{ $analysisJob->metrics ? json_encode($analysisJob->metrics->toArray()) : "Not available" }}</p>
@endif
<p>Events: {{ $analysisJob->events->count() }}</p><ul>@foreach($analysisJob->events as $e)<li>{{ $e->event_type }} - {{ $e->review_status }} - Track {{ $e->temporary_track_id }}</li>@endforeach</ul>
@if($analysisJob->events->isEmpty() && $analysisJob->source_type === 'live_stream')<p>No events were recorded during this live monitoring session.</p>@endif
<p>@if(($reviewDecisionCount ?? 0) > 0)Review decisions recorded for this report: {{ $reviewDecisionCount }} — recorded with an audit trail.@else No human review decisions are recorded for this report.@endif</p>
</body></html>
