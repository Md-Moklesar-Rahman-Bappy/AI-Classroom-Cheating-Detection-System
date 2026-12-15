<?php

use App\Models\AnalysisJob;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::where('email', 'admin@example.com')->first();
    $this->examSession = ExamSession::create(['name' => 'PreviewSizeSession', 'status' => 'pending', 'created_by' => $this->admin->id]);
    $this->modelVersion = ModelVersion::create(['name' => 'yolo-size.pt', 'version' => 'vs1', 'weight_filename' => 'yolo-size.pt', 'checksum_sha256' => str_repeat('f', 64), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']);
    $this->job = AnalysisJob::create([
        'exam_session_id' => $this->examSession->id,
        'source_type' => 'live_stream',
        'model_version_id' => $this->modelVersion->id,
        'status' => 'processing',
        'remote_status' => 'monitoring',
        'remote_job_id' => (string) Str::uuid(),
        'correlation_id' => (string) Str::uuid(),
        'config' => ['source_type' => 'webcam', 'identifier' => '0', 'preview_profile' => 'medium'],
        'progress_percent' => 0,
        'started_at' => now()->subMinutes(2),
        'created_by' => $this->admin->id,
    ]);
});

function previewSizePage($test)
{
    return $test->actingAs($test->admin)->get(route('live.show', $test->job->remote_job_id));
}

function jsFunctionSegment(string $html, string $startMarker, string $endMarker): string
{
    $start = strpos($html, $startMarker);
    expect($start)->not->toBeFalse("Missing JS marker: {$startMarker}");
    $end = strpos($html, $endMarker, $start + strlen($startMarker));
    expect($end)->not->toBeFalse("Missing JS end marker: {$endMarker}");

    return substr($html, $start, $end - $start);
}

test('small medium large and fullscreen preview size options are rendered with medium default', function () {
    previewSizePage($this)
        ->assertStatus(200)
        ->assertSee('Preview Size')
        ->assertSee('id="previewSizeSelect"', false)
        ->assertSee('<option value="small">Small</option>', false)
        ->assertSee('<option value="medium" selected>Medium</option>', false)
        ->assertSee('<option value="large">Large</option>', false)
        ->assertSee('<option value="fullscreen">Fullscreen</option>', false)
        ->assertSee('id="previewContainer"', false)
        ->assertSee('data-preview-size="medium"', false)
        ->assertSee('preview-size-medium', false)
        ->assertSee('id="livePreviewSize"', false)
        ->assertSee('id="previewFullscreenBtn"', false)
        ->assertSee('Enter Fullscreen', false);
});

test('fullscreen entry exit controls and browser API are present', function () {
    $html = previewSizePage($this)->assertStatus(200)->getContent();

    expect($html)
        ->toContain('id="previewFullscreenBtnText"')
        ->toContain('Enter Fullscreen')
        ->toContain('Exit Fullscreen')
        ->toContain('requestFullscreen')
        ->toContain('exitFullscreen')
        ->toContain('fullscreenchange')
        ->toContain('webkitfullscreenchange')
        ->toContain('webkitRequestFullscreen')
        ->toContain('fullscreenElement')
        ->toContain('togglePreviewFullscreen')
        ->toContain('enterPreviewFullscreen')
        ->toContain('exitPreviewFullscreen')
        ->toContain('syncPreviewFullscreenState');
});

test('escape key exits fullscreen and state resynchronizes', function () {
    $html = previewSizePage($this)->assertStatus(200)->getContent();

    expect($html)
        ->toContain("e.key==='Escape'")
        ->toContain('isPreviewFullscreen()')
        ->toContain('document.addEventListener(\'fullscreenchange\',syncPreviewFullscreenState)');
});

test('aspect ratio is preserved with object-fit contain and never stretched', function () {
    $html = previewSizePage($this)->assertStatus(200)->getContent();

    expect($html)
        ->toContain('object-fit:contain')
        ->toContain('#previewImg{width:100%;height:100%;max-width:100%;max-height:100%;object-fit:contain}')
        ->toContain('width:100%;height:100%');
});

