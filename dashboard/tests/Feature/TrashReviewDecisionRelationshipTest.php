<?php

use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\EventEvidence;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\ReviewDecision;
use App\Models\User;
use App\Models\VideoAsset;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::where('email', 'admin@example.com')->first();
    $this->examAdmin = User::where('email', 'examadmin@example.com')->first();
    $this->reviewer = User::where('email', 'reviewer@example.com')->first();
    $this->session = ExamSession::create(['name' => 'TrashReviewSession', 'status' => 'completed', 'created_by' => $this->admin->id]);
    $this->model = ModelVersion::create(['name' => 'yolo-trash-review.pt', 'version' => 'v1', 'weight_filename' => 'yolo-trash-review.pt', 'checksum_sha256' => str_repeat('a', 64), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']);
});

function trashReviewJob($test, array $attrs = []): AnalysisJob
{
    return AnalysisJob::create(array_merge([
        'exam_session_id' => $test->session->id,
        'source_type' => 'recorded_video',
        'model_version_id' => $test->model->id,
        'status' => 'completed',
        'config' => [],
        'created_by' => $test->admin->id,
    ], $attrs));
}

function trashReviewEvent($test, AnalysisJob $job, string $type = 'B1'): DetectionEvent
{
    return DetectionEvent::create([
        'exam_session_id' => $test->session->id,
        'analysis_job_id' => $job->id,
        'model_version_id' => $test->model->id,
        'source_type' => 'recorded_video',
        'temporary_track_id' => 1,
        'event_type' => $type,
        'event_status' => 'active',
        'review_status' => 'pending',
    ]);
}

function trashReviewEvidence(DetectionEvent $event, string $path = 'evidence/trash-review.jpg'): EventEvidence
{
    return EventEvidence::create([
        'detection_event_id' => $event->id,
        'file_path' => $path,
        'file_type' => 'snapshot',
        'frame_number' => 1,
    ]);
}

function trashReviewDecision($test, DetectionEvent $event, string $note = 'human decision'): ReviewDecision
{
    return ReviewDecision::create([
        'detection_event_id' => $event->id,
        'exam_session_id' => $test->session->id,
        'reviewed_by' => $test->reviewer->id,
        'decision' => 'confirmed_suspicious',
        'note' => $note,
    ]);
}

test('ReviewDecision event relationship resolves through detection_event_id', function () {
    $job = trashReviewJob($this);
    $event = trashReviewEvent($this, $job);
    $decision = trashReviewDecision($this, $event);

    expect($decision->event)->not->toBeNull()
        ->and($decision->event->id)->toBe($event->id)
        ->and($decision->detectionEvent->id)->toBe($event->id)
        ->and($decision->session->id)->toBe($this->session->id)
        ->and($decision->examSession->id)->toBe($this->session->id)
        ->and($decision->reviewer->id)->toBe($this->reviewer->id)
        ->and($event->reviewDecisions)->toHaveCount(1);

    // The exact query shape that crashed TrashController (line 359).
    $event->delete();
    $count = ReviewDecision::whereHas('event', fn ($q) => $q->withTrashed()->where('analysis_job_id', $job->id))->count();
    expect($count)->toBe(1);
});

test('trash index loads when a deleted AnalysisJob has linked reviews (original crash)', function () {
    $job = trashReviewJob($this);
    $event = trashReviewEvent($this, $job);
    trashReviewEvidence($event);
    trashReviewDecision($this, $event);
    $job->delete();

    $this->actingAs($this->admin)->get(route('trash.index'))->assertStatus(200)->assertSee('Job #'.$job->id);
});

