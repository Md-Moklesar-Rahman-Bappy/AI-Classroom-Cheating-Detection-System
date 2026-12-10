@extends("layouts.bootstrap")
@section("title","Live Session")
@section("content")
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start gap-3 mb-4">
<div style="min-width:0"><h1 class="h4 mb-1" style="font-weight:700;letter-spacing:-.02em">Live Session</h1><p class="text-muted mb-0 truncate" style="font-size:13px">Session: <span class="fw-medium" style="color:var(--color-text)">{{ $examSession->name ?? $sessionId }}</span> @if($examSession && $examSession->room) • {{ $examSession->room->name }} @endif • <code class="text-mono" style="font-size:11px">{{ Str::limit($sessionId,12) }}</code></p></div>
<div class="d-flex gap-2 flex-wrap flex-shrink-0"><span class="badge bg-secondary d-inline-flex align-items-center gap-1 status-badge" id="topStatus"><i class="bi bi-broadcast" aria-hidden="true"></i> Checking…</span><a href="{{ route("live.index") }}" class="btn btn-outline-secondary btn-sm focus-ring">Back</a><form method="POST" action="{{ route("live.stop", $sessionId) }}">@csrf<button class="btn btn-sm btn-outline-danger focus-ring">Stop Monitoring</button></form></div>
</div>

<div class="row g-4 mb-4">
<div class="col-12 col-lg-8">
<div class="card">
<div class="card-header bg-white d-flex justify-content-between align-items-center"><h2 class="h6 mb-0" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase"><i class="bi bi-camera-video me-2 text-danger" aria-hidden="true"></i>Annotated Preview (320×180)</h2><span class="badge bg-light text-dark border status-badge" id="previewStateBadge">Preview: checking…</span></div>
<div class="card-body p-0">
<div class="bg-dark d-flex align-items-center justify-content-center" style="height:320px;overflow:hidden">
<img id="previewImg" src="{{ route("live.preview", $sessionId) }}" data-preview-url="{{ route("live.preview", $sessionId) }}" alt="Live annotated preview — 320 by 180" style="max-width:100%;max-height:100%;object-fit:contain" onerror="this.style.display='none';document.getElementById('previewFallback').style.display='block'">
<div id="previewFallback" style="display:none" class="text-center text-white-50 p-4">
<i class="bi bi-camera-video-off" style="font-size:48px" aria-hidden="true"></i>
<div class="mt-2" id="previewFallbackText" style="font-size:13px">Preview unavailable — checking session health…</div>
</div>
</div>
<div class="p-3 d-flex gap-2 flex-wrap" style="font-size:11px">
<span class="badge bg-light text-dark border status-badge">320×180 preview (not full-res)</span>
<span class="badge bg-light text-dark border status-badge">MJPEG + polling health</span>
<span class="text-muted">Separate preview from alert metadata</span>
</div>
</div>
</div>
</div>
<div class="col-12 col-lg-4">
<div class="card h-100">
<div class="card-header bg-white"><h2 class="h6 mb-0" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase"><i class="bi bi-activity me-2 text-primary" aria-hidden="true"></i>Live Metrics</h2></div>
<div class="card-body" id="liveMetrics" style="font-size:13px">
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Connection</span><span class="badge bg-secondary status-badge" id="connStatus">Checking…</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Monitoring</span><span class="badge bg-secondary status-badge" id="monStatus">Checking…</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Processing FPS</span><span id="liveFps" style="font-variant-numeric:tabular-nums">Unavailable</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Preview FPS</span><span id="livePreviewFps" style="font-variant-numeric:tabular-nums">Unavailable</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Processing Latency</span><span id="liveLatency" style="font-variant-numeric:tabular-nums">Unavailable</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Alert Latency</span><span id="liveAlertLatency" style="font-variant-numeric:tabular-nums">Unavailable</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Last Frame</span><span id="liveLastFrame" style="font-size:11px">Unavailable</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Frames</span><span id="liveFrames" style="font-size:11px">Unavailable</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Camera</span><span id="liveCamera" style="font-size:11px">Not opened</span></div>
<div class="progress mt-3" style="height:6px" role="progressbar" aria-label="Live monitoring activity (indefinite stream, not percent complete)"><div class="progress-bar bg-secondary progress-bar-striped progress-bar-animated" id="liveProgress" style="width:100%"></div></div><div class="text-muted mt-1" style="font-size:11px">Monitoring — indefinite stream, no percent-complete.</div>
<div class="alert alert-secondary py-2 mt-3 mb-0" id="liveHint" role="status" aria-live="polite" style="font-size:11px">Checking live session health…</div>
<div class="text-muted mt-2" style="font-size:11px">Polling <code class="text-mono">/health</code> every 2s — no invented FPS.</div>
</div>
</div>
</div>
</div>

