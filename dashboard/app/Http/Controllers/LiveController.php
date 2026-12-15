<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Models\AnalysisJob;
use App\Models\CameraSource;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Services\AiServiceClient;
use App\Services\AiServiceException;
use App\Services\LiveSessionSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LiveController extends Controller
{
    public function index(Request $request)
    {
        $sessions = ExamSession::with('room')->latest()->get();
        $cameras = CameraSource::with('session')->latest()->get();

        return view('live.index', compact('sessions', 'cameras'));
    }

    public function start(Request $request, AiServiceClient $client)
    {
        $request->validate([
            'exam_session_id' => 'required|exists:exam_sessions,id',
            'camera_source_id' => 'nullable|exists:camera_sources,id',
            'source_type' => 'required|in:webcam,rtsp,http,test,test_source',
            'identifier' => 'required|string|max:500',
            'preview_profile' => 'nullable|in:low,medium,high',
        ]);
        if ($request->source_type === 'webcam' && ! preg_match('/^\d+$/', trim($request->identifier))) {
            return back()->withErrors(['identifier' => 'Webcam identifier must be a non-negative camera index (usually 0).'])->withInput();
        }
        $user = auth()->user();
        if (! $user->hasAnyRole(['system_admin', 'exam_admin', 'invigilator'])) {
            abort(403, 'Forbidden - insufficient role');
        }

        // Prevent duplicate start for same session
        $existing = AnalysisJob::where('exam_session_id', $request->exam_session_id)->whereIn('status', ['processing', 'queued'])->where('source_type', 'live_stream')->first();
        if ($existing) {
            return back()->withErrors(['live' => 'Already monitoring session '.$existing->exam_session_id.' (job '.$existing->id.' is '.$existing->status.')']);
        }

        $correlationId = (string) Str::uuid();
        $aiSessionId = null;
        try {
            $payload = [
                'source_type' => $request->source_type,
                'identifier' => $request->identifier,
                'session_name' => 'live-'.$request->exam_session_id,
                'preview_profile' => $request->input('preview_profile', 'low'),
            ];
            $result = $client->createLiveSession($payload, $correlationId);
            $aiSessionId = $result['session_id'] ?? null;
            $sessionId = $aiSessionId ?? (string) Str::uuid();
            // Create local job record for live session
            $job = AnalysisJob::create([
                'exam_session_id' => $request->exam_session_id,
                'source_type' => 'live_stream',
                'camera_source_id' => $request->camera_source_id,
                'model_version_id' => ModelVersion::first()?->id ?? 1,
                'status' => 'processing',
                'remote_job_id' => $sessionId,
                'remote_status' => 'monitoring',
                'correlation_id' => $correlationId,
                'config' => ['source_type' => $request->source_type, 'identifier' => $request->identifier, 'preview_profile' => $request->input('preview_profile', 'low')],
                'created_by' => auth()->id(),
                'started_at' => now(),
            ]);
            AuditHelper::log('live_start', 'exam_session', (string) $request->exam_session_id, 'success', ['session_id' => $sessionId, 'correlation_id' => $correlationId]);

            return redirect()->route('live.show', $sessionId)->with('success', 'Monitoring started (session '.$sessionId.')');
        } catch (AiServiceException $e) {
            $this->stopOrphanedAiSession($client, $aiSessionId, $correlationId);
            if ($e->statusCode === 409) {
                return back()->withErrors(['live' => 'Single-source limit: already monitoring'])->withInput();
            }

            return back()->withErrors(['live' => 'AI service error: '.substr($e->getMessage(), 0, 200)])->withInput();
        } catch (\Throwable $e) {
            // The AI session may already be running (started above) while a
            // later local step (job create / audit) failed. Stop it so an
            // orphaned session does not block the single-source limit forever.
            $this->stopOrphanedAiSession($client, $aiSessionId, $correlationId);

            return back()->withErrors(['live' => 'Failed to start monitoring: '.substr($e->getMessage(), 0, 200)])->withInput();
        }
    }

    public function show(Request $request, string $sessionId)
    {
        $user = auth()->user();
        if (! $user->hasAnyRole(['system_admin', 'exam_admin', 'invigilator', 'reviewer', 'auditor'])) {
            abort(403);
        }
        if (! Str::isUuid($sessionId)) {
            abort(422, 'Invalid session_id');
        }
        $examSession = ExamSession::with('room')->first();
        $job = AnalysisJob::where('remote_job_id', $sessionId)->first();
        $previewProfile = $job?->config['preview_profile'] ?? 'low';
        if (! in_array($previewProfile, ['low', 'medium', 'high'], true)) {
            $previewProfile = 'low';
        }

        return view('live.show', compact('sessionId', 'examSession', 'previewProfile'));
    }

    public function stop(Request $request, string $sessionId, AiServiceClient $client)
    {
        $user = auth()->user();
        if (! $user->hasAnyRole(['system_admin', 'exam_admin', 'invigilator'])) {
            abort(403);
        }
        if (! Str::isUuid($sessionId)) {
            abort(422);
        }
        $correlationId = (string) Str::uuid();
        try {
            // AiServiceClient treats an upstream 404 (unknown/gone session)
            // as already-stopped; FastAPI stop is idempotent for known
            // sessions. Any other failure (401/403/422/5xx/connection) means
            // the AI session may still be running: surface the real error
            // and do NOT mark the local job stopped.
            $client->stopLiveSession($sessionId, $correlationId);
        } catch (\Throwable $e) {
            Log::warning('Live stop failed; session not marked stopped', ['session_id' => $sessionId, 'correlation_id' => $correlationId, 'error' => $e->getMessage()]);
            AuditHelper::log('live_stop', 'exam_session', $sessionId, 'failure', ['correlation_id' => $correlationId, 'error' => substr($e->getMessage(), 0, 200)]);

            return redirect()->route('live.show', $sessionId)->withErrors(['live' => 'Failed to stop monitoring on the AI service'.($e instanceof AiServiceException ? ' (HTTP '.$e->statusCode.')' : '').'. The session may still be running and the camera may not be released; check the AI service and try Stop again.']);
        }
        // Update local job if exists, syncing real live metrics/events first
        // (session counters remain available after stop in the AI service).
        $job = AnalysisJob::where('remote_job_id', $sessionId)->first();
        $syncFailed = false;
        if ($job) {
            $job->update(['completed_at' => $job->completed_at ?? now()]);
            try {
                app(LiveSessionSyncService::class)->syncLiveJob($job, $client);
            } catch (\Throwable $e) {
                $syncFailed = true;
                Log::warning('Live metric sync on stop failed; report will show metrics unavailable', ['job_id' => $job->id, 'error' => $e->getMessage()]);
            }
            $job->update(['status' => 'cancelled', 'remote_status' => 'stopped', 'completed_at' => $job->completed_at ?? now()]);
        }
        AuditHelper::log('live_stop', 'exam_session', $sessionId, 'success', ['correlation_id' => $correlationId]);

        return redirect()->route('live.index')->with('success', $syncFailed
            ? 'Monitoring stopped. Final metrics sync failed, so the report may show metrics unavailable.'
            : 'Monitoring stopped');
    }

    public function health(Request $request, string $sessionId, AiServiceClient $client)
    {
        $user = auth()->user();
        if (! $user->hasAnyRole(['system_admin', 'exam_admin', 'invigilator', 'reviewer', 'auditor'])) {
            abort(403);
        }
        if (! Str::isUuid($sessionId)) {
            return response()->json(['error' => 'invalid session_id'], 422);
        }
        try {
            $data = $client->getLiveHealth($sessionId);

            return response()->json($data);
        } catch (AiServiceException $e) {
            $status = in_array($e->statusCode, [401, 403, 404, 422], true) ? $e->statusCode : 503;

            return response()->json(['error' => substr($e->getMessage(), 0, 200)], $status);
        } catch (\Throwable $e) {
            return response()->json(['error' => substr($e->getMessage(), 0, 200)], 503);
        }
    }

    public function events(Request $request, string $sessionId, AiServiceClient $client)
    {
        $user = auth()->user();
        if (! $user->hasAnyRole(['system_admin', 'exam_admin', 'invigilator', 'reviewer', 'auditor'])) {
            abort(403);
        }
        if (! Str::isUuid($sessionId)) {
            return response()->json(['error' => 'invalid session_id'], 422);
        }
        try {
            $data = $client->getLiveEvents($sessionId);

            return response()->json($data);
        } catch (AiServiceException $e) {
            $status = in_array($e->statusCode, [401, 403, 404, 422], true) ? $e->statusCode : 503;

            return response()->json(['error' => substr($e->getMessage(), 0, 200)], $status);
        } catch (\Throwable $e) {
            return response()->json(['error' => substr($e->getMessage(), 0, 200)], 503);
        }
    }

    public function preview(Request $request, string $sessionId, AiServiceClient $client)
    {
        $user = auth()->user();
        if (! $user->hasAnyRole(['system_admin', 'exam_admin', 'invigilator', 'reviewer', 'auditor'])) {
            abort(403);
        }
        if (! Str::isUuid($sessionId)) {
            abort(422, 'invalid session_id');
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        try {
            $response = $client->proxyLivePreview($sessionId);

            return $response;
        } catch (AiServiceException $e) {
            $status = in_array($e->statusCode, [401, 404, 409, 422], true) ? $e->statusCode : 503;
            abort($status, 'Preview unavailable');
        } catch (\Throwable $e) {
            abort(503, 'Preview unavailable');
        }
    }

    public function previewQuality(Request $request, string $sessionId, AiServiceClient $client)
    {
        $user = auth()->user();
        if (! $user->hasAnyRole(['system_admin', 'exam_admin', 'invigilator', 'reviewer', 'auditor'])) {
            abort(403);
        }
        if (! Str::isUuid($sessionId)) {
            return response()->json(['error' => 'invalid session_id'], 422);
        }
        $validated = $request->validate([
            'preview_profile' => 'required|in:low,medium,high',
        ]);
        try {
            $data = $client->setLivePreviewQuality($sessionId, $validated['preview_profile']);

            return response()->json($data);
        } catch (AiServiceException $e) {
            $status = in_array($e->statusCode, [401, 404, 409, 422], true) ? $e->statusCode : 503;

            return response()->json(['error' => 'Preview quality update unavailable'], $status);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Preview quality update unavailable'], 503);
        }
    }

    public function frame(Request $request, string $sessionId, AiServiceClient $client)
    {
        $user = auth()->user();
        if (! $user->hasAnyRole(['system_admin', 'exam_admin', 'invigilator', 'reviewer', 'auditor'])) {
            abort(403);
        }
        if (! Str::isUuid($sessionId)) {
            abort(422, 'invalid session_id');
        }
        try {
            return $client->getLiveFrame($sessionId);
        } catch (AiServiceException $e) {
            $status = in_array($e->statusCode, [401, 404, 409, 422], true) ? $e->statusCode : 503;
            abort($status, 'Preview unavailable');
        } catch (\Throwable $e) {
            abort(503, 'Preview unavailable');
        }
    }

    public function evidencePreview(Request $request, string $sessionId, string $filename, AiServiceClient $client)
    {
        $user = auth()->user();
        if (! $user->hasAnyRole(['system_admin', 'exam_admin', 'invigilator', 'reviewer', 'auditor'])) {
            abort(403);
        }
        if (! Str::isUuid($sessionId)) {
            abort(422, 'invalid session_id');
        }
        if ($filename !== basename($filename) || ! preg_match('/^job_[0-9a-f-]{36}_frame_\d{6}_track_.+\.jpg$/i', $filename)) {
            abort(404, 'Evidence unavailable');
        }
        $correlationId = (string) Str::uuid();
        try {
            $bytes = $client->getLiveEvidenceFile($sessionId, $filename, $correlationId);
        } catch (\Throwable $e) {
            abort(404, 'Evidence unavailable');
        }
        AuditHelper::log('live_evidence_accessed', 'exam_session', $sessionId, 'success', ['correlation_id' => $correlationId, 'evidence_file' => $filename]);

        return response()->make($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'no-cache, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Best-effort cleanup: if the AI session was started but a later local
     * step failed, stop the remote session so it does not hold the
     * single-source slot (and the physical camera) indefinitely.
     */
    private function stopOrphanedAiSession(AiServiceClient $client, ?string $aiSessionId, string $correlationId): void
    {
        if (! $aiSessionId) {
            return;
        }
        try {
            $client->stopLiveSession($aiSessionId, $correlationId);
        } catch (\Throwable $e) {
            Log::warning('Failed to stop orphaned AI live session after local start failure', [
                'session_id' => $aiSessionId,
                'correlation_id' => $correlationId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
