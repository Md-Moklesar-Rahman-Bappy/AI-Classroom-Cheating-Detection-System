<?php

use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\EventEvidence;
use App\Models\ExamRoom;
use App\Models\ExamSession;
use App\Models\IncidentGroup;
use App\Models\ModelVersion;
use App\Models\ReviewDecision;
use App\Models\User;
use App\Models\VideoAsset;
use App\Services\Incidents\EventGroupingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::whereHas('roles', fn ($q) => $q->where('name', 'system_admin'))->first()
        ?? User::factory()->create();
});

function incidentFixtures($admin): array
{
    $room = ExamRoom::create(['name' => 'R'.uniqid(), 'building' => 'B']);
    $session = ExamSession::create(['name' => 'S'.uniqid(), 'status' => 'pending', 'created_by' => $admin->id]);
    $model = ModelVersion::create([
        'name' => 'yolo11n.pt', 'version' => 'v'.uniqid(), 'weight_filename' => 'yolo11n.pt',
        'checksum_sha256' => hash('sha256', uniqid()), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0',
    ]);
    Storage::disk('local')->put('video_assets/fixture.mp4', 'fake');
    $asset = VideoAsset::create([
        'exam_session_id' => $session->id, 'original_filename' => 'video.mp4',
        'stored_filename' => 'fixture.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 100,
        'validation_status' => 'valid', 'uploaded_by' => $admin->id,
    ]);
    $job = AnalysisJob::create([
        'exam_session_id' => $session->id, 'source_type' => 'recorded_video', 'video_asset_id' => $asset->id,
        'model_version_id' => $model->id, 'status' => 'completed', 'config' => [], 'created_by' => $admin->id,
    ]);

    return [$session, $model, $asset, $job];
}

function makeEvent($job, $session, $model, string $type, int $track, float $start, float $end, float $conf = 0.9, bool $evidence = true): DetectionEvent
{
    $event = DetectionEvent::create([
        'exam_session_id' => $session->id, 'analysis_job_id' => $job->id, 'model_version_id' => $model->id,
        'source_type' => 'recorded_video', 'temporary_track_id' => $track, 'event_type' => $type,
        'event_status' => 'active', 'started_at_frame' => (int) ($start * 10), 'ended_at_frame' => (int) ($end * 10),
        'started_at_seconds' => $start, 'ended_at_seconds' => $end, 'confidence' => $conf,
        'evidence_available' => $evidence, 'review_status' => 'pending',
    ]);
    if ($evidence) {
        EventEvidence::create([
            'detection_event_id' => $event->id, 'file_path' => 'evidence/x.jpg', 'file_type' => 'snapshot',
            'frame_number' => (int) ($start * 10), 'captured_at_seconds' => $start,
            'width' => 640, 'height' => 360, 'checksum_sha256' => hash('sha256', 'ev'.$event->id),
        ]);
    }

    return $event;
}

test('grouping merges same type/track within window and keeps others separate', function () {
    [$session, $model, $asset, $job] = incidentFixtures($this->admin);
    makeEvent($job, $session, $model, 'B1', 7, 0, 3);
    makeEvent($job, $session, $model, 'B1', 7, 10, 13);
    makeEvent($job, $session, $model, 'B1', 8, 11, 14);
    makeEvent($job, $session, $model, 'B1', 7, 200, 203);
    makeEvent($job, $session, $model, 'D3', 7, 12, 13);
    makeEvent($job, $session, $model, 'S3', 7, 12, 13);
    makeEvent($job, $session, $model, 'B4', 7, 12, 15);

    $count = app(EventGroupingService::class)->groupJob($job);

    expect($count)->toBe(6);
    $b1Track7 = IncidentGroup::where('event_type', 'B1')->where('temporary_track_id', 7)->count();
    expect($b1Track7)->toBe(2);
    $first = IncidentGroup::where('event_type', 'B1')->where('temporary_track_id', 7)->orderBy('started_at_seconds')->first();
    expect($first->raw_event_count)->toBe(2)
        ->and($first->evidence_quality)->toBe('high')
        ->and($first->review_priority)->toBe('high')
        ->and($first->best_evidence_id)->not->toBeNull();
    expect(IncidentGroup::where('event_type', 'D3')->first()->review_priority)->toBe('low')
        ->and(IncidentGroup::where('event_type', 'S3')->first()->review_priority)->toBe('low')
        ->and(IncidentGroup::where('event_type', 'B4')->first()->review_priority)->toBe('medium');
    expect(DetectionEvent::whereNull('incident_group_id')->count())->toBe(0);
});