<div class="row g-4">
<div class="col-12 col-lg-8">
<div class="card h-100">
<div class="card-header bg-white d-flex justify-content-between align-items-center"><h2 class="h6 mb-0" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase"><i class="bi bi-bell me-2 text-warning" aria-hidden="true"></i>Recent Events</h2><span class="badge bg-light text-dark border status-badge" id="eventCount">0</span></div>
<div class="card-body p-0">
<div class="table-responsive">
<table class="table table-hover mb-0" style="font-size:13px">
<caption class="visually-hidden">Live detection events</caption>
<thead><tr><th>Type</th><th>Track</th><th>Evidence</th><th>Time</th></tr></thead>
<tbody id="liveEvents"><tr><td colspan="4" class="text-center text-muted py-4">No events yet — polling <code class="text-mono">/events</code> every 2s, duplicate suppressed.</td></tr></tbody>
</table>
</div>
</div>
</div>
</div>
<div class="col-12 col-lg-4">
<div class="card h-100">
<div class="card-header bg-white"><h2 class="h6 mb-0" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase"><i class="bi bi-file-earmark me-2" aria-hidden="true"></i>Evidence Preview</h2></div>
<div class="card-body text-center">
<div class="bg-light rounded d-flex align-items-center justify-content-center mb-3" style="height:120px"><i class="bi bi-image text-muted" style="font-size:32px" aria-hidden="true"></i></div>
<p class="text-muted" style="font-size:13px">Incident evidence (snapshot, not every frame) — protected via authorized controller, no absolute path.</p>
<div class="alert alert-warning py-2 mb-0" style="font-size:11px">Evidence preview for latest event — polling fallback if MJPEG fails.</div>
</div>
</div>
</div>
</div>

<div class="alert alert-info mt-4 d-flex gap-2" style="font-size:12px"><i class="bi bi-info-circle flex-shrink-0" aria-hidden="true"></i><div><strong>Degraded/offline:</strong> If stream stalls, health shows <span class="badge bg-warning text-dark status-badge">degraded</span> or <span class="badge bg-danger status-badge">disconnected</span>, reconnecting bounded (1s,2s,5s,max 30s, 5 attempts). Stop is idempotent, audited, capture released.</div></div>

