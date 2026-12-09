<?php

use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\ExamRoom;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\User;
use App\Models\VideoAsset;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::whereHas('roles', fn ($q) => $q->where('name', 'system_admin'))->first()
        ?? User::factory()->create();
});

function playbackFixtures($admin): array
{
    $room = ExamRoom::create(['name' => 'PR'.uniqid(), 'building' => 'B']);
    $session = ExamSession::create(['name' => 'PS'.uniqid(), 'status' => 'pending', 'created_by' => $admin->id]);
    $model = ModelVersion::create([
        'name' => 'yolo11n.pt', 'version' => 'pv'.uniqid(), 'weight_filename' => 'yolo11n.pt',
        'checksum_sha256' => hash('sha256', uniqid()), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0',
    ]);
    $makeAsset = function (string $name) use ($session, $admin) {
        return VideoAsset::create([
            'exam_session_id' => $session->id, 'original_filename' => $name,
            'stored_filename' => uniqid().'.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 100,
            'validation_status' => 'valid', 'uploaded_by' => $admin->id,
        ]);
    };
    $makeJob = function ($asset, string $status = 'completed', $completedAt = null) use ($session, $model, $admin) {
        return AnalysisJob::create([
            'exam_session_id' => $session->id, 'source_type' => 'recorded_video', 'video_asset_id' => $asset->id,
            'model_version_id' => $model->id, 'status' => $status, 'config' => [],
            'created_by' => $admin->id, 'completed_at' => $completedAt,
        ]);
    };

    return [$session, $model, $makeAsset, $makeJob];
}

function playbackEvent($job, $session, $model, string $type, int $track, float $start, float $end): DetectionEvent
{
    return DetectionEvent::create([
        'exam_session_id' => $session->id, 'analysis_job_id' => $job->id, 'model_version_id' => $model->id,
        'source_type' => 'recorded_video', 'temporary_track_id' => $track, 'event_type' => $type,
        'event_status' => 'active', 'started_at_seconds' => $start, 'ended_at_seconds' => $end,
        'evidence_available' => false, 'review_status' => 'pending',
    ]);
}

test('playback loads for authorized user with correct asset and events', function () {
    [$session, $model, $makeAsset, $makeJob] = playbackFixtures($this->admin);
    $asset = $makeAsset('student-exam.mp4');
    $job = $makeJob($asset, 'completed', now());
    $event = playbackEvent($job, $session, $model, 'B1', 7, 1.5, 4.0);
    $event->update(['review_status' => 'confirmed_suspicious']);

    $response = $this->actingAs($this->admin)->get(route('playback.show', $asset));

    $response->assertOk();
    expect($response->viewData('videoAsset')->id)->toBe($asset->id)
        ->and($response->viewData('selectedJob')->id)->toBe($job->id);
    $events = collect($response->viewData('events'));
    expect($events)->toHaveCount(1)
        ->and($events->first()->id)->toBe($event->id)
        ->and((int) $events->first()->temporary_track_id)->toBe(7)
        ->and((float) $events->first()->started_at_seconds)->toBe(1.5)
        ->and($events->first()->review_status)->toBe('confirmed_suspicious');
});

test('playback defaults to latest completed job and never mixes jobs', function () {
    [$session, $model, $makeAsset, $makeJob] = playbackFixtures($this->admin);
    $asset = $makeAsset('multi.mp4');
    $old = $makeJob($asset, 'completed', now()->subHour());
    $new = $makeJob($asset, 'completed', now());
    $failedNewer = $makeJob($asset, 'failed', now()->addHour());
    $oldEvent = playbackEvent($old, $session, $model, 'B1', 1, 0, 3);
    $newEvent = playbackEvent($new, $session, $model, 'B2', 2, 2, 5);
    $failedEvent = playbackEvent($failedNewer, $session, $model, 'B3', 3, 1, 2);

    $response = $this->actingAs($this->admin)->get(route('playback.show', $asset));
    $response->assertOk();
    expect($response->viewData('selectedJob')->id)->toBe($new->id);
    $ids = collect($response->viewData('events'))->pluck('id')->all();
    expect($ids)->toBe([$newEvent->id])
        ->not->toContain($oldEvent->id)
        ->not->toContain($failedEvent->id);

    $explicit = $this->actingAs($this->admin)->get(route('playback.show', [$asset, 'job_id' => $old->id]));
    $explicit->assertOk();
    expect($explicit->viewData('selectedJob')->id)->toBe($old->id)
        ->and(collect($explicit->viewData('events'))->pluck('id')->all())->toBe([$oldEvent->id]);
});

test('playback ignores a job_id belonging to a different video', function () {
    [$session, $model, $makeAsset, $makeJob] = playbackFixtures($this->admin);
    $asset = $makeAsset('mine.mp4');
    $otherAsset = $makeAsset('other.mp4');
    $job = $makeJob($asset, 'completed', now());
    $otherJob = $makeJob($otherAsset, 'completed', now()->addHour());
    $event = playbackEvent($job, $session, $model, 'B1', 1, 0, 3);
    $foreignEvent = playbackEvent($otherJob, $session, $model, 'B2', 9, 0, 3);

    $response = $this->actingAs($this->admin)->get(route('playback.show', [$asset, 'job_id' => $otherJob->id]));

    $response->assertOk();
    expect($response->viewData('selectedJob')->id)->toBe($job->id)
        ->and(collect($response->viewData('events'))->pluck('id')->all())->toBe([$event->id])
        ->not->toContain($foreignEvent->id);
});

test('playback handles a completed job with no events', function () {
    [$session, $model, $makeAsset, $makeJob] = playbackFixtures($this->admin);
    $asset = $makeAsset('empty.mp4');
    $job = $makeJob($asset, 'completed', now());

    $response = $this->actingAs($this->admin)->get(route('playback.show', $asset));

    $response->assertOk();
    expect($response->viewData('selectedJob')->id)->toBe($job->id)
        ->and($response->viewData('events'))->toHaveCount(0);
});

test('playback handles a video with no analysis jobs', function () {
    [$session, $model, $makeAsset, $makeJob] = playbackFixtures($this->admin);
    $asset = $makeAsset('no-jobs.mp4');

    $response = $this->actingAs($this->admin)->get(route('playback.show', $asset));

    $response->assertOk();
    expect($response->viewData('selectedJob'))->toBeNull()
        ->and($response->viewData('events'))->toHaveCount(0);
});

test('playback returns 404 for a missing video', function () {
    $this->actingAs($this->admin)->get(route('playback.show', 999999))->assertNotFound();
});

test('playback requires authentication and an authorized role', function () {
    [$session, $model, $makeAsset, $makeJob] = playbackFixtures($this->admin);
    $asset = $makeAsset('guarded.mp4');
    $makeJob($asset, 'completed', now());

    $this->get(route('playback.show', $asset))->assertRedirect('/login');

    $noRoleUser = User::factory()->create();
    $this->actingAs($noRoleUser)->get(route('playback.show', $asset))->assertForbidden();
});