test('grouping is idempotent and preserves human decisions', function () {
    [$session, $model, $asset, $job] = incidentFixtures($this->admin);
    $e1 = makeEvent($job, $session, $model, 'B2', 3, 0, 3);
    makeEvent($job, $session, $model, 'B2', 3, 8, 11);
    $e1->update(['review_status' => 'dismissed_normal', 'reviewer_note' => 'keep me']);
    ReviewDecision::create([
        'detection_event_id' => $e1->id, 'exam_session_id' => $session->id,
        'reviewed_by' => $this->admin->id, 'decision' => 'dismissed_normal', 'note' => 'original',
    ]);

    app(EventGroupingService::class)->groupJob($job);
    $firstCount = IncidentGroup::count();
    app(EventGroupingService::class)->groupJob($job);

    expect(IncidentGroup::count())->toBe($firstCount)->toBe(1)
        ->and($e1->fresh()->review_status)->toBe('dismissed_normal')
        ->and($e1->fresh()->reviewer_note)->toBe('keep me')
        ->and(ReviewDecision::count())->toBe(1)
        ->and(IncidentGroup::first()->review_status)->toBe('partially_reviewed');
});

test('playback uses latest completed job and never mixes jobs', function () {
    [$session, $model, $asset, $job] = incidentFixtures($this->admin);
    $old = $job;
    $new = AnalysisJob::create([
        'exam_session_id' => $session->id, 'source_type' => 'recorded_video', 'video_asset_id' => $asset->id,
        'model_version_id' => $model->id, 'status' => 'completed', 'config' => [], 'created_by' => $this->admin->id,
        'completed_at' => now()->addMinute(),
    ]);
    $oldEvent = makeEvent($old, $session, $model, 'B1', 1, 0, 3);
    $newEvent = makeEvent($new, $session, $model, 'B2', 2, 0, 3);

    $response = $this->actingAs($this->admin)->get(route('playback.show', $asset));
    $response->assertOk();
    expect($response->viewData('selectedJob')->id)->toBe($new->id);
    $ids = collect($response->viewData('events'))->pluck('id')->all();
    expect($ids)->toContain($newEvent->id)->not->toContain($oldEvent->id);

    $explicit = $this->actingAs($this->admin)->get(route('playback.show', [$asset, 'job_id' => $old->id]));
    expect($explicit->viewData('selectedJob')->id)->toBe($old->id);
});

test('smart queue defaults to pending high and medium incidents', function () {
    [$session, $model, $asset, $job] = incidentFixtures($this->admin);
    makeEvent($job, $session, $model, 'B1', 7, 0, 3);
    makeEvent($job, $session, $model, 'D3', 7, 5, 6);
    app(EventGroupingService::class)->groupJob($job);

    $response = $this->actingAs($this->admin)->get(route('incidents.index'));
    $response->assertOk();
    $types = collect($response->viewData('incidents')->items())->pluck('event_type')->all();
    expect($types)->toContain('B1')->not->toContain('D3');

    $all = $this->actingAs($this->admin)->get(route('incidents.index', ['show_all' => 1]));
    $allTypes = collect($all->viewData('incidents')->items())->pluck('event_type')->all();
    expect($allTypes)->toContain('D3');
    expect($all->viewData('stats')['raw_events'])->toBe(2);
});

test('incidents require authentication', function () {
    $this->get(route('incidents.index'))->assertRedirect('/login');
});
