<?php

use App\Models\AnalysisJob;
use App\Models\AuditLog;
use App\Models\DetectionEvent;
use App\Models\EventEvidence;
use App\Models\ExamRoom;
use App\Models\ExamSession;
use App\Models\IncidentGroup;
use App\Models\ModelVersion;
use App\Models\ReviewDecision;
use App\Models\User;
use App\Models\VideoAsset;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
    $this->examAdmin = User::where('email', 'examadmin@example.com')->firstOrFail();
    $this->reviewer = User::where('email', 'reviewer@example.com')->firstOrFail();
    $this->invigilator = User::where('email', 'invigilator@example.com')->firstOrFail();
    $this->auditor = User::where('email', 'auditor@example.com')->firstOrFail();
});

function rcFixtures($admin): array
{
    $room = ExamRoom::create(['name' => 'RC'.uniqid(), 'building' => 'B']);
    $session = ExamSession::create(['name' => 'RC'.uniqid(), 'status' => 'completed', 'created_by' => $admin->id]);
    $model = ModelVersion::create([
        'name' => 'yolo-rc.pt', 'version' => 'v'.uniqid(), 'weight_filename' => 'yolo-rc.pt',
        'checksum_sha256' => hash('sha256', uniqid()), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0',
    ]);
    Storage::disk('local')->put('video_assets/rc-fixture.mp4', 'fake');
    $asset = VideoAsset::create([
        'exam_session_id' => $session->id, 'original_filename' => 'rc.mp4',
        'stored_filename' => 'rc-fixture.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 100,
        'validation_status' => 'valid', 'uploaded_by' => $admin->id,
    ]);
    $job = AnalysisJob::create([
        'exam_session_id' => $session->id, 'source_type' => 'recorded_video', 'video_asset_id' => $asset->id,
        'model_version_id' => $model->id, 'status' => 'completed', 'config' => [], 'created_by' => $admin->id,
    ]);

    return [$room, $session, $model, $asset, $job];
}

function rcIncident($session, $job, string $type, string $priority, string $status, int $track = 7): IncidentGroup
{
    return IncidentGroup::create([
        'exam_session_id' => $session->id, 'analysis_job_id' => $job->id, 'event_type' => $type,
        'temporary_track_id' => $type === 'D3' ? null : $track,
        'grouping_key' => hash('sha256', uniqid('', true)),
        'grouping_config_version' => IncidentGroup::CONFIG_VERSION,
        'started_at_frame' => 10, 'ended_at_frame' => 40, 'started_at_seconds' => 1.0, 'ended_at_seconds' => 4.0,
        'raw_event_count' => 0, 'evidence_quality' => 'high', 'review_priority' => $priority,
        'priority_reasons' => [], 'review_status' => $status,
    ]);
}

function rcEvent($session, $job, $model, string $type, int $track = 7, string $reviewStatus = 'pending', bool $withEvidence = false): DetectionEvent
{
    $event = DetectionEvent::create([
        'exam_session_id' => $session->id, 'analysis_job_id' => $job->id, 'model_version_id' => $model->id,
        'source_type' => 'recorded_video', 'temporary_track_id' => $track, 'event_type' => $type,
        'event_status' => 'active', 'started_at_frame' => 10, 'ended_at_frame' => 40,
        'started_at_seconds' => 1.0, 'ended_at_seconds' => 4.0, 'confidence' => 0.9,
        'evidence_available' => $withEvidence, 'review_status' => $reviewStatus,
    ]);
    if ($withEvidence) {
        EventEvidence::create([
            'detection_event_id' => $event->id, 'file_path' => 'evidence/rc.jpg', 'file_type' => 'snapshot',
            'frame_number' => 10, 'captured_at_seconds' => 1.0, 'width' => 640, 'height' => 360,
            'checksum_sha256' => hash('sha256', 'rc'.$event->id),
        ]);
    }

    return $event;
}

function rcLinkEvent(DetectionEvent $event, IncidentGroup $incident): DetectionEvent
{
    $event->update(['incident_group_id' => $incident->id]);
    $incident->increment('raw_event_count');

    return $event->fresh();
}

function rcIncidentIds($response): array
{
    return collect($response->viewData('incidents')->items())->pluck('id')->all();
}

test('review center loads with all six tabs', function () {
    $response = $this->actingAs($this->reviewer)->get(route('reviews.index'));

    $response->assertOk();
    foreach (['Review Center', 'Smart Review Queue', 'Pending Reviews', 'Reviewed Incidents', 'Needs Further Review', 'Review History', 'All Incidents'] as $label) {
        $response->assertSee($label);
    }
});

