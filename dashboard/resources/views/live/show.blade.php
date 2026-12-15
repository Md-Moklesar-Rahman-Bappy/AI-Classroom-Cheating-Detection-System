@extends("layouts.bootstrap")
@section("title","Live Session")
@section("content")
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start gap-3 mb-4">
<div style="min-width:0"><h1 class="h4 mb-1" style="font-weight:700;letter-spacing:-.02em">Live Session</h1><p class="text-muted mb-0 truncate" style="font-size:13px">Session: <span class="fw-medium" style="color:var(--color-text)">{{ $examSession->name ?? $sessionId }}</span> @if($examSession && $examSession->room) • {{ $examSession->room->name }} @endif • <code class="text-mono" style="font-size:11px">{{ Str::limit($sessionId,12) }}</code></p></div>
<div class="d-flex gap-2 flex-wrap flex-shrink-0"><span class="badge bg-secondary d-inline-flex align-items-center gap-1 status-badge" id="topStatus"><i class="bi bi-broadcast" aria-hidden="true"></i> Checking…</span><a href="{{ route("live.index") }}" class="btn btn-outline-secondary btn-sm focus-ring">Back</a><form method="POST" id="stopMonitoringForm" action="{{ route("live.stop", $sessionId) }}">@csrf<button type="submit" id="stopMonitoringBtn" class="btn btn-sm btn-outline-danger focus-ring">Stop Monitoring</button></form></div>
</div>

