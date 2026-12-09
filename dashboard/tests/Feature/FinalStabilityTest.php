<?php

use App\Jobs\ProcessAnalysisJob;
use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\EventEvidence;
use App\Models\ExamRoom;
use App\Models\ExamSession;
use App\Models\IncidentGroup;
use App\Models\ModelVersion;
use App\Models\User;
use App\Models\VideoAsset;
use App\Services\AiServiceClient;
use App\Services\Incidents\EventGroupingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::whereHas('roles', fn ($q) => $q->where('name', 'system_admin'))->first()
        ?? User::factory()->create();
    Storage::fake('local');
});

function finalStabilityJob($admin, string $status = 'queued', ?string $remoteJobId = null): array
{
    $room = ExamRoom::create(['name' => 'FR'.uniqid(), 'capacity' => 30]);
    $session = ExamSession::create(['name' => 'FS-'.uniqid(), 'status' => 'pending', 'created_by' => $admin->id, 'exam_room_id' => $room->id]);
    $model = ModelVersion::firstOrCreate(['checksum_sha256' => str_repeat('d', 64)], ['name' => 'yolo11n.pt', 'version' => 'final1', 'weight_filename' => 'yolo11n.pt', 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']);
    $vid = VideoAsset::create(['exam_session_id' => $session->id, 'original_filename' => 'test.mp4', 'stored_filename' => 'test-'.uniqid().'.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 1000, 'checksum_sha256' => str_repeat('f', 64), 'validation_status' => 'valid', 'uploaded_by' => $admin->id]);
    Storage::disk('local')->put('video_assets/'.$vid->stored_filename, str_repeat('0', 1000));
    $job = AnalysisJob::create(['exam_session_id' => $session->id, 'source_type' => 'recorded_video', 'video_asset_id' => $vid->id, 'model_version_id' => $model->id, 'status' => $status, 'remote_job_id' => $remoteJobId, 'config' => [], 'created_by' => $admin->id, 'correlation_id' => 'corr-final']);
    $aiBase = base_path('../ai-service/evidence/job-final-stab');
    if (! is_dir($aiBase)) {
        mkdir($aiBase, 0777, true);
    }

    return [$session, $model, $vid, $job, $aiBase];
}

function finalStabilityPayload(string $aiBase): array
{
    $bbox = ['x_min' => 10, 'y_min' => 10, 'x_max' => 100, 'y_max' => 100];
    $evidenceMeta = [];
    foreach ([['ev-trig', 'trigger', 150, 15.0], ['ev-last', 'last_detected', 102, 10.2]] as [$evidenceId, $mode, $frame, $ts]) {
        $content = 'img-'.$evidenceId.'-'.uniqid();
        $fname = 'job_job-final-stab_frame_'.str_pad($frame, 6, '0', STR_PAD_LEFT).'_track_t3_B4_'.$evidenceId.'.jpg';
        file_put_contents($aiBase.'/'.$fname, $content);
        $evidenceMeta[] = [
            'evidence_id' => $evidenceId, 'event_id' => 'remote-ev-1', 'job_id' => 'job-final-stab',
            'frame_number' => $frame, 'timestamp_seconds' => $ts, 'track_id' => 3, 'event_code' => 'B4',
            'event_label' => 'Possible Seat Departure', 'bbox' => $bbox, 'bbox_format' => 'xyxy',
            'original_frame_size' => ['width' => 640, 'height' => 360],
            'rendered_frame_size' => ['width' => 640, 'height' => 360],
            'last_valid_detection_frame' => 102, 'absence_frames' => 48,
            'trigger_frame_number' => 150, 'last_detection_frame_number' => 102,
            'last_detection_bbox' => $bbox, 'render_mode' => $mode,
            'checksum_sha256' => hash('sha256', $content),
            'storage_path' => $aiBase.'/'.$fname, 'file_name' => $fname,
        ];
    }
    $event = [
        'event_id' => 'remote-ev-1', 'job_id' => 'job-final-stab', 'event_type' => 'Possible Seat Departure',
        'event_code' => 'B4', 'event_label' => 'Possible Seat Departure', 'event_category' => 'behavior',
        'track_id' => 3, 'frame_number' => 150, 'timestamp_seconds' => 15.0,
        'start_frame' => 102, 'end_frame' => 150, 'start_time' => 10.2, 'end_time' => 15.0,
        'trigger_frame_number' => 150, 'trigger_timestamp' => 15.0,
        'last_detection_frame_number' => 102, 'last_detection_timestamp' => 10.2,
        'last_detection_bbox' => $bbox, 'absence_processed_frames' => 16,
        'track_generation' => 2, 'bbox' => $bbox, 'confidence' => 0.9,
        'supporting_observations' => 48, 'missing_observations' => 16,
        'two_frame_evidence' => ['absence_processed_frames' => 16, 'absence_seconds' => 4.8, 'absence_source_frames' => [103, 104]],
    ];

    return [$event, $evidenceMeta];
}

it('preserves multiple evidence items per event and event duration', function () {
    [$session, $model, $vid, $job, $aiBase] = finalStabilityJob($this->admin);
    [$event, $evidenceMeta] = finalStabilityPayload($aiBase);
    $this->mock(AiServiceClient::class, function ($mock) use ($event, $evidenceMeta) {
        $mock->shouldReceive('createRecordedJob')->andReturn(['job_id' => 'job-final-stab', 'status' => 'processing', 'progress_percent' => 10]);
        $mock->shouldReceive('getJob')->andReturn(['status' => 'completed', 'progress_percent' => 100, 'output_metadata' => []]);
        $mock->shouldReceive('getEvents')->andReturn(['data' => [$event]]);
        $mock->shouldReceive('getMetrics')->andReturn(['metrics' => []]);
        $mock->shouldReceive('getEvidence')->andReturn(['data' => $evidenceMeta]);
    });
    (new ProcessAnalysisJob($job->id, 'corr-final'))->handle(app(AiServiceClient::class));

    $imported = DetectionEvent::where('analysis_job_id', $job->id)->first();
    expect($imported)->not->toBeNull()
        ->and($imported->remote_event_id)->toBe('remote-ev-1')
        ->and((int) $imported->started_at_frame)->toBe(102)
        ->and((int) $imported->ended_at_frame)->toBe(150)
        ->and((float) $imported->started_at_seconds)->toBe(10.2)
        ->and((float) $imported->ended_at_seconds)->toBe(15.0)
        ->and($imported->rule_score)->toBeNull()
        ->and((int) $imported->trigger_frame_number)->toBe(150)
        ->and((int) $imported->last_detection_frame_number)->toBe(102)
        ->and((int) $imported->absence_processed_frames)->toBe(16)
        ->and((int) $imported->track_generation)->toBe(2);

    $evidences = EventEvidence::where('detection_event_id', $imported->id)->get();
    expect($evidences)->toHaveCount(2)
        ->and($evidences->pluck('checksum_sha256')->unique())->toHaveCount(2)
        ->and($evidences->pluck('render_mode')->sort()->values()->all())->toBe(['last_detected', 'trigger'])
        ->and($evidences->pluck('file_path')->unique())->toHaveCount(2);
    expect($evidences->firstWhere('render_mode', 'trigger')->integrity_status)->toBe('verified');

    array_map('unlink', glob($aiBase.'/*.jpg'));
});

it('sync is idempotent on retry via processing job with remote id', function () {
    [$session, $model, $vid, $job, $aiBase] = finalStabilityJob($this->admin, 'processing', 'job-final-stab');
    [$event, $evidenceMeta] = finalStabilityPayload($aiBase);
    $this->mock(AiServiceClient::class, function ($mock) use ($event, $evidenceMeta) {
        $mock->shouldReceive('getJob')->andReturn(['status' => 'completed', 'progress_percent' => 100, 'output_metadata' => []]);
        $mock->shouldReceive('getEvents')->andReturn(['data' => [$event]]);
        $mock->shouldReceive('getMetrics')->andReturn(['metrics' => []]);
        $mock->shouldReceive('getEvidence')->andReturn(['data' => $evidenceMeta]);
        $mock->shouldNotReceive('createRecordedJob');
    });
    $client = app(AiServiceClient::class);
    (new ProcessAnalysisJob($job->id, 'corr-final'))->handle($client);
    expect(DetectionEvent::where('analysis_job_id', $job->id)->count())->toBe(1)
        ->and(EventEvidence::count())->toBe(2);

    // Second sync of the same completed remote result changes nothing.
    $job->update(['status' => 'processing']);
    (new ProcessAnalysisJob($job->id, 'corr-final'))->handle($client);
    expect(DetectionEvent::where('analysis_job_id', $job->id)->count())->toBe(1)
        ->and(EventEvidence::count())->toBe(2);

    array_map('unlink', glob($aiBase.'/*.jpg'));
});

it('playback stream serves the video file by stored_filename', function () {
    [$session, $model, $vid, $job, $aiBase] = finalStabilityJob($this->admin);
    $response = $this->actingAs($this->admin)->get(route('playback.stream', $vid));
    $response->assertOk();
    $ranged = $this->actingAs($this->admin)->get(route('playback.stream', $vid), ['Range' => 'bytes=0-99']);
    $ranged->assertStatus(206);
    expect($ranged->getContent())->toBe(str_repeat('0', 100));
});

it('grouping does not split interleaved A-B-A episodes', function () {
    [$session, $model, , $job] = finalStabilityJob($this->admin, 'completed');
    $mk = function (string $type, int $track, float $start) use ($job, $session, $model) {
        return DetectionEvent::create([
            'exam_session_id' => $session->id, 'analysis_job_id' => $job->id, 'model_version_id' => $model->id,
            'source_type' => 'recorded_video', 'temporary_track_id' => $track, 'event_type' => $type,
            'event_status' => 'active', 'started_at_frame' => (int) ($start * 10), 'ended_at_frame' => (int) (($start + 2) * 10),
            'started_at_seconds' => $start, 'ended_at_seconds' => $start + 2, 'confidence' => 0.9,
            'evidence_available' => false, 'review_status' => 'pending',
        ]);
    };
    $a1 = $mk('B1', 7, 0);
    $mk('B2', 7, 5);
    $a2 = $mk('B1', 7, 10);

    app(EventGroupingService::class)->groupJob($job);

    $b1Groups = IncidentGroup::where('analysis_job_id', $job->id)->where('event_type', 'B1')->get();
    expect($b1Groups)->toHaveCount(1)
        ->and($b1Groups->first()->raw_event_count)->toBe(2)
        ->and($a1->fresh()->incident_group_id)->toBe($a2->fresh()->incident_group_id);
});
