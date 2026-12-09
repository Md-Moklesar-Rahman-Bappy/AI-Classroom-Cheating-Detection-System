<?php

use App\Models\AnalysisJob;
use App\Models\ExamRoom;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\User;
use App\Models\VideoAsset;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::where('email', 'admin@example.com')->first();
    $this->examAdmin = User::where('email', 'examadmin@example.com')->first();
    $this->reviewer = User::where('email', 'reviewer@example.com')->first();
    $this->session = ExamSession::create(['name' => 'TrashSession', 'status' => 'completed', 'created_by' => $this->admin->id]);
    $this->model = ModelVersion::create(['name' => 'yolo-trash.pt', 'version' => 'v1', 'weight_filename' => 'yolo-trash.pt', 'checksum_sha256' => str_repeat('f', 64), 'class_list' => json_encode(['person']), 'license' => 'AGPL-3.0']);
});

function makeVideo($test, string $filename = 'clip.mp4', bool $withFile = false): VideoAsset
{
    $stored = Str::uuid().'.mp4';
    if ($withFile) {
        Storage::disk('local')->put('video_assets/'.$stored, 'fake video bytes');
    }

    return VideoAsset::create(['exam_session_id' => $test->session->id, 'original_filename' => $filename, 'stored_filename' => $stored, 'mime_type' => 'video/mp4', 'size_bytes' => 100, 'validation_status' => 'valid', 'uploaded_by' => $test->admin->id]);
}

test('trash page loads, lists deleted records and excludes active records', function () {
    $room = ExamRoom::create(['name' => 'DeletedRoomAlpha', 'building' => 'B1']);
    $room->delete();
    ExamRoom::create(['name' => 'ActiveRoomBeta', 'building' => 'B1']);

    $this->actingAs($this->admin)->get(route('trash.index'))
        ->assertStatus(200)
        ->assertSee('Trash Management')
        ->assertSee('DeletedRoomAlpha')
        ->assertDontSee('ActiveRoomBeta');
});

test('trash requires restore roles', function () {
    $this->actingAs($this->reviewer)->get(route('trash.index'))->assertStatus(403);
    $this->actingAs(User::factory()->create())->get(route('trash.index'))->assertStatus(403);
    $this->actingAs($this->examAdmin)->get(route('trash.index'))->assertStatus(200);
});

test('trash search and type filter work', function () {
    ExamRoom::create(['name' => 'SearchableDeletedRoom', 'building' => 'B'])->delete();
    ExamRoom::create(['name' => 'OtherDeletedRoom', 'building' => 'B'])->delete();

    $this->actingAs($this->admin)->get(route('trash.index', ['q' => 'SearchableDeleted']))
        ->assertStatus(200)->assertSee('SearchableDeletedRoom')->assertDontSee('OtherDeletedRoom');

    $this->actingAs($this->admin)->get(route('trash.index', ['type' => 'ExamRoom']))
        ->assertStatus(200)->assertSee('OtherDeletedRoom');

    $this->actingAs($this->admin)->get(route('trash.index', ['type' => 'VideoAsset']))
        ->assertStatus(200)->assertSee('Trash is empty');
});

test('restore works, is audited and preserves linked records', function () {
    $room = ExamRoom::create(['name' => 'RestoreMeRoom', 'building' => 'B']);
    $job = AnalysisJob::create(['exam_session_id' => $this->session->id, 'source_type' => 'recorded_video', 'model_version_id' => $this->model->id, 'status' => 'completed', 'config' => [], 'created_by' => $this->admin->id]);
    $room->delete();

    $this->actingAs($this->admin)->post(route('trash.restore', $room->id).'?type=ExamRoom')
        ->assertSessionHas('success');

    expect(ExamRoom::find($room->id))->not->toBeNull();
    expect(AnalysisJob::find($job->id))->not->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['action' => 'examroom.restore', 'target_id' => (string) $room->id]);
});

test('unauthorized restore and force delete are denied', function () {
    $room = ExamRoom::create(['name' => 'GuardedRoom', 'building' => 'B']);
    $room->delete();

    $this->actingAs($this->reviewer)->post(route('trash.restore', $room->id).'?type=ExamRoom')->assertStatus(403);
    $this->actingAs($this->examAdmin)->post(route('trash.force', $room->id).'?type=ExamRoom')->assertStatus(403);
    expect(ExamRoom::onlyTrashed()->find($room->id))->not->toBeNull();
});

test('missing physical video blocks restore instead of silently returning a broken asset', function () {
    Storage::fake('local');
    $video = makeVideo($this, 'missing-file.mp4', false);
    $video->delete();

    $this->actingAs($this->admin)->get(route('trash.index'))->assertStatus(200)->assertSee('Blocked');

    $this->actingAs($this->admin)->post(route('trash.restore', $video->id).'?type=VideoAsset')
        ->assertSessionHas('error');
    expect(VideoAsset::onlyTrashed()->find($video->id))->not->toBeNull();

    // With the file present, restore succeeds.
    Storage::disk('local')->put('video_assets/'.$video->stored_filename, 'bytes');
    $this->actingAs($this->admin)->post(route('trash.restore', $video->id).'?type=VideoAsset')
        ->assertSessionHas('success');
    expect(VideoAsset::find($video->id))->not->toBeNull();
});

