<?php

namespace Tests\Feature;

use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\ExamRoom;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkDeleteReproTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_delete_reaches_controller_and_redirects()
    {
        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->create();
        $admin->roles()->sync([Role::where('name', 'system_admin')->firstOrFail()->id]);

        $room = ExamRoom::create(['name' => 'R'.uniqid(), 'building' => 'B']);
        $session = ExamSession::create(['name' => 'S'.uniqid(), 'status' => 'pending', 'created_by' => $admin->id]);
        $model = ModelVersion::create([
            'name' => 'yolo11n.pt', 'version' => 'v'.uniqid(), 'weight_filename' => 'yolo11n.pt',
            'checksum_sha256' => hash('sha256', uniqid()), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0',
        ]);
        $job = AnalysisJob::create([
            'exam_session_id' => $session->id, 'source_type' => 'recorded_video',
            'model_version_id' => $model->id, 'status' => 'completed', 'config' => [], 'created_by' => $admin->id,
        ]);
        $ids = [];
        foreach ([1, 2] as $track) {
            $ids[] = DetectionEvent::create([
                'exam_session_id' => $session->id, 'analysis_job_id' => $job->id, 'model_version_id' => $model->id,
                'source_type' => 'recorded_video', 'temporary_track_id' => $track, 'event_type' => 'B1',
                'event_status' => 'active', 'started_at_seconds' => 0, 'ended_at_seconds' => 3,
                'evidence_available' => false, 'review_status' => 'pending',
            ])->id;
        }

        $resp = $this->actingAs($admin)->post(route('detection-events.bulk-delete'), ['ids' => $ids]);

        $this->assertFalse($resp->isNotFound(), 'Bulk delete must not return 404');
        $resp->assertRedirect(route('detection-events.index'));
        foreach ($ids as $id) {
            $this->assertTrue(DetectionEvent::withTrashed()->find($id)->trashed(), "Event {$id} should be soft-deleted");
        }
    }
}