@push("scripts")
<script>
let sessionId="{{ $sessionId }}";
let healthUrl="{{ route('live.health', ':id') }}".replace(':id',sessionId);
let eventsUrl="{{ route('live.events', ':id') }}".replace(':id',sessionId);
const LABELS={
 session_created:{label:"Session Created",cls:"bg-secondary",hint:"Session created. Waiting for the camera to connect. If this does not change, stop monitoring and start again."},
 camera_connecting:{label:"Camera Connecting",cls:"bg-warning text-dark",hint:"Opening the camera… If this stalls, another app may be using the camera (browser, Teams, Zoom). Close other camera apps, then Stop and Start again."},
 camera_active:{label:"Camera Active",cls:"bg-info text-dark",hint:"Camera is open but no frame has arrived yet. Wait a few seconds; if this persists, check camera permission and close other camera apps, then Stop and Start."},
 frames_receiving:{label:"Frames Receiving",cls:"bg-primary",hint:"Frames are arriving but AI processing has not completed a frame yet. Backend error code (if shown) identifies inference problems."},
 ai_processing:{label:"AI Processing",cls:"bg-success",hint:"AI is processing live frames. Detections and events appear below; a black preview here means the preview stream, not the detector, is stalled."},
 preview_unavailable:{label:"Preview Unavailable",cls:"bg-danger",hint:"No frames are reaching the preview. Check camera permission and that no other app is using the camera, then Stop monitoring, wait a few seconds, and Start again. Do not rely on this preview."},
 camera_busy:{label:"Camera Busy",cls:"bg-danger",hint:"The camera is in use by another app or is unavailable. Close browser/Teams/Zoom camera apps, Stop monitoring, wait a few seconds (camera release), then Start again."},
 camera_disconnected:{label:"Camera Disconnected",cls:"bg-danger",hint:"Camera disconnected or the camera index is wrong (usually 0 on this PC). Check the cable/permission and index, then Stop and Start again."},
 monitoring_stopped:{label:"Monitoring Stopped",cls:"bg-dark",hint:"Monitoring has stopped and the camera was released. Start a new session from Live Monitoring to resume."}
};
let lastEmitted=-1, stallPolls=0, prevStatus="";
function setBadge(id,text,cls){let el=document.getElementById(id);if(!el)return;el.textContent=text;el.className='badge '+cls+' status-badge';}
function fallbackStatus(j){
 if(j.state==='stopped')return 'monitoring_stopped';
 if(j.state==='failed')return 'camera_disconnected';
 if(j.state==='reconnecting')return 'camera_connecting';
 if(j.state==='monitoring'||j.state==='connected')return (j.metrics&&j.metrics.frame_count>0)?'ai_processing':'camera_active';
 if(j.state==='disconnected')return 'camera_disconnected';
 return 'session_created';
}
function showPreviewFallback(msg){let f=document.getElementById('previewFallback');let img=document.getElementById('previewImg');if(f)f.style.display='block';if(img)img.style.display='none';if(msg)document.getElementById('previewFallbackText').textContent=msg;setBadge('previewStateBadge','Preview: unavailable','bg-danger');}
function hidePreviewFallback(){let f=document.getElementById('previewFallback');let img=document.getElementById('previewImg');if(f)f.style.display='none';if(img&&img.style.display==='none'){let base=img.getAttribute('data-preview-url');if(base)img.src=base+(base.includes('?')?'&':'?')+'retry='+Date.now();img.style.display='';}setBadge('previewStateBadge','Preview: receiving frames','bg-success');}
async function pollLive(){
 let j=null;
 try{
  let h=await fetch(healthUrl,{headers:{"X-Correlation-Id":crypto.randomUUID()}});
  if(!h.ok)throw new Error('health '+h.status);
  j=await h.json();
 }catch(e){
  setBadge('connStatus','AI service unavailable','bg-danger');
  setBadge('monStatus','Unavailable','bg-danger');
  setBadge('topStatus','Unavailable','bg-danger');
  document.getElementById('liveFps').textContent='Unavailable';
  document.getElementById('livePreviewFps').textContent='Unavailable';
  document.getElementById('liveLatency').textContent='Unavailable';
  document.getElementById('liveAlertLatency').textContent='Unavailable';
  document.getElementById('liveLastFrame').textContent='Unavailable';
  document.getElementById('liveFrames').textContent='Unavailable';
  let hint=document.getElementById('liveHint');hint.className='alert alert-danger py-2 mt-3 mb-0';hint.textContent='Cannot reach the AI service health endpoint. Check that the AI service is running, then reload this page. The preview cannot be trusted while health is unavailable.';
  let bar=document.getElementById('liveProgress');bar.style.width='100%';bar.className='progress-bar bg-danger progress-bar-striped';
  showPreviewFallback('Preview unavailable: AI service health is unreachable. Check the AI service and reload.');
  return;
 }
 let d=j.diagnostics||{};let m=j.metrics||{};
 let key=d.display_status||fallbackStatus(j);
 let meta=LABELS[key]||LABELS.session_created;
 setBadge('connStatus',meta.label,meta.cls);
 setBadge('monStatus',key==='monitoring_stopped'?'Stopped':(key==='ai_processing'||key==='frames_receiving')?'Monitoring':meta.label,key==='monitoring_stopped'?'bg-dark':meta.cls);
 setBadge('topStatus',meta.label,meta.cls);
  document.getElementById('liveFps').textContent=((m.processing_fps||m.fps||0)>0&&(d.frames_processed||0)>0)?Number(m.processing_fps||m.fps).toFixed(1):'Unavailable';
  document.getElementById('livePreviewFps').textContent=((d.preview_fps||m.preview_fps||0)>0&&(d.preview_frames_emitted||0)>0)?Number(d.preview_fps||m.preview_fps).toFixed(1):'Unavailable';
 document.getElementById('liveLatency').textContent=(m.latency_ms||0)>0?Math.round(m.latency_ms)+' ms':'Unavailable';
 document.getElementById('liveAlertLatency').textContent=(m.alert_latency_ms||0)>0?Math.round(m.alert_latency_ms)+' ms':'Unavailable';
 if(j.last_frame_time){let age=(d.last_frame_age_seconds==null)?'':(' ('+Math.round(d.last_frame_age_seconds)+'s ago)');document.getElementById('liveLastFrame').textContent=new Date(j.last_frame_time*1000).toLocaleTimeString()+age;}else{document.getElementById('liveLastFrame').textContent='Unavailable';}
 document.getElementById('liveFrames').textContent=(d.frames_captured||0)+' captured · '+(d.frames_processed||0)+' processed · '+(d.preview_frames_emitted||0)+' preview';
 document.getElementById('liveCamera').textContent=d.camera_opened?((d.camera_backend||'camera')+' #'+(d.camera_index==null?0:d.camera_index)):'Not opened';
 let hint=document.getElementById('liveHint');
 hint.className='alert py-2 mt-3 mb-0 '+(key==='ai_processing'?'alert-success':(key==='frames_receiving'||key==='camera_active')?'alert-info':(key==='camera_connecting'||key==='session_created')?'alert-warning':'alert-danger');
 hint.textContent=meta.hint+((d.safe_error_code||d.last_safe_error_code)?(' Error code: '+(d.safe_error_code||d.last_safe_error_code)+'.'):'');
  let bar=document.getElementById('liveProgress');
  bar.style.width='100%';
  if(key==='ai_processing'){bar.className='progress-bar bg-success progress-bar-striped progress-bar-animated';}
  else if(key==='frames_receiving'||key==='camera_active'){bar.className='progress-bar bg-info progress-bar-striped progress-bar-animated';}
  else if(key==='camera_connecting'||key==='session_created'){bar.className='progress-bar bg-warning progress-bar-striped progress-bar-animated';}
  else{bar.className='progress-bar bg-danger progress-bar-striped';}
 let emitted=d.preview_frames_emitted||0;
 if(emitted>lastEmitted){stallPolls=0;lastEmitted=emitted;}else if(key==='ai_processing'||key==='frames_receiving'){stallPolls++;}
 if(key==='ai_processing'&&emitted>0&&stallPolls<2){hidePreviewFallback();}
 else if(key==='ai_processing'&&emitted===0){showPreviewFallback('AI is processing frames but no preview frames have reached the browser yet. Reload this page; if it persists, the preview connection is stalled.');}
 else if(key==='frames_receiving'&&emitted>0&&stallPolls<2){hidePreviewFallback();}
 else{showPreviewFallback(meta.label+': '+meta.hint);}
 prevStatus=key;
 try{let ev=await fetch(eventsUrl,{headers:{"X-Correlation-Id":crypto.randomUUID()}});if(ev.ok){let j2=await ev.json();document.getElementById('eventCount').textContent=j2.total;let tb=document.getElementById('liveEvents');if(j2.total>0){tb.innerHTML=j2.events.map(e=>`<tr><td><span class="badge bg-danger status-badge">${e.event_type}</span></td><td><span class="badge bg-dark status-badge">ID:${e.track_id}</span></td><td style="font-size:12px">${e.explanation?e.explanation.substring(0,40):'—'}</td><td style="font-size:11px">${e.start_frame}</td></tr>`).join('')}}}catch(e){}
}
pollLive();
setInterval(pollLive,2000);
</script>
@endpush
@endsection