test('restore is blocked when the parent session is also deleted', function () {
    Storage::fake('local');
    $video = makeVideo($this, 'child-of-trashed.mp4', true);
    $video->delete();
    $this->session->delete();

    $this->actingAs($this->admin)->post(route('trash.restore', $video->id).'?type=VideoAsset')
        ->assertSessionHas('error');
    expect(VideoAsset::onlyTrashed()->find($video->id))->not->toBeNull();
});

test('permanent deletion is restricted for linked records but allowed for unlinked rooms', function () {
    $roomWithSession = ExamRoom::create(['name' => 'RoomWithSession', 'building' => 'B']);
    ExamSession::create(['name' => 'ChildSession', 'status' => 'pending', 'exam_room_id' => $roomWithSession->id, 'created_by' => $this->admin->id]);
    $roomWithSession->delete();

    $job = AnalysisJob::create(['exam_session_id' => $this->session->id, 'source_type' => 'recorded_video', 'model_version_id' => $this->model->id, 'status' => 'completed', 'config' => [], 'created_by' => $this->admin->id]);
    $job->delete();

    $this->actingAs($this->admin)->post(route('trash.force', $job->id).'?type=AnalysisJob')
        ->assertSessionHas('error');
    expect(AnalysisJob::withTrashed()->find($job->id))->not->toBeNull();

    $this->actingAs($this->admin)->post(route('trash.force', $roomWithSession->id).'?type=ExamRoom')
        ->assertSessionHas('error');
    expect(ExamRoom::withTrashed()->find($roomWithSession->id))->not->toBeNull();

    $freeRoom = ExamRoom::create(['name' => 'FreeRoom', 'building' => 'B']);
    $freeRoom->delete();
    $this->actingAs($this->admin)->post(route('trash.force', $freeRoom->id).'?type=ExamRoom')
        ->assertSessionHas('success');
    expect(ExamRoom::withTrashed()->find($freeRoom->id))->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['action' => 'examroom.force_delete', 'target_id' => (string) $freeRoom->id]);
});

test('bulk restore supports unified items payload and legacy payload', function () {
    $a = ExamRoom::create(['name' => 'BulkRoomA', 'building' => 'B']);
    $a->delete();
    $b = ExamRoom::create(['name' => 'BulkRoomB', 'building' => 'B']);
    $b->delete();

    $this->actingAs($this->admin)->post(route('trash.bulk-restore'), [
        'items' => ['ExamRoom:'.$a->id],
        'confirmation' => 'RESTORE SELECTED',
    ])->assertSessionHas('success');
    expect(ExamRoom::find($a->id))->not->toBeNull();

    $this->actingAs($this->admin)->post(route('trash.bulk-restore'), [
        'ids' => [$b->id],
        'type' => 'ExamRoom',
        'confirmation' => 'RESTORE SELECTED',
    ])->assertSessionHas('success');
    expect(ExamRoom::find($b->id))->not->toBeNull();
});

test('bulk force delete preserves restricted records', function () {
    $job = AnalysisJob::create(['exam_session_id' => $this->session->id, 'source_type' => 'recorded_video', 'model_version_id' => $this->model->id, 'status' => 'completed', 'config' => [], 'created_by' => $this->admin->id]);
    $job->delete();
    $room = ExamRoom::create(['name' => 'BulkFreeRoom', 'building' => 'B']);
    $room->delete();

    $this->actingAs($this->admin)->post(route('trash.bulk-force'), [
        'items' => ['AnalysisJob:'.$job->id, 'ExamRoom:'.$room->id],
        'confirmation' => 'DELETE PERMANENTLY',
    ])->assertSessionHas('success');

    expect(AnalysisJob::withTrashed()->find($job->id))->not->toBeNull();
    expect(ExamRoom::withTrashed()->find($room->id))->toBeNull();
});

test('trash paginates', function () {
    for ($i = 1; $i <= 16; $i++) {
        $room = ExamRoom::create(['name' => sprintf('PageRoom%02d', $i), 'building' => 'B']);
        $room->delete();
        DB::table('exam_rooms')->where('id', $room->id)->update(['deleted_at' => now()->subMinutes(100 - $i)]);
    }

    $this->actingAs($this->admin)->get(route('trash.index'))
        ->assertStatus(200)->assertSee('Showing 1–15 of 16')->assertSee('PageRoom16')->assertDontSee('PageRoom01');

    $this->actingAs($this->admin)->get(route('trash.index', ['page' => 2]))
        ->assertStatus(200)->assertSee('Showing 16–16 of 16')->assertSee('PageRoom01');
});

test('trash empty state renders', function () {
    $this->actingAs($this->admin)->get(route('trash.index'))
        ->assertStatus(200)->assertSee('Trash is empty');
});