<div class="row g-4 mb-4">
<div class="col-12 col-lg-8" id="previewColumn">
<div id="previewContainer" class="preview-container preview-size-medium" data-preview-size="medium">
<div class="card" id="previewCard">
<div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2"><h2 class="h6 mb-0" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase"><i class="bi bi-camera-video me-2 text-danger" aria-hidden="true"></i>Annotated Preview <span id="previewHeaderRes">(320×180)</span></h2><span class="badge bg-light text-dark border status-badge" id="previewStateBadge">Preview: Loading…</span></div>
<div class="card-body p-0">
<div class="p-2 d-flex align-items-center gap-2 border-bottom flex-wrap">
<label for="previewQualitySelect" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase;font-weight:600;color:var(--color-text-muted)">Preview Quality</label>
<select id="previewQualitySelect" class="form-select form-select-sm focus-ring" style="width:auto" aria-describedby="previewQualityHint">
<option value="low" @selected(($previewProfile ?? 'low')=='low')>Low — 320×180</option>
<option value="medium" @selected(($previewProfile ?? 'low')=='medium')>Medium — 480×360</option>
<option value="high" @selected(($previewProfile ?? 'low')=='high')>High — 640×480</option>
</select>
<label for="previewSizeSelect" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase;font-weight:600;color:var(--color-text-muted)">Preview Size</label>
<select id="previewSizeSelect" class="form-select form-select-sm focus-ring" style="width:auto" aria-describedby="previewSizeHint">
<option value="small">Small</option>
<option value="medium" selected>Medium</option>
<option value="large">Large</option>
<option value="fullscreen">Fullscreen</option>
</select>
<button type="button" id="previewFullscreenBtn" class="btn btn-sm btn-outline-dark focus-ring" aria-pressed="false" aria-label="Enter Fullscreen"><i class="bi bi-arrows-fullscreen me-1" aria-hidden="true"></i><span id="previewFullscreenBtnText">Enter Fullscreen</span></button>
<span class="badge bg-light text-dark border status-badge" id="previewSizeIndicator">Medium preview size</span>
<span class="badge bg-light text-dark border status-badge" id="previewResolutionIndicator">320×180</span>
<span class="badge bg-secondary status-badge" id="previewConnectionStatus">Loading…</span>
<span class="text-muted" id="previewQualityHint" style="font-size:11px">Applies to preview only; AI detection unchanged. Switching keeps the same stream/session.</span>
<span class="text-muted" id="previewSizeHint" style="font-size:11px">Display size only — stream resolution unchanged.</span>
<span class="badge bg-warning text-dark status-badge" id="previewSwitchStatus" style="display:none">Switching Quality…</span>
</div>
<div id="previewStage" class="preview-stage bg-dark d-flex align-items-center justify-content-center" data-preview-stage>
<img id="previewImg" data-preview-url="{{ route("live.preview", $sessionId) }}" data-frame-url="{{ route("live.frame", $sessionId) }}" alt="Live annotated preview" class="preview-img" style="width:100%;height:100%;max-width:100%;max-height:100%;object-fit:contain" onload="onPreviewImgLoad()" onerror="onPreviewImgError()">
<div id="previewLoadingIndicator" class="text-center text-white-50 p-4"><div class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></div><span>Loading…</span></div>
<div id="previewFallback" style="display:none" class="text-center text-white-50 p-4">
<i class="bi bi-camera-video-off" style="font-size:48px" aria-hidden="true"></i>
<div class="mt-2" id="previewFallbackText" style="font-size:13px">Preview unavailable — checking session health…</div>
</div>
</div>
<div class="p-3 d-flex gap-2 flex-wrap" style="font-size:11px">
<span class="badge bg-light text-dark border status-badge" id="previewResBadge">320×180 preview (not full-res)</span>
<span class="badge bg-light text-dark border status-badge">Frame polling + health</span>
<span class="text-muted">Separate preview from alert metadata</span>
</div>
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
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Selected Preview</span><span id="livePreviewSelected" style="font-variant-numeric:tabular-nums">Unavailable</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Actual Preview Resolution</span><span id="livePreviewActual" style="font-variant-numeric:tabular-nums">Unavailable</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Preview Size</span><span id="livePreviewSize" style="font-variant-numeric:tabular-nums">Medium</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Preview Health</span><span class="badge bg-secondary status-badge" id="livePreviewHealth">Checking…</span></div>
<div class="d-flex justify-content-between mb-2"><span class="text-muted">Preview JPEG Encode</span><span id="livePreviewEncode" style="font-variant-numeric:tabular-nums">Unavailable</span></div>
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
<div id="evidencePlaceholder" class="bg-light rounded d-flex align-items-center justify-content-center mb-3" style="height:120px"><i class="bi bi-image text-muted" style="font-size:32px" aria-hidden="true"></i></div>
<img id="evidenceImg" alt="Latest event evidence snapshot" class="img-fluid rounded mb-3" style="display:none;max-height:260px;object-fit:contain">
<p class="text-muted mb-2" id="evidenceCaption" style="font-size:13px">No evidence yet — qualifying events will appear here.</p>
<p class="text-muted" style="font-size:13px">Incident evidence (snapshot, not every frame) — protected via authorized controller, no absolute path.</p>
<div class="alert alert-warning py-2 mb-0" style="font-size:11px">Evidence preview for latest event — polling fallback if MJPEG fails.</div>
</div>
</div>
</div>
</div>

<div class="alert alert-info mt-4 d-flex gap-2" style="font-size:12px"><i class="bi bi-info-circle flex-shrink-0" aria-hidden="true"></i><div><strong>Degraded/offline:</strong> If stream stalls, health shows <span class="badge bg-warning text-dark status-badge">degraded</span> or <span class="badge bg-danger status-badge">disconnected</span>, reconnecting bounded (1s,2s,5s,max 30s, 5 attempts). Stop is idempotent, audited, capture released.</div></div>