test('linked review decisions count correctly on trashed AnalysisJob and DetectionEvent', function () {
    $job = trashReviewJob($this);
    $event = trashReviewEvent($this, $job);
    trashReviewEvidence($event);
    trashReviewDecision($this, $event, 'first');
    trashReviewDecision($this, $event, 'second');
    $job->delete();
    $event->delete();

    $response = $this->actingAs($this->admin)->get(route('trash.index'))->assertStatus(200);
    $items = collect($response->viewData('items')->items());

    $jobRow = $items->where('type', 'AnalysisJob')->firstWhere('id', $job->id);
    expect($jobRow['type'])->toBe('AnalysisJob')
        ->and($jobRow['linked'])->toContain('1 event(s)')
        ->and($jobRow['linked'])->toContain('1 evidence')
        ->and($jobRow['linked'])->toContain('2 review(s)')
        ->and($jobRow['permanent_blocker'])->not->toBeNull();

    $eventRow = $items->where('type', 'DetectionEvent')->firstWhere('id', $event->id);
    expect($eventRow['type'])->toBe('DetectionEvent')
        ->and($eventRow['linked'])->toContain('1 evidence')
        ->and($eventRow['linked'])->toContain('2 review(s)');
});

test('deleted DetectionEvent and EventEvidence display in Trash', function () {
    $job = trashReviewJob($this);
    $event = trashReviewEvent($this, $job);
    $evidence = trashReviewEvidence($event, 'evidence/deleted-evidence.jpg');
    $evidence->delete();
    $event->delete();

    $this->actingAs($this->admin)->get(route('trash.index', ['type' => 'DetectionEvent']))
        ->assertStatus(200)->assertSee('B1 #'.$event->id);

    $this->actingAs($this->admin)->get(route('trash.index', ['type' => 'EventEvidence']))
        ->assertStatus(200)->assertSee('deleted-evidence.jpg');
});

test('restore of a deleted event preserves review decisions', function () {
    $job = trashReviewJob($this);
    $event = trashReviewEvent($this, $job);
    $decision = trashReviewDecision($this, $event, 'keep me');
    $event->delete();

    // Soft-deleting the event must not destroy its review history.
    expect(ReviewDecision::where('detection_event_id', $event->id)->count())->toBe(1);

    $this->actingAs($this->admin)->post(route('trash.restore', $event->id).'?type=DetectionEvent')
        ->assertSessionHas('success');

    expect(DetectionEvent::find($event->id))->not->toBeNull()
        ->and(ReviewDecision::find($decision->id)->note)->toBe('keep me')
        ->and($decision->fresh()->event->id)->toBe($event->id);
});

test('permanent deletion respects dependencies and never destroys review history', function () {
    $job = trashReviewJob($this);
    $event = trashReviewEvent($this, $job);
    trashReviewEvidence($event);
    $decision = trashReviewDecision($this, $event);
    $event->delete();
    $job->delete();

    $this->actingAs($this->admin)->post(route('trash.force', $job->id).'?type=AnalysisJob')
        ->assertSessionHas('error');
    $this->actingAs($this->admin)->post(route('trash.force', $event->id).'?type=DetectionEvent')
        ->assertSessionHas('error');

    expect(AnalysisJob::withTrashed()->find($job->id))->not->toBeNull()
        ->and(DetectionEvent::withTrashed()->find($event->id))->not->toBeNull()
        ->and(ReviewDecision::find($decision->id))->not->toBeNull();
});

test('unauthorized Trash access stays denied with linked reviews present', function () {
    $job = trashReviewJob($this);
    $event = trashReviewEvent($this, $job);
    trashReviewDecision($this, $event);
    $job->delete();

    $this->actingAs($this->reviewer)->get(route('trash.index'))->assertStatus(403);
    $this->actingAs(User::factory()->create())->get(route('trash.index'))->assertStatus(403);
    $this->actingAs($this->examAdmin)->post(route('trash.force', $job->id).'?type=AnalysisJob')->assertStatus(403);
    $this->actingAs($this->examAdmin)->get(route('trash.index'))->assertStatus(200);
});

