<?php

use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\EventEvidence;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\Role;
use App\Models\User;
use App\Models\VideoAsset;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::where('email', 'admin@example.com')->first();
    $this->examAdmin = User::where('email', 'examadmin@example.com')->first();
    $this->reviewer = User::where('email', 'reviewer@example.com')->first();
    $this->auditor = User::where('email', 'auditor@example.com')->first()
        ?? tap(User::factory()->create(), fn ($u) => $u->roles()->attach(Role::where('name', 'auditor')->firstOrFail()));
    $this->session = ExamSession::create(['name' => 'UxSession', 'status' => 'completed', 'created_by' => $this->admin->id]);
    $this->model = ModelVersion::create(['name' => 'yolo-ux.pt', 'version' => 'v1', 'weight_filename' => 'yolo-ux.pt', 'checksum_sha256' => str_repeat('b', 64), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']);
});

function sitemapMain(string $html): string
{
    $start = strpos($html, 'id="main-content"');
    $end = strpos($html, '</main>', (int) $start);

    return ($start === false || $end === false) ? $html : substr($html, (int) $start, $end - (int) $start);
}

test('help site map groups modules and highlights the current module', function () {
    $response = $this->actingAs($this->admin)->get(route('help.index'))->assertStatus(200);
    $main = sitemapMain($response->getContent());

    foreach (['System Site Map', 'Overview', 'Exam Management', 'Monitoring', 'Detection &amp; Review', 'Analytics', 'Administration', 'Support'] as $heading) {
        expect($main)->toContain($heading);
    }
    // help.index is in Support -> that group/entry is marked current.
    expect($main)->toContain('aria-current="page"')
        ->toContain('You are here')
        ->toContain('href="'.route('trash.index').'"')
        ->toContain('href="'.route('users.index').'"')
        ->toContain('href="'.route('audit-logs.index').'"')
        ->toContain('href="'.route('security.index').'"')
        ->toContain('href="'.route('incidents.index').'"');
    // Internal / parameterized routes are never listed as bare links.
    expect($main)->not->toContain('href="'.route('health.ai').'"');
});

test('help site map hides unauthorized links per role', function () {
    $reviewerMain = sitemapMain($this->actingAs($this->reviewer)->get(route('help.index'))->assertStatus(200)->getContent());
    expect($reviewerMain)->toContain('href="'.route('reports.index').'"')
        ->toContain('href="'.route('evidence.index').'"')
        ->not->toContain('href="'.route('trash.index').'"')
        ->not->toContain('href="'.route('users.index').'"')
        ->not->toContain('href="'.route('audit-logs.index').'"')
        ->not->toContain('href="'.route('security.index').'"');

    $auditorMain = sitemapMain($this->actingAs($this->auditor)->get(route('help.index'))->assertStatus(200)->getContent());
    expect($auditorMain)->toContain('href="'.route('audit-logs.index').'"')
        ->not->toContain('href="'.route('trash.index').'"');

    $nobody = User::factory()->create();
    $nobodyMain = sitemapMain($this->actingAs($nobody)->get(route('help.index'))->assertStatus(200)->getContent());
    foreach (['video-assets.index', 'analysis-jobs.index', 'evidence.index', 'live.index', 'reports.index', 'trash.index', 'users.index', 'audit-logs.index'] as $name) {
        expect(Route::has($name))->toBeTrue();
        expect($nobodyMain)->not->toContain('href="'.route($name).'"');
    }
});

test('help includes glossary and role shortcuts without fake links', function () {
    $main = sitemapMain($this->actingAs($this->reviewer)->get(route('help.index'))->assertStatus(200)->getContent());

    expect($main)->toContain('Glossary')
        ->toContain('Remote Job ID')
        ->toContain('Correlation ID')
        ->toContain('Evidence Quality')
        ->toContain('Your Role Shortcuts')
        ->toContain('Reviewer');
});

test('sidebar hides unauthorized modules but shows review center to authorized reviewers', function () {
    $reviewerHtml = $this->actingAs($this->reviewer)->get(route('dashboard'))->assertStatus(200)->getContent();
    expect($reviewerHtml)->toContain('href="'.route('reviews.index').'"')
        ->toContain('href="'.route('evidence.index').'"')
        ->not->toContain('href="'.route('trash.index').'"')
        ->not->toContain('href="'.route('audit-logs.index').'"')
        ->not->toContain('href="'.route('users.index').'"');

    $adminHtml = $this->actingAs($this->admin)->get(route('dashboard'))->assertStatus(200)->getContent();
    expect($adminHtml)->toContain('href="'.route('trash.index').'"')
        ->toContain('href="'.route('audit-logs.index').'"')
        ->toContain('aria-current="page"');
});

test('responsive markup primitives are present on dashboard help and trash', function () {
    foreach (['dashboard', 'help.index', 'trash.index'] as $name) {
        $html = $this->actingAs($this->admin)->get(route($name))->assertStatus(200)->getContent();
        expect($html)->toContain('name="viewport"')
            ->toContain('width=device-width')
            ->toContain('Skip to content')
            ->toContain('table-responsive');
    }
});