@push("styles")
<style>
#previewContainer{max-width:100%;min-width:0}
#previewContainer .preview-stage{width:100%;max-width:100%;height:360px;overflow:hidden;position:relative}
#previewLoadingIndicator{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.35);z-index:2}
.preview-size-small .preview-stage{height:200px}
.preview-size-medium .preview-stage{height:360px}
.preview-size-large .preview-stage{height:min(75vh,680px)}
#previewImg{width:100%;height:100%;max-width:100%;max-height:100%;object-fit:contain}
#previewContainer:fullscreen{background:#000;display:flex;flex-direction:column;overflow:hidden}
#previewContainer:-webkit-full-screen{background:#000;display:flex;flex-direction:column;overflow:hidden}
#previewContainer:fullscreen #previewCard{flex:1;display:flex;flex-direction:column;min-height:0;border:0;border-radius:0}
#previewContainer:-webkit-full-screen #previewCard{flex:1;display:flex;flex-direction:column;min-height:0;border:0;border-radius:0}
#previewContainer:fullscreen .card-body{display:flex;flex-direction:column;flex:1;min-height:0}
#previewContainer:-webkit-full-screen .card-body{display:flex;flex-direction:column;flex:1;min-height:0}
#previewContainer:fullscreen .preview-stage{height:auto!important;flex:1 1 auto;min-height:0}
#previewContainer:-webkit-full-screen .preview-stage{height:auto!important;flex:1 1 auto;min-height:0}
@media(max-width:767.98px){
.preview-size-small .preview-stage{height:180px}
.preview-size-medium .preview-stage{height:240px}
.preview-size-large .preview-stage{height:340px}
}
@media(max-width:575.98px){
.preview-size-small .preview-stage{height:160px}
.preview-size-medium .preview-stage{height:210px}
.preview-size-large .preview-stage{height:300px}
}
</style>
@endpush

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
let prevStatus="";
let lastEmitted=-1, lastSeq=-1, lastProgressAt=Date.now(), mjpegAttempts=0, nextRetryAt=0, previewMode='fallback', lastFallbackSeq=-1;
let frameTimer=null, frameInFlight=false, lastFrameSeq=-1, lastFrameObjUrl=null, frameReceivedAt=0, frameTimes=[];
let frameUrl="{{ route('live.frame', ':id') }}".replace(':id',sessionId);
let previewQualityUrl="{{ route('live.preview-quality', ':id') }}".replace(':id',sessionId);
let evidenceUrlBase="{{ route('live.evidence', [$sessionId, 'FILE']) }}".replace('FILE','');
let currentPreviewProfile="{{ $previewProfile ?? 'low' }}";
let switchingPreview=false;
const PROFILE_RES={low:'320×180',medium:'480×360',high:'640×480'};
async function onPreviewQualityChange(ev){
 let sel=document.getElementById('previewQualitySelect');let want=sel.value;let prev=currentPreviewProfile;
 if(want===prev)return;
  let st=document.getElementById('previewSwitchStatus');st.style.display='';st.textContent='Switching Quality to '+want+'…';setBadge('previewStateBadge','Preview: Switching Quality to '+want,'bg-warning text-dark');
 try{
  let token=document.querySelector('meta[name="csrf-token"]').content;
   let r=await fetchWithTimeout(previewQualityUrl,10000,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':token,'X-Correlation-Id':crypto.randomUUID()},body:JSON.stringify({preview_profile:want})});
  if(!r.ok)throw new Error('preview-quality '+r.status);
  let j=await r.json();currentPreviewProfile=j.preview_profile||want;switchingPreview=true;
  document.getElementById('livePreviewSelected').textContent=currentPreviewProfile+' — '+(PROFILE_RES[currentPreviewProfile]||'');
  let hr=document.getElementById('previewHeaderRes');if(hr)hr.textContent='('+(PROFILE_RES[currentPreviewProfile]||'')+')';
   let rb=document.getElementById('previewResBadge');if(rb)rb.textContent=(PROFILE_RES[currentPreviewProfile]||'')+' preview (not full-res)';
   let ri=document.getElementById('previewResolutionIndicator');if(ri)ri.textContent=(PROFILE_RES[currentPreviewProfile]||'');
   lastProgressAt=Date.now();if(previewMode==='mjpeg'){restartMjpeg(Date.now());}else{lastFrameSeq=-1;frameReceivedAt=0;}
 }catch(e){sel.value=prev;setBadge('previewStateBadge','Preview: quality switch failed — keeping '+prev,'bg-warning text-dark');}
 finally{st.style.display='none';}
}
document.getElementById('previewQualitySelect').addEventListener('change',onPreviewQualityChange);
let currentPreviewSize='medium';
let previousPreviewSize='medium';
let previewFullscreenActive=false;
let suppressFullscreenRevert=false;
const PREVIEW_SIZES={small:{label:'Small'},medium:{label:'Medium'},large:{label:'Large'},fullscreen:{label:'Fullscreen'}};
function isPreviewFullscreen(){return !!(document.fullscreenElement||document.webkitFullscreenElement);}
function normalizePreviewSize(v){return PREVIEW_SIZES[v]?v:'medium';}
function setPreviewSize(size,options){
 options=options||{};
 size=normalizePreviewSize(size);
 let container=document.getElementById('previewContainer');
 if(!container)return;
 if(size!=='fullscreen'){previousPreviewSize=size;try{localStorage.setItem('livePreviewSize',size);}catch(e){}}
 container.setAttribute('data-preview-size',size);
 container.className='preview-container preview-size-'+size;
 let col=document.getElementById('previewColumn');
 if(col)col.className=(size==='large')?'col-12':'col-12 col-lg-8';
 let sel=document.getElementById('previewSizeSelect');
 if(sel&&options.updateSelect!==false)sel.value=size;
 let ind=document.getElementById('previewSizeIndicator');
 if(ind)ind.textContent=PREVIEW_SIZES[size].label+' preview size';
 let met=document.getElementById('livePreviewSize');
 if(met)met.textContent=PREVIEW_SIZES[size].label;
 currentPreviewSize=size;
}
function onPreviewSizeChange(ev){
 let size=normalizePreviewSize(ev&&ev.target?ev.target.value:'medium');
 if(size==='fullscreen'){enterPreviewFullscreen();return;}
 if(isPreviewFullscreen()){suppressFullscreenRevert=true;exitPreviewFullscreen();}
 setPreviewSize(size);
}
function enterPreviewFullscreen(){
 let container=document.getElementById('previewContainer');
 if(!container)return;
 if(isPreviewFullscreen()){setPreviewSize('fullscreen');return;}
 if(currentPreviewSize!=='fullscreen')previousPreviewSize=currentPreviewSize;
 if(!container.requestFullscreen&&!container.webkitRequestFullscreen){fallbackFullscreenUnavailable();return;}
 setPreviewSize('fullscreen');
 try{
  let request=container.requestFullscreen||container.webkitRequestFullscreen;
  let result=request.call(container);
  if(result&&typeof result.catch==='function')result.catch(function(){fallbackFullscreenUnavailable();});
 }catch(e){fallbackFullscreenUnavailable();}
}
function exitPreviewFullscreen(){
 try{
  let result=null;
  if(document.exitFullscreen)result=document.exitFullscreen();
  else if(document.webkitExitFullscreen)result=document.webkitExitFullscreen();
  if(result&&typeof result.catch==='function')result.catch(function(){});
 }catch(e){}
}
function togglePreviewFullscreen(){if(isPreviewFullscreen())exitPreviewFullscreen();else enterPreviewFullscreen();}
function fallbackFullscreenUnavailable(){
 suppressFullscreenRevert=false;
 setPreviewSize('large');
 setBadge('previewStateBadge','Preview: Fullscreen unavailable — expanded preview shown','bg-warning text-dark');
}
function syncPreviewFullscreenState(){
 let active=isPreviewFullscreen();
 previewFullscreenActive=active;
 let btnText=document.getElementById('previewFullscreenBtnText');
 if(btnText)btnText.textContent=active?'Exit Fullscreen':'Enter Fullscreen';
 let btn=document.getElementById('previewFullscreenBtn');
 if(btn){btn.setAttribute('aria-pressed',active?'true':'false');btn.setAttribute('aria-label',active?'Exit Fullscreen':'Enter Fullscreen');}
 if(active){
  if(currentPreviewSize!=='fullscreen'){previousPreviewSize=currentPreviewSize==='fullscreen'?previousPreviewSize:currentPreviewSize;setPreviewSize('fullscreen');}
 }else{
  if(currentPreviewSize==='fullscreen'&&!suppressFullscreenRevert)setPreviewSize(previousPreviewSize||'medium');
  suppressFullscreenRevert=false;
 }
}
function onPreviewImgLoad(){let loading=document.getElementById('previewLoadingIndicator');if(loading)loading.style.display='none';}
document.getElementById('previewSizeSelect').addEventListener('change',onPreviewSizeChange);
document.getElementById('previewFullscreenBtn').addEventListener('click',togglePreviewFullscreen);
document.getElementById('previewStage').addEventListener('dblclick',togglePreviewFullscreen);
document.addEventListener('fullscreenchange',syncPreviewFullscreenState);
document.addEventListener('webkitfullscreenchange',syncPreviewFullscreenState);
document.addEventListener('fullscreenerror',function(){fallbackFullscreenUnavailable();});
document.addEventListener('keydown',function(e){if(e.key==='Escape'&&isPreviewFullscreen())exitPreviewFullscreen();});
try{let savedSize=localStorage.getItem('livePreviewSize');if(savedSize&&savedSize!=='fullscreen')setPreviewSize(savedSize);}catch(e){}
window.setPreviewSize=setPreviewSize;
window.togglePreviewFullscreen=togglePreviewFullscreen;
window.enterPreviewFullscreen=enterPreviewFullscreen;
window.exitPreviewFullscreen=exitPreviewFullscreen;
function backoffMs(n){return Math.min(1000*Math.pow(2,Math.max(0,n-1)),8000);}
function onPreviewImgError(){if(previewMode==='fallback'){return;}lastProgressAt=Date.now()-5000;showPreviewFallback('Preview connection lost — reconnecting…');}
function restartMjpeg(now){let img=document.getElementById('previewImg');let base=img.getAttribute('data-preview-url');mjpegAttempts++;nextRetryAt=now+backoffMs(mjpegAttempts);previewMode='mjpeg';if(base)img.src=base+(base.includes('?')?'&':'?')+'retry='+now;img.style.display='';let ld=document.getElementById('previewLoadingIndicator');if(ld)ld.style.display='none';let f=document.getElementById('previewFallback');if(f)f.style.display='none';setBadge('previewStateBadge','Preview: reconnecting','bg-warning text-dark');}
function showLatestFrameFallback(seq){previewMode='fallback';let img=document.getElementById('previewImg');let f=document.getElementById('previewFallback');if(seq>=0&&seq!==lastFallbackSeq){lastFallbackSeq=seq;img.src=frameUrl+(frameUrl.includes('?')?'&':'?')+'seq='+seq;}if(img.getAttribute('src')){img.style.display='';if(f)f.style.display='none';}setBadge('previewStateBadge','Preview: latest frame (degraded)','bg-warning text-dark');}
function setBadge(id,text,cls){let el=document.getElementById(id);if(!el)return;el.textContent=text;el.className='badge '+cls+' status-badge';if(id==='previewStateBadge'){let cs=document.getElementById('previewConnectionStatus');if(cs){cs.textContent=text;cs.className='badge '+cls+' status-badge';}}}
function fallbackStatus(j){
 if(j.state==='stopped')return 'monitoring_stopped';
 if(j.state==='failed')return 'camera_disconnected';
 if(j.state==='reconnecting')return 'camera_connecting';
 if(j.state==='monitoring'||j.state==='connected')return (j.metrics&&j.metrics.frame_count>0)?'ai_processing':'camera_active';
 if(j.state==='disconnected')return 'camera_disconnected';
 return 'session_created';
}
function showPreviewFallback(msg){let f=document.getElementById('previewFallback');let img=document.getElementById('previewImg');let ld=document.getElementById('previewLoadingIndicator');if(ld)ld.style.display='none';if(f)f.style.display='block';if(img)img.style.display='none';if(msg)document.getElementById('previewFallbackText').textContent=msg;setBadge('previewStateBadge','Preview: Preview Unavailable','bg-danger');}
function hidePreviewFallback(){let f=document.getElementById('previewFallback');let img=document.getElementById('previewImg');let ld=document.getElementById('previewLoadingIndicator');if(ld)ld.style.display='none';previewMode='fallback';if(f)f.style.display='none';if(img)img.style.display='';setBadge('previewStateBadge','Preview: Receiving Frames','bg-success');}
function fetchWithTimeout(url,timeoutMs,options){
 let controller=new AbortController();
 let timer=setTimeout(function(){controller.abort();},timeoutMs);
 let opts=Object.assign({},options||{});
 opts.signal=controller.signal;
 return fetch(url,opts).then(function(r){clearTimeout(timer);return r;},function(err){clearTimeout(timer);throw err;});
}
let pollTimer=null,pollInFlight=false,pollSeq=0;
async function pollLive(){
 if(pollInFlight)return;
 pollInFlight=true;
 let mySeq=++pollSeq;
 try{
 let j=null;
 try{
  let h=await fetchWithTimeout(healthUrl,5000,{headers:{"X-Correlation-Id":crypto.randomUUID()}});
  if(!h.ok)throw new Error('health '+h.status);
  j=await h.json();
 }catch(e){
  setBadge('connStatus','AI service unavailable','bg-danger');
  setBadge('monStatus','Unavailable','bg-danger');
  setBadge('topStatus','Unavailable','bg-danger');
  document.getElementById('liveFps').textContent='Unavailable';
   document.getElementById('livePreviewFps').textContent='Unavailable';
   document.getElementById('livePreviewSelected').textContent='Unavailable';
    document.getElementById('livePreviewActual').textContent='Unavailable';
    let ri3=document.getElementById('previewResolutionIndicator');if(ri3)ri3.textContent='Unavailable';
    document.getElementById('livePreviewHealth').textContent='unavailable';
   document.getElementById('livePreviewEncode').textContent='Unavailable';
   document.getElementById('liveLatency').textContent='Unavailable';
  document.getElementById('liveAlertLatency').textContent='Unavailable';
  document.getElementById('liveLastFrame').textContent='Unavailable';
  document.getElementById('liveFrames').textContent='Unavailable';
   let hint=document.getElementById('liveHint');hint.className='alert alert-danger py-2 mt-3 mb-0';hint.textContent='Health Unavailable: cannot reach the session health endpoint (request failed or timed out after 5s). The preview uses short frame-polling requests and is independent of health. Polling retries automatically; if this persists while frames move, check the AI service connection and server load.';
   let bar=document.getElementById('liveProgress');bar.style.width='100%';bar.className='progress-bar bg-danger progress-bar-striped';
   // Health failure must not hide a flowing MJPEG preview.
  }
  if(j&&mySeq===pollSeq){
 let d=j.diagnostics||{};let m=j.metrics||{};
 let key=d.display_status||fallbackStatus(j);
 let meta=LABELS[key]||LABELS.session_created;
 setBadge('connStatus',meta.label,meta.cls);
 setBadge('monStatus',key==='monitoring_stopped'?'Stopped':(key==='ai_processing'||key==='frames_receiving')?'Monitoring':meta.label,key==='monitoring_stopped'?'bg-dark':meta.cls);
 setBadge('topStatus',meta.label,meta.cls);
   document.getElementById('liveFps').textContent=((m.processing_fps||m.fps||0)>0&&(d.frames_processed||0)>0)?Number(m.processing_fps||m.fps).toFixed(1):'Unavailable';
    let measuredFps=measuredPreviewFps();document.getElementById('livePreviewFps').textContent=((d.preview_fps||m.preview_fps||0)>0&&(d.preview_frames_emitted||0)>0)?Number(d.preview_fps||m.preview_fps).toFixed(1):(measuredFps>0?measuredFps.toFixed(1):'Unavailable');
   let prof=d.preview_profile||m.preview_profile||currentPreviewProfile;
   if(prof){currentPreviewProfile=prof;let sel2=document.getElementById('previewQualitySelect');if(sel2&&document.activeElement!==sel2)sel2.value=prof;}
   let selRes=d.selected_preview_resolution||d.preview_resolution||((d.preview_width&&d.preview_height)?(d.preview_width+'×'+d.preview_height):(PROFILE_RES[prof]||null));
   document.getElementById('livePreviewSelected').textContent=selRes?((prof||'')+' — '+String(selRes).replace('x','×')):'Unavailable';
   let actRes=d.actual_preview_resolution||((d.actual_preview_width&&d.actual_preview_height)?(d.actual_preview_width+'×'+d.actual_preview_height):null);
   document.getElementById('livePreviewActual').textContent=actRes?String(actRes).replace('x','×'):'Unavailable';
   let hstat=d.preview_delivery_status||d.preview_health||'unavailable';let hEl=document.getElementById('livePreviewHealth');hEl.textContent=hstat;hEl.className='badge status-badge '+(hstat==='active'?'bg-success':(hstat==='ended'||hstat==='stalled'||hstat==='never_emitted')?'bg-danger':'bg-secondary');
   let enc=d.preview_encode_latency_avg_ms!=null?d.preview_encode_latency_avg_ms:d.preview_encode_latency_ms;document.getElementById('livePreviewEncode').textContent=enc!=null?Number(enc).toFixed(1)+' ms avg':'Unavailable';
   let hr2=document.getElementById('previewHeaderRes');if(hr2&&selRes)hr2.textContent='('+String(selRes).replace('x','×')+')';
   let ri2=document.getElementById('previewResolutionIndicator');if(ri2&&selRes)ri2.textContent=String(selRes).replace('x','×');
 document.getElementById('liveLatency').textContent=(m.latency_ms||0)>0?Math.round(m.latency_ms)+' ms':'Unavailable';
 document.getElementById('liveAlertLatency').textContent=(m.alert_latency_ms||0)>0?Math.round(m.alert_latency_ms)+' ms':'Unavailable';
 if(j.last_frame_time){let age=(d.last_frame_age_seconds==null)?'':(' ('+Math.round(d.last_frame_age_seconds)+'s ago)');document.getElementById('liveLastFrame').textContent=new Date(j.last_frame_time*1000).toLocaleTimeString()+age;}else{document.getElementById('liveLastFrame').textContent='Unavailable';}
   document.getElementById('liveFrames').textContent=(d.frames_captured||0)+' captured · '+(d.frames_processed||0)+' processed · '+(d.preview_frames_emitted||0)+' preview · seq '+(d.preview_frame_sequence||0)+' · '+(d.preview_frames_generated||0)+' generated · '+(d.active_preview_clients||0)+' clients';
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
  let seq=(d.preview_frame_sequence==null?emitted:d.preview_frame_sequence);
  let nowMs=Date.now();
  if(emitted>lastEmitted||seq>lastSeq){lastEmitted=Math.max(lastEmitted,emitted);lastSeq=Math.max(lastSeq,seq);lastProgressAt=nowMs;if(previewMode==='mjpeg')mjpegAttempts=0;}
  let activePreview=(key==='ai_processing'||key==='frames_receiving');
   if(key==='monitoring_stopped'){stopFramePolling();if(isPreviewFullscreen())exitPreviewFullscreen();let img=document.getElementById('previewImg');if(img&&img.getAttribute('src'))img.removeAttribute('src');showPreviewFallback(meta.label+': '+meta.hint);}
  else if(activePreview){
   if(frameReceivedAt>0&&(nowMs-frameReceivedAt)<=6000){hidePreviewFallback();}
   else if(frameReceivedAt===0){showPreviewFallback('Connecting to camera… frames have not arrived yet.');setBadge('previewStateBadge','Preview: Connecting…','bg-warning text-dark');}
   else{showPreviewFallback('Preview frames stalled — AI processing continues; checking session health…');}
  }
  else{showPreviewFallback(meta.label+': '+meta.hint);}
  prevStatus=key;
  if(key==='monitoring_stopped'&&pollTimer){clearInterval(pollTimer);pollTimer=null;}
  }
  if(mySeq===pollSeq){
   try{let ev=await fetchWithTimeout(eventsUrl,5000,{headers:{"X-Correlation-Id":crypto.randomUUID()}});if(ev.ok){let j2=await ev.json();document.getElementById('eventCount').textContent=j2.total;updateEvidencePanel(j2.events);let tb=document.getElementById('liveEvents');if(j2.total>0){tb.innerHTML=j2.events.map(e=>`<tr><td><span class="badge bg-danger status-badge">${e.event_type}</span></td><td><span class="badge bg-dark status-badge">ID:${e.track_id}</span></td><td style="font-size:12px">${e.explanation?e.explanation.substring(0,40):'—'}</td><td style="font-size:11px">${e.start_frame}</td></tr>`).join('')}}}catch(e){/* keep previous events; next poll retries */}
  }
 }finally{if(mySeq===pollSeq)pollInFlight=false;}
}
function measuredPreviewFps(){let now=Date.now();while(frameTimes.length&&now-frameTimes[0]>2000)frameTimes.shift();if(frameTimes.length<2)return 0;let span=(frameTimes[frameTimes.length-1]-frameTimes[0])/1000;return span>0?(frameTimes.length-1)/span:0;}
function stopFramePolling(){if(frameTimer){clearInterval(frameTimer);frameTimer=null;}}
async function pollFrame(){
 if(frameInFlight)return;
 frameInFlight=true;
 try{
  let r=await fetchWithTimeout(frameUrl+(frameUrl.includes('?')?'&':'?')+'_='+Date.now(),4000,{cache:'no-store',headers:{"X-Correlation-Id":crypto.randomUUID()}});
  if(!r.ok)return;
  let seqHeader=r.headers.get('X-Preview-Sequence');
  let seq=seqHeader==null?null:parseInt(seqHeader,10);
  if(seq!==null&&seq===lastFrameSeq)return;
  let blob=await r.blob();
  if(!blob||blob.size===0)return;
  let url=URL.createObjectURL(blob);
  let img=document.getElementById('previewImg');if(!img){URL.revokeObjectURL(url);return;}
  img.src=url;img.style.display='';
  if(lastFrameObjUrl)URL.revokeObjectURL(lastFrameObjUrl);
  lastFrameObjUrl=url;if(seq!==null)lastFrameSeq=seq;
  frameReceivedAt=Date.now();frameTimes.push(frameReceivedAt);if(frameTimes.length>100)frameTimes.shift();
  let fb=document.getElementById('previewFallback');if(fb)fb.style.display='none';
  let ld=document.getElementById('previewLoadingIndicator');if(ld)ld.style.display='none';
  setBadge('previewStateBadge','Preview: Receiving Frames','bg-success');
 }catch(e){/* next tick retries; keep last good frame */}
 finally{frameInFlight=false;}
}
function updateEvidencePanel(events){
 let list=(events||[]).filter(function(e){return e&&e.evidence_file&&e.has_evidence;});
 let img=document.getElementById('evidenceImg');let ph=document.getElementById('evidencePlaceholder');let cap=document.getElementById('evidenceCaption');
 if(!img||!list.length)return;
 let ev=list[list.length-1];
 if(img.dataset.evidenceFile!==ev.evidence_file){img.dataset.evidenceFile=ev.evidence_file;img.src=evidenceUrlBase+encodeURIComponent(ev.evidence_file);}
 img.style.display='';if(ph)ph.style.display='none';
 if(cap)cap.textContent=(ev.event_type||ev.event_code||'Event')+' · Track '+(ev.track_id==null?0:ev.track_id)+' · Frame '+(ev.start_frame==null?'—':ev.start_frame);
}
let stopSubmitting=false;
let stopForm=document.getElementById('stopMonitoringForm');
if(stopForm)stopForm.addEventListener('submit',function(ev){if(stopSubmitting){ev.preventDefault();return;}stopSubmitting=true;stopFramePolling();if(pollTimer){clearInterval(pollTimer);pollTimer=null;}let img=document.getElementById('previewImg');if(img){img.removeAttribute('src');if(lastFrameObjUrl){URL.revokeObjectURL(lastFrameObjUrl);lastFrameObjUrl=null;}}let b=document.getElementById('stopMonitoringBtn');if(b){b.disabled=true;b.textContent='Stopping…';}});
function startPolling(){if(pollTimer)return;pollLive();pollTimer=setInterval(pollLive,2000);}
startPolling();
frameTimer=setInterval(pollFrame,250);pollFrame();
</script>
@endpush
@endsection