test('responsive layout defines small medium large stage heights without horizontal overflow', function () {
    $html = previewSizePage($this)->assertStatus(200)->getContent();

    expect($html)
        ->toContain('.preview-size-small .preview-stage{height:200px}')
        ->toContain('.preview-size-medium .preview-stage{height:360px}')
        ->toContain('.preview-size-large .preview-stage{height:min(75vh,680px)}')
        ->toContain('#previewContainer{max-width:100%;min-width:0}')
        ->toContain('#previewContainer .preview-stage{width:100%;max-width:100%')
        ->toContain('@media(max-width:767.98px)')
        ->toContain('@media(max-width:575.98px)')
        ->toContain('#previewContainer:fullscreen .preview-stage{height:auto!important;flex:1 1 auto;min-height:0}');
});

test('preview quality selector is preserved as an independent control', function () {
    previewSizePage($this)
        ->assertStatus(200)
        ->assertSee('Preview Quality')
        ->assertSee('id="previewQualitySelect"', false)
        ->assertSee('Low — 320×180')
        ->assertSee('Medium — 480×360')
        ->assertSee('High — 640×480')
        ->assertSee('id="previewSizeSelect"', false)
        ->assertSee('id="previewResolutionIndicator"', false)
        ->assertSee('id="previewConnectionStatus"', false)
        ->assertSee('id="previewSizeIndicator"', false);
});

test('quality switching behavior is preserved', function () {
    $html = previewSizePage($this)->assertStatus(200)->getContent();

    expect($html)
        ->toContain('onPreviewQualityChange')
        ->toContain('preview-quality')
        ->toContain('Switching Quality')
        ->toContain('preview_profile')
        ->toContain('restartMjpeg(Date.now())');
});

test('preview size change is isolated from MJPEG session and AI processing', function () {
    $html = previewSizePage($this)->assertStatus(200)->getContent();

    $setter = jsFunctionSegment($html, 'function setPreviewSize(', 'function onPreviewSizeChange(');
    $handler = jsFunctionSegment($html, 'function onPreviewSizeChange(', 'function enterPreviewFullscreen(');

    foreach ([$setter, $handler] as $segment) {
        expect($segment)
            ->not->toContain('restartMjpeg')
            ->not->toContain('.src')
            ->not->toContain('fetch(')
            ->not->toContain('preview-quality')
            ->not->toContain('location.reload')
            ->not->toContain('XMLHttpRequest');
    }

    expect($handler)
        ->toContain('setPreviewSize(size)')
        ->toContain('enterPreviewFullscreen()');
    expect($html)
        ->toContain('data-preview-url=')
        ->toContain('id="previewImg"');
});

test('size preference persists client-side without a server round trip', function () {
    $html = previewSizePage($this)->assertStatus(200)->getContent();

    expect($html)
        ->toContain("localStorage.setItem('livePreviewSize',size)")
        ->toContain("localStorage.getItem('livePreviewSize')");
});

test('unsupported fullscreen falls back gracefully to expanded preview', function () {
    $html = previewSizePage($this)->assertStatus(200)->getContent();

    expect($html)
        ->toContain('fallbackFullscreenUnavailable')
        ->toContain('Fullscreen unavailable — expanded preview shown')
        ->toContain('fullscreenerror')
        ->toContain("setPreviewSize('large')");
});

test('stop monitoring remains available and exits fullscreen when monitoring stops', function () {
    $html = previewSizePage($this)->assertStatus(200)->getContent();

    expect($html)->toContain(route('live.stop', $this->job->remote_job_id));
    expect($html)->toMatch("/monitoring_stopped.*isPreviewFullscreen\(\)\)exitPreviewFullscreen/s");
});

test('browser reconnect and preview status states are preserved', function () {
    $html = previewSizePage($this)->assertStatus(200)->getContent();

    expect($html)
        ->toContain('onPreviewImgError')
        ->toContain('restartMjpeg')
        ->toContain('Preview: Receiving Frames')
        ->toContain('Preview: Preview Unavailable')
        ->toContain('Preview: Loading…')
        ->toContain('Loading…')
        ->toContain('id="previewLoadingIndicator"')
        ->toContain('onPreviewImgLoad');
});

test('unauthorized user cannot open live preview size page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('live.show', $this->job->remote_job_id))
        ->assertStatus(403);
});