test('trash classifies missing file and parent-first restore blockers', function () {
    Storage::fake('local');
    $video = VideoAsset::create(['exam_session_id' => $this->session->id, 'original_filename' => 'gone.mp4', 'stored_filename' => 'gone-stored.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 1, 'validation_status' => 'valid', 'uploaded_by' => $this->admin->id]);
    $video->delete();

    $job = AnalysisJob::create(['exam_session_id' => $this->session->id, 'source_type' => 'recorded_video', 'model_version_id' => $this->model->id, 'status' => 'completed', 'config' => [], 'created_by' => $this->admin->id]);
    $event = DetectionEvent::create(['exam_session_id' => $this->session->id, 'analysis_job_id' => $job->id, 'model_version_id' => $this->model->id, 'source_type' => 'recorded_video', 'temporary_track_id' => 1, 'event_type' => 'B1', 'event_status' => 'active', 'review_status' => 'pending']);
    $evidence = EventEvidence::create(['detection_event_id' => $event->id, 'file_path' => 'evidence/x.jpg', 'file_type' => 'snapshot', 'frame_number' => 1]);
    $evidence->delete();
    $event->delete();
    $job->delete();

    $response = $this->actingAs($this->admin)->get(route('trash.index'))->assertStatus(200);
    $items = collect($response->viewData('items')->items());

    $videoRow = $items->where('type', 'VideoAsset')->firstWhere('id', $video->id);
    expect($videoRow['restore_category'])->toBe('missing_file')
        ->and($videoRow['restore_category_label'])->toBe('Missing physical file')
        ->and($videoRow['permanent_category'])->toBe('retention_restricted');

    $evidenceRow = $items->where('type', 'EventEvidence')->firstWhere('id', $evidence->id);
    expect($evidenceRow['restore_category'])->toBe('parent_deleted')
        ->and($evidenceRow['restore_category_label'])->toBe('Restore parent first');

    $response->assertSee('Missing physical file')->assertSee('Restore parent first');
});

test('permanent deletion is eligible only for truly unlinked leaf records', function () {
    // Unreferenced model version: eligible and deletable by system_admin.
    $freeModel = ModelVersion::create(['name' => 'free.pt', 'version' => 'v9', 'weight_filename' => 'free.pt', 'checksum_sha256' => str_repeat('c', 64), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']);
    $freeModel->delete();
    $this->actingAs($this->admin)->get(route('trash.index'))
        ->assertStatus(200)
        ->assertSee('Permanent delete: eligible');
    $this->actingAs($this->admin)->post(route('trash.force', $freeModel->id).'?type=ModelVersion')->assertSessionHas('success');
    expect(ModelVersion::withTrashed()->find($freeModel->id))->toBeNull();

    // Model version referenced by a (trashed) job stays blocked.
    $usedModel = ModelVersion::create(['name' => 'used.pt', 'version' => 'v9', 'weight_filename' => 'used.pt', 'checksum_sha256' => str_repeat('d', 64), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']);
    AnalysisJob::create(['exam_session_id' => $this->session->id, 'source_type' => 'recorded_video', 'model_version_id' => $usedModel->id, 'status' => 'completed', 'config' => [], 'created_by' => $this->admin->id])->delete();
    $usedModel->delete();
    $this->actingAs($this->admin)->post(route('trash.force', $usedModel->id).'?type=ModelVersion')->assertSessionHas('error');
    expect(ModelVersion::withTrashed()->find($usedModel->id))->not->toBeNull();

    // Unlinked user: eligible. User who created a session: blocked (cascade FK).
    $freeUser = User::factory()->create();
    $freeUser->delete();
    $this->actingAs($this->admin)->post(route('trash.force', $freeUser->id).'?type=User')->assertSessionHas('success');
    expect(User::withTrashed()->find($freeUser->id))->toBeNull();

    $linkedUser = User::factory()->create();
    ExamSession::create(['name' => 'LinkedSession', 'status' => 'pending', 'created_by' => $linkedUser->id]);
    $linkedUser->delete();
    $this->actingAs($this->admin)->post(route('trash.force', $linkedUser->id).'?type=User')->assertSessionHas('error');
    expect(User::withTrashed()->find($linkedUser->id))->not->toBeNull();
});

test('detection event without evidence reviews or incident group is a leaf; with evidence stays blocked', function () {
    $job = AnalysisJob::create(['exam_session_id' => $this->session->id, 'source_type' => 'recorded_video', 'model_version_id' => $this->model->id, 'status' => 'completed', 'config' => [], 'created_by' => $this->admin->id]);
    $leaf = DetectionEvent::create(['exam_session_id' => $this->session->id, 'analysis_job_id' => $job->id, 'model_version_id' => $this->model->id, 'source_type' => 'recorded_video', 'temporary_track_id' => 2, 'event_type' => 'B2', 'event_status' => 'active', 'review_status' => 'pending']);
    $leaf->delete();
    $this->actingAs($this->admin)->post(route('trash.force', $leaf->id).'?type=DetectionEvent')->assertSessionHas('success');
    expect(DetectionEvent::withTrashed()->find($leaf->id))->toBeNull();

    $withEvidence = DetectionEvent::create(['exam_session_id' => $this->session->id, 'analysis_job_id' => $job->id, 'model_version_id' => $this->model->id, 'source_type' => 'recorded_video', 'temporary_track_id' => 3, 'event_type' => 'B2', 'event_status' => 'active', 'review_status' => 'pending']);
    EventEvidence::create(['detection_event_id' => $withEvidence->id, 'file_path' => 'evidence/y.jpg', 'file_type' => 'snapshot', 'frame_number' => 1]);
    $withEvidence->delete();
    $this->actingAs($this->admin)->post(route('trash.force', $withEvidence->id).'?type=DetectionEvent')->assertSessionHas('error');
    expect(DetectionEvent::withTrashed()->find($withEvidence->id))->not->toBeNull();
});