test('smart review queue is the default and shows pending high and medium only', function () {
    [, $session, $model, $asset, $job] = rcFixtures($this->admin);
    $high = rcIncident($session, $job, 'B1', 'high', 'pending');
    rcIncident($session, $job, 'D3', 'low', 'pending');
    rcIncident($session, $job, 'B2', 'high', 'reviewed');

    $response = $this->actingAs($this->reviewer)->get(route('reviews.index'));

    $response->assertOk();
    expect($response->viewData('tab'))->toBe('smart')
        ->and(rcIncidentIds($response))->toContain($high->id);
    $types = collect($response->viewData('incidents')->items())->pluck('event_type')->all();
    expect($types)->toContain('B1')->not->toContain('D3');
});

test('pending reviews tab filters to pending incidents only', function () {
    [, $session, $model, $asset, $job] = rcFixtures($this->admin);
    $pending = rcIncident($session, $job, 'B1', 'high', 'pending');
    $reviewed = rcIncident($session, $job, 'B2', 'high', 'reviewed');

    $ids = rcIncidentIds($this->actingAs($this->reviewer)->get(route('reviews.index', ['tab' => 'pending'])));

    expect($ids)->toContain($pending->id)->not->toContain($reviewed->id);
});

test('reviewed incidents tab filters to reviewed incidents only', function () {
    [, $session, $model, $asset, $job] = rcFixtures($this->admin);
    $pending = rcIncident($session, $job, 'B1', 'high', 'pending');
    $reviewed = rcIncident($session, $job, 'B2', 'high', 'reviewed');

    $ids = rcIncidentIds($this->actingAs($this->reviewer)->get(route('reviews.index', ['tab' => 'reviewed'])));

    expect($ids)->toContain($reviewed->id)->not->toContain($pending->id);
});

test('needs further review tab shows incidents with a needs-further-review event', function () {
    [, $session, $model, $asset, $job] = rcFixtures($this->admin);
    $flagged = rcIncident($session, $job, 'B1', 'high', 'partially_reviewed');
    $plain = rcIncident($session, $job, 'B2', 'high', 'pending');
    rcLinkEvent(rcEvent($session, $job, $model, 'B1', 7, 'needs_further_review'), $flagged);
    rcLinkEvent(rcEvent($session, $job, $model, 'B2', 8), $plain);

    $ids = rcIncidentIds($this->actingAs($this->reviewer)->get(route('reviews.index', ['tab' => 'needs_review'])));

    expect($ids)->toContain($flagged->id)->not->toContain($plain->id);
});

test('all incidents tab includes low priority and diagnostic incidents', function () {
    [, $session, $model, $asset, $job] = rcFixtures($this->admin);
    $low = rcIncident($session, $job, 'D3', 'low', 'pending');
    $diag = rcIncident($session, $job, 'S3', 'low', 'pending');

    $ids = rcIncidentIds($this->actingAs($this->reviewer)->get(route('reviews.index', ['tab' => 'all'])));

    expect($ids)->toContain($low->id)->toContain($diag->id);
});

test('existing incident routes remain valid for backward compatibility', function () {
    [, $session, $model, $asset, $job] = rcFixtures($this->admin);
    $incident = rcIncident($session, $job, 'B1', 'high', 'pending');

    expect(Route::has('incidents.index'))->toBeTrue()
        ->and(Route::has('incidents.show'))->toBeTrue()
        ->and(Route::has('reviews.index'))->toBeTrue();

    $this->actingAs($this->reviewer)->get(route('incidents.index'))->assertOk();
    $this->actingAs($this->reviewer)->get(route('incidents.show', $incident))->assertOk()->assertSee('Human Review');
});