test('no missing Eloquent relationships used by Trash or human review', function () {
    $relations = [
        ReviewDecision::class => ['event', 'detectionEvent', 'session', 'examSession', 'reviewer'],
        EventEvidence::class => ['event'],
        DetectionEvent::class => ['reviewDecisions', 'job', 'analysisJob', 'session', 'modelVersion', 'evidences', 'evidence'],
        AnalysisJob::class => ['session', 'modelVersion', 'videoAsset', 'events'],
    ];

    foreach ($relations as $class => $methods) {
        foreach ($methods as $method) {
            expect(method_exists($class, $method))->toBeTrue("$class::$method() is missing");
            expect((new $class)->{$method}())->toBeInstanceOf(Relation::class);
        }
    }
});

test('trash filters work with deleted jobs and events', function () {
    $job = trashReviewJob($this);
    $event = trashReviewEvent($this, $job);
    trashReviewDecision($this, $event);
    $job->delete();
    $event->delete();

    $this->actingAs($this->admin)->get(route('trash.index', ['type' => 'AnalysisJob']))
        ->assertStatus(200)->assertSee('Job #'.$job->id);

    $this->actingAs($this->admin)->get(route('trash.index', ['type' => 'DetectionEvent', 'q' => 'B1']))
        ->assertStatus(200)->assertSee('B1 #'.$event->id);

    $this->actingAs($this->admin)->get(route('trash.index', ['type' => 'Bogus']))
        ->assertStatus(400);
});

test('missing physical video still blocks restore without affecting reviews', function () {
    Storage::fake('local');
    $video = VideoAsset::create([
        'exam_session_id' => $this->session->id,
        'original_filename' => 'trash-review-missing.mp4',
        'stored_filename' => 'missing-remote.mp4',
        'mime_type' => 'video/mp4',
        'size_bytes' => 1,
        'validation_status' => 'valid',
        'uploaded_by' => $this->admin->id,
    ]);
    $job = trashReviewJob($this, ['video_asset_id' => $video->id]);
    $event = trashReviewEvent($this, $job);
    $decision = trashReviewDecision($this, $event);
    $video->delete();
    $job->delete();

    $this->actingAs($this->admin)->get(route('trash.index'))->assertStatus(200);

    $this->actingAs($this->admin)->post(route('trash.restore', $video->id).'?type=VideoAsset')
        ->assertSessionHas('error');
    expect(VideoAsset::onlyTrashed()->find($video->id))->not->toBeNull()
        ->and(ReviewDecision::find($decision->id))->not->toBeNull();
});

test('existing AnalysisJob functionality is intact after the fix', function () {
    $job = trashReviewJob($this);
    $event = trashReviewEvent($this, $job);

    expect($job->events)->toHaveCount(1)
        ->and($job->session->id)->toBe($this->session->id)
        ->and($job->modelVersion->id)->toBe($this->model->id)
        ->and($event->analysisJob->id)->toBe($job->id)
        ->and($event->job->id)->toBe($job->id);
});

test('existing human review flow is preserved through trash and restore', function () {
    $job = trashReviewJob($this);
    $event = trashReviewEvent($this, $job);

    $this->actingAs($this->reviewer)->post(route('detection-events.review', $event), [
        'decision' => 'dismissed_normal',
        'note' => 'normal behaviour',
    ])->assertRedirect();

    expect($event->fresh()->review_status)->toBe('dismissed_normal');
    $decision = ReviewDecision::where('detection_event_id', $event->id)->sole();
    expect($decision->decision)->toBe('dismissed_normal')
        ->and($decision->event->id)->toBe($event->id);

    $event->delete();
    $this->actingAs($this->admin)->post(route('trash.restore', $event->id).'?type=DetectionEvent')
        ->assertSessionHas('success');

    expect($event->fresh()->review_status)->toBe('dismissed_normal')
        ->and(ReviewDecision::find($decision->id)->note)->toBe('normal behaviour');
});
