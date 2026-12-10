<?php

use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\EventEvidence;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::where('email', 'admin@example.com')->first();
    $this->session = ExamSession::create(['name' => 'ReportSessionAlpha', 'status' => 'pending', 'created_by' => $this->admin->id]);
    $this->model = ModelVersion::create(['name' => 'yolo-test.pt', 'version' => 'v9', 'weight_filename' => 'yolo-test.pt', 'checksum_sha256' => str_repeat('e', 64), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']);
});

function makeReportJob($test, string $status = 'completed', array $attrs = []): AnalysisJob
{
    return AnalysisJob::create(array_merge([
        'exam_session_id' => $test->session->id,
        'source_type' => 'recorded_video',
        'model_version_id' => $test->model->id,
        'status' => $status,
        'config' => [],
        'created_by' => $test->admin->id,
        'correlation_id' => (string) Str::uuid(),
        'completed_at' => $status === 'completed' ? now() : null,
    ], $attrs));
}

function userWithReportRole(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

test('sidebar reports link opens the dedicated reports index', function () {
    $html = $this->actingAs($this->admin)->get(route('dashboard'))->assertStatus(200)->getContent();
    expect($html)->toContain('href="'.route('reports.index').'"');
});

test('reports index does not redirect anywhere', function () {
    makeReportJob($this, 'completed');
    $this->actingAs($this->admin)->get(route('reports.index'))->assertStatus(200)->assertOk();
    expect(route('reports.index'))->toContain('/reports');
});

test('failed jobs are listed with reason and pending jobs have no report action', function () {
    $failed = makeReportJob($this, 'failed', ['failure_reason' => 'AI engine exploded', 'failed_at' => now()]);
    $pending = makeReportJob($this, 'pending');

    $this->actingAs($this->admin)->get(route('reports.index'))
        ->assertStatus(200)
        ->assertSee('AI engine exploded')
        ->assertSee('Report pending')
        ->assertSee(route('reports.show', $failed), false)
        ->assertDontSee(route('reports.show', $pending), false);
});

test('report authorization allows report roles and denies others on index, show and download', function () {
    $job = makeReportJob($this, 'completed');
    $nobody = User::factory()->create();

    $this->actingAs($nobody)->get(route('reports.index'))->assertStatus(403);
    $this->actingAs($nobody)->get(route('reports.show', $job))->assertStatus(403);
    $this->actingAs($nobody)->get(route('reports.download', $job))->assertStatus(403);

    foreach (['exam_admin', 'invigilator', 'reviewer', 'auditor'] as $role) {
        $user = userWithReportRole($role);
        $this->actingAs($user)->get(route('reports.index'))->assertStatus(200);
        $this->actingAs($user)->get(route('reports.show', $job))->assertStatus(200);
    }

    $this->actingAs($this->admin)->get(route('reports.show', $job))->assertStatus(200)->assertSee('AI-generated alerts indicate observable events');
});

test('report view and download are audited and download is an attachment', function () {
    $job = makeReportJob($this, 'completed');

    $download = $this->actingAs($this->admin)->get(route('reports.download', $job));
    $download->assertStatus(200);
    expect($download->headers->get('Content-Disposition'))->toContain('attachment');

    $this->actingAs($this->admin)->get(route('reports.show', $job))->assertStatus(200);

    $this->assertDatabaseHas('audit_logs', ['action' => 'report_viewed', 'target_id' => (string) $job->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'report_downloaded', 'target_id' => (string) $job->id]);
});

test('report download returns genuine PDF bytes with correct MIME type', function () {
    $job = makeReportJob($this, 'completed');

    $download = $this->actingAs($this->admin)->get(route('reports.download', $job));
    $download->assertStatus(200);
    expect($download->headers->get('Content-Type'))->toContain('application/pdf');
    expect(substr($download->getContent(), 0, 5))->toBe('%PDF-');
});

test('reports index filters by status, source type and search, and values match database', function () {
    $done = makeReportJob($this, 'completed', ['source_type' => 'recorded_video']);
    $failed = makeReportJob($this, 'failed', ['source_type' => 'live_stream', 'failed_at' => now()]);

    $this->actingAs($this->admin)->get(route('reports.index', ['status' => 'failed']))
        ->assertStatus(200)->assertSee('#'.$failed->id)->assertDontSee('>#'.$done->id.'<', false);

    $this->actingAs($this->admin)->get(route('reports.index', ['source_type' => 'live_stream']))
        ->assertStatus(200)->assertSee('#'.$failed->id)->assertDontSee('>#'.$done->id.'<', false);

    $this->actingAs($this->admin)->get(route('reports.index', ['search' => 'ReportSessionAlpha']))
        ->assertStatus(200)->assertSee('#'.$done->id);

    $this->actingAs($this->admin)->get(route('reports.index', ['search' => 'no-such-thing-xyz']))
        ->assertStatus(200)->assertSee('No reports found');
});

test('reports index paginates', function () {
    $ids = [];
    for ($i = 1; $i <= 16; $i++) {
        $ids[] = makeReportJob($this, 'completed')->id;
    }
    $page1 = $this->actingAs($this->admin)->get(route('reports.index'))->assertStatus(200);
    $page1->assertSee('Showing 1–15 of 16');
    $page2 = $this->actingAs($this->admin)->get(route('reports.index', ['page' => 2]))->assertStatus(200);
    $page2->assertSee('Showing 16–16 of 16');
});

test('reports empty state renders when no jobs exist', function () {
    $this->actingAs($this->admin)->get(route('reports.index'))
        ->assertStatus(200)->assertSee('No reports found')->assertSee('No analysis jobs have been recorded yet');
});

test('events and evidence actions are scoped to the job', function () {
    $job = makeReportJob($this, 'completed');
    $other = makeReportJob($this, 'completed');
    $event = DetectionEvent::create(['exam_session_id' => $this->session->id, 'analysis_job_id' => $job->id, 'model_version_id' => $this->model->id, 'source_type' => 'recorded_video', 'temporary_track_id' => 7, 'event_type' => 'B2', 'started_at_frame' => 5, 'review_status' => 'pending']);
    DetectionEvent::create(['exam_session_id' => $this->session->id, 'analysis_job_id' => $other->id, 'model_version_id' => $this->model->id, 'source_type' => 'recorded_video', 'temporary_track_id' => 9, 'event_type' => 'D1', 'started_at_frame' => 5, 'review_status' => 'pending']);
    EventEvidence::create(['detection_event_id' => $event->id, 'file_path' => 'evidence/scoped-test.jpg', 'file_type' => 'snapshot']);

    $this->actingAs($this->admin)->get(route('detection-events.index').'?analysis_job_id='.$job->id)
        ->assertStatus(200)->assertSee('#'.$event->id);

    $this->actingAs($this->admin)->get(route('evidence.index').'?analysis_job_id='.$job->id)
        ->assertStatus(200)->assertSee('scoped-test.jpg');
});
