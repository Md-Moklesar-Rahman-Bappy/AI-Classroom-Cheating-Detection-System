<?php

use App\Http\Controllers\AnalysisJobController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CameraSourceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DetectionEventController;
use App\Http\Controllers\EvidenceController;
use App\Http\Controllers\ExamRoomController;
use App\Http\Controllers\ExamSessionController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\ModelVersionController;
use App\Http\Controllers\PlaybackController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewCenterController;
use App\Http\Controllers\ReviewDecisionController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VideoAssetController;
use App\Models\ProcessingMetric;
use App\Services\AiServiceClient;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});
Route::get('/health/ai', function (AiServiceClient $client) {
    try {
        $data = $client->healthCheck();

        return response()->json(['ai_service' => 'ok', 'data' => $data]);
    } catch (Throwable $e) {
        return response()->json(['ai_service' => 'unavailable', 'error' => substr($e->getMessage(), 0, 200)], 503);
    }
})->name('health.ai');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('exam-rooms/{id}/restore', [ExamRoomController::class, 'restore'])->name('exam-rooms.restore')->middleware('role:system_admin,exam_admin');
    Route::resource('exam-rooms', ExamRoomController::class)->except(['store', 'update', 'destroy']);
    Route::post('exam-rooms', [ExamRoomController::class, 'store'])->name('exam-rooms.store')->middleware('role:system_admin,exam_admin');
    Route::match(['put', 'patch'], 'exam-rooms/{exam_room}', [ExamRoomController::class, 'update'])->name('exam-rooms.update')->middleware('role:system_admin,exam_admin');
    Route::delete('exam-rooms/{exam_room}', [ExamRoomController::class, 'destroy'])->name('exam-rooms.destroy')->middleware('role:system_admin,exam_admin');
    Route::post('exam-sessions/{id}/restore', [ExamSessionController::class, 'restore'])->name('exam-sessions.restore')->middleware('role:system_admin,exam_admin,invigilator');
    Route::resource('exam-sessions', ExamSessionController::class)->except(['store', 'update', 'destroy']);
    Route::post('exam-sessions', [ExamSessionController::class, 'store'])->name('exam-sessions.store')->middleware('role:system_admin,exam_admin,invigilator');
    Route::match(['put', 'patch'], 'exam-sessions/{exam_session}', [ExamSessionController::class, 'update'])->name('exam-sessions.update')->middleware('role:system_admin,exam_admin,invigilator');
    Route::delete('exam-sessions/{exam_session}', [ExamSessionController::class, 'destroy'])->name('exam-sessions.destroy')->middleware('role:system_admin,exam_admin,invigilator');
    Route::resource('camera-sources', CameraSourceController::class)->except(['store', 'update', 'destroy']);
    Route::post('camera-sources', [CameraSourceController::class, 'store'])->name('camera-sources.store')->middleware('role:system_admin,exam_admin');
    Route::match(['put', 'patch'], 'camera-sources/{camera_source}', [CameraSourceController::class, 'update'])->name('camera-sources.update')->middleware('role:system_admin,exam_admin');
    Route::delete('camera-sources/{camera_source}', [CameraSourceController::class, 'destroy'])->name('camera-sources.destroy')->middleware('role:system_admin,exam_admin');
    Route::post('camera-sources/{id}/restore', [CameraSourceController::class, 'restore'])->name('camera-sources.restore')->middleware('role:system_admin,exam_admin');
    Route::post('video-assets/{id}/restore', [VideoAssetController::class, 'restore'])->name('video-assets.restore')->middleware('role:system_admin,exam_admin');
    Route::get('video-assets/{id}/recover', [VideoAssetController::class, 'recoverPage'])->name('video-assets.recover')->middleware('role:system_admin,exam_admin');
    Route::post('video-assets/{id}/replace-file', [VideoAssetController::class, 'replaceFile'])->name('video-assets.replace-file')->middleware('role:system_admin,exam_admin');
    Route::resource('video-assets', VideoAssetController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
    Route::post('analysis-jobs/{id}/restore', [AnalysisJobController::class, 'restore'])->name('analysis-jobs.restore');
    Route::resource('analysis-jobs', AnalysisJobController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
    Route::post('analysis-jobs/{analysisJob}/sync', [AnalysisJobController::class, 'sync'])->name('analysis-jobs.sync');
    Route::post('analysis-jobs/{analysisJob}/cancel', [AnalysisJobController::class, 'cancel'])->name('analysis-jobs.cancel');
    Route::post('analysis-jobs/{analysisJob}/retry', [AnalysisJobController::class, 'retry'])->name('analysis-jobs.retry');
    Route::post('analysis-jobs/{analysisJob}/retry-submission', [AnalysisJobController::class, 'retrySubmission'])->name('analysis-jobs.retry-submission');
    Route::post('analysis-jobs/{analysisJob}/reconcile', [AnalysisJobController::class, 'reconcile'])->name('analysis-jobs.reconcile');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index')->middleware('role:system_admin,exam_admin,invigilator,reviewer,auditor');
    Route::get('analysis-jobs/{analysisJob}/report', [ReportController::class, 'show'])->name('reports.show')->middleware('role:system_admin,exam_admin,invigilator,reviewer,auditor');
    Route::get('analysis-jobs/{analysisJob}/report/download', [ReportController::class, 'download'])->name('reports.download')->middleware('role:system_admin,exam_admin,invigilator,reviewer,auditor');
    Route::resource('detection-events', DetectionEventController::class)->only(['index', 'show']);
    Route::get('incidents', [IncidentController::class, 'index'])->name('incidents.index');
    Route::get('incidents/{incident}', [IncidentController::class, 'show'])->name('incidents.show');
    Route::get('reviews', [ReviewCenterController::class, 'index'])->name('reviews.index')->middleware('role:system_admin,exam_admin,reviewer,invigilator,auditor');
    Route::delete('detection-events/{detectionEvent}', [DetectionEventController::class, 'destroy'])->name('detection-events.destroy')->middleware('role:system_admin,exam_admin');
    Route::post('detection-events/bulk-delete', [DetectionEventController::class, 'bulkDestroy'])->name('detection-events.bulk-delete')->middleware('role:system_admin,exam_admin');
    Route::post('detection-events/bulk-restore', [DetectionEventController::class, 'bulkRestore'])->name('detection-events.bulk-restore')->middleware('role:system_admin,exam_admin');
    Route::post('detection-events/{id}/restore', [DetectionEventController::class, 'restore'])->name('detection-events.restore')->middleware('role:system_admin,exam_admin');
    Route::post('detection-events/{detectionEvent}/review', [ReviewDecisionController::class, 'store'])->name('detection-events.review')->middleware('role:reviewer,system_admin,exam_admin');
    Route::get('evidence', [EvidenceController::class, 'index'])->name('evidence.index')->middleware('role:system_admin,exam_admin,reviewer,invigilator,auditor');
    Route::get('evidence/{evidence}', [EvidenceController::class, 'show'])->name('evidence.show')->middleware('role:system_admin,exam_admin,reviewer,invigilator,auditor');
    Route::get('evidence/{evidence}/download', [EvidenceController::class, 'download'])->name('evidence.download')->middleware('role:system_admin,exam_admin,reviewer,invigilator,auditor');
    Route::delete('evidence/{evidence}', [EvidenceController::class, 'destroy'])->name('evidence.destroy')->middleware('role:system_admin,exam_admin');
    Route::post('evidence/bulk-delete', [EvidenceController::class, 'bulkDestroy'])->name('evidence.bulk-delete')->middleware('role:system_admin,exam_admin');
    Route::post('evidence/bulk-restore', [EvidenceController::class, 'bulkRestore'])->name('evidence.bulk-restore')->middleware('role:system_admin,exam_admin');
    Route::post('evidence/{id}/restore', [EvidenceController::class, 'restore'])->name('evidence.restore')->middleware('role:system_admin,exam_admin');
    Route::resource('model-versions', ModelVersionController::class)->except(['store', 'update', 'destroy']);
    Route::post('model-versions', [ModelVersionController::class, 'store'])->name('model-versions.store')->middleware('role:system_admin,exam_admin');
    Route::match(['put', 'patch'], 'model-versions/{model_version}', [ModelVersionController::class, 'update'])->name('model-versions.update')->middleware('role:system_admin,exam_admin');
    Route::delete('model-versions/{model_version}', [ModelVersionController::class, 'destroy'])->name('model-versions.destroy')->middleware('role:system_admin,exam_admin');
    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index')->middleware('role:system_admin,auditor,exam_admin');
    Route::post('users/{id}/restore', [UserController::class, 'restore'])->name('users.restore')->middleware('role:system_admin');
    Route::resource('users', UserController::class)->middleware('role:system_admin');
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('playback/{videoAsset}', [PlaybackController::class, 'show'])->name('playback.show');
        Route::get('playback/{videoAsset}/tracks', [PlaybackController::class, 'tracks'])->name('playback.tracks');
        Route::get('playback/{videoAsset}/stream', [PlaybackController::class, 'stream'])->name('playback.stream');
    });
    Route::get('trash', [TrashController::class, 'index'])->name('trash.index')->middleware('role:system_admin,exam_admin');
    Route::post('trash/restore/{id}', [TrashController::class, 'restore'])->name('trash.restore')->middleware('role:system_admin,exam_admin');
    Route::post('trash/force/{id}', [TrashController::class, 'forceDelete'])->name('trash.force')->middleware('role:system_admin');
    Route::post('trash/bulk-restore', [TrashController::class, 'bulkRestore'])->name('trash.bulk-restore')->middleware('role:system_admin,exam_admin');
    Route::post('trash/bulk-force', [TrashController::class, 'bulkForceDelete'])->name('trash.bulk-force')->middleware('role:system_admin');
    Route::get('live', [LiveController::class, 'index'])->name('live.index')->middleware('role:system_admin,exam_admin,invigilator,reviewer,auditor');
    Route::post('live/start', [LiveController::class, 'start'])->name('live.start')->middleware('role:system_admin,exam_admin,invigilator');
    Route::get('live/{sessionId}', [LiveController::class, 'show'])->name('live.show')->middleware('role:system_admin,exam_admin,invigilator,reviewer,auditor');
    Route::post('live/{sessionId}/stop', [LiveController::class, 'stop'])->name('live.stop')->middleware('role:system_admin,exam_admin,invigilator');
    Route::get('live/{sessionId}/health', [LiveController::class, 'health'])->name('live.health')->middleware('role:system_admin,exam_admin,invigilator,reviewer,auditor');
    Route::get('live/{sessionId}/events', [LiveController::class, 'events'])->name('live.events')->middleware('role:system_admin,exam_admin,invigilator,reviewer,auditor');
    Route::get('live/{sessionId}/preview', [LiveController::class, 'preview'])->name('live.preview')->middleware('role:system_admin,exam_admin,invigilator,reviewer,auditor');
    Route::post('live/{sessionId}/preview-quality', [LiveController::class, 'previewQuality'])->name('live.preview-quality')->middleware('role:system_admin,exam_admin,invigilator,reviewer,auditor');
    Route::get('live/{sessionId}/frame', [LiveController::class, 'frame'])->name('live.frame')->middleware('role:system_admin,exam_admin,invigilator,reviewer,auditor');
    Route::get('live/{sessionId}/evidence/{filename}', [LiveController::class, 'evidencePreview'])->name('live.evidence')->middleware('role:system_admin,exam_admin,invigilator,reviewer,auditor');
    Route::get('settings', function () {
        return view('settings.index');
    })->name('settings.index');
    Route::get('help', [HelpController::class, 'index'])->name('help.index');
    Route::get('help/documentation', [HelpController::class, 'documentationIndex'])->name('help.documentation.index');
    Route::get('help/documentation/{slug}', [HelpController::class, 'documentationShow'])->name('help.documentation.show')->where('slug', '[a-z0-9\-]+');
    Route::get('metrics', function () {
        $metrics = ProcessingMetric::with(['analysisJob.session', 'analysisJob.videoAsset'])->paginate(10)->withQueryString();

        return view('metrics.index', compact('metrics'));
    })->name('metrics.index');
    Route::middleware('role:system_admin')->group(function () {
        Route::get('security', [SecurityController::class, 'index'])->name('security.index');
        Route::post('security/unblock-pair', [SecurityController::class, 'unblockPair'])->name('security.unblock-pair');
        Route::post('security/unblock-ip/{ip?}', [SecurityController::class, 'unblockIp'])->name('security.unblock-ip');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