test('review actions preserve existing decisions and sync incident status', function () {
    [, $session, $model, $asset, $job] = rcFixtures($this->admin);
    $incident = rcIncident($session, $job, 'B1', 'high', 'pending');
    $event = rcLinkEvent(rcEvent($session, $job, $model, 'B1'), $incident);
    ReviewDecision::create([
        'detection_event_id' => $event->id, 'exam_session_id' => $session->id,
        'reviewed_by' => $this->examAdmin->id, 'decision' => 'needs_further_review', 'note' => 'original note',
    ]);

    $this->actingAs($this->reviewer)->post(route('detection-events.review', $event), [
        'decision' => 'dismissed_normal', 'note' => 'second look normal', 'from_review_center' => '1', 'tab' => 'smart',
    ])->assertRedirect(route('reviews.index', ['tab' => 'smart']));

    expect(ReviewDecision::where('detection_event_id', $event->id)->count())->toBe(2)
        ->and(ReviewDecision::where('note', 'original note')->exists())->toBeTrue()
        ->and($event->fresh()->review_status)->toBe('dismissed_normal')
        ->and($incident->fresh()->review_status)->toBe('reviewed');

    $this->actingAs($this->auditor)->get(route('reviews.index', ['tab' => 'history']))
        ->assertOk()->assertSee('original note')->assertSee('second look normal');
});

test('unauthorized roles are denied review actions but may view read-only', function () {
    [, $session, $model, $asset, $job] = rcFixtures($this->admin);
    $incident = rcIncident($session, $job, 'B1', 'high', 'pending');
    $event = rcLinkEvent(rcEvent($session, $job, $model, 'B1'), $incident);

    $this->actingAs($this->auditor)->post(route('detection-events.review', $event), ['decision' => 'dismissed_normal'])->assertStatus(403);
    $this->actingAs($this->invigilator)->post(route('detection-events.review', $event), ['decision' => 'dismissed_normal'])->assertStatus(403);

    $this->actingAs($this->auditor)->get(route('reviews.index'))->assertOk();
    $this->actingAs($this->auditor)->get(route('incidents.show', $incident))->assertOk()->assertDontSee('Record decision');
    $this->actingAs($this->reviewer)->get(route('incidents.show', $incident))->assertOk()->assertSee('Record decision');

    expect(ReviewDecision::where('detection_event_id', $event->id)->exists())->toBeFalse();
});

test('view access covers all five authorized roles and denies role-less users', function () {
    foreach (['admin', 'examAdmin', 'reviewer', 'invigilator', 'auditor'] as $prop) {
        $this->actingAs($this->{$prop})->get(route('reviews.index'))->assertOk();
    }

    $nobody = User::factory()->create();
    $this->actingAs($nobody)->get(route('reviews.index'))->assertStatus(403);
});

test('review center requires authentication', function () {
    $this->get(route('reviews.index'))->assertRedirect('/login');
});

test('review actions are audited', function () {
    [, $session, $model, $asset, $job] = rcFixtures($this->admin);
    $incident = rcIncident($session, $job, 'D2', 'high', 'pending');
    $event = rcLinkEvent(rcEvent($session, $job, $model, 'D2'), $incident);

    $this->actingAs($this->reviewer)->post(route('detection-events.review', $event), [
        'decision' => 'confirmed_suspicious', 'note' => 'audited decision',
    ])->assertRedirect(route('detection-events.show', $event));

    expect(AuditLog::where('action', 'event_reviewed')
        ->where('target_type', 'detection_event')
        ->where('target_id', (string) $event->id)
        ->exists())->toBeTrue();
});

test('review center pagination works across incident tabs', function () {
    [, $session, $model, $asset, $job] = rcFixtures($this->admin);
    $ids = [];
    for ($i = 0; $i < 16; $i++) {
        $ids[] = rcIncident($session, $job, 'B1', 'high', 'pending', $i + 1)->id;
    }

    $page1 = $this->actingAs($this->reviewer)->get(route('reviews.index', ['tab' => 'all']));
    $page1->assertOk();
    expect($page1->viewData('incidents')->total())->toBeGreaterThanOrEqual(16)
        ->and(count(rcIncidentIds($page1)))->toBe(15);

    $page2 = $this->actingAs($this->reviewer)->get(route('reviews.index', ['tab' => 'all', 'page' => 2]));
    $page2->assertOk();
    expect(rcIncidentIds($page2))->toContain($ids[15]);
});

test('mobile layout primitives keep tabs and tables usable', function () {
    [, $session, $model, $asset, $job] = rcFixtures($this->admin);
    rcIncident($session, $job, 'B1', 'high', 'pending');

    $html = $this->actingAs($this->reviewer)->get(route('reviews.index'))->assertOk()->getContent();

    expect($html)->toContain('name="viewport"')
        ->toContain('width=device-width')
        ->toContain('id="reviewTabs"')
        ->toContain('role="tablist"')
        ->toContain('table-responsive')
        ->toContain('overflow-x:auto')
        ->toContain('aria-selected');
});
