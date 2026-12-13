<?php

use App\Models\ExamRoom;
use App\Models\ExamSession;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function rwUserWithRole(?string $role): User
{
    $user = User::factory()->create();
    if ($role) {
        $user->roles()->attach(Role::where('name', $role)->first());
    }

    return $user;
}

test('role-less verified user cannot mutate rooms sessions cameras or model versions', function () {
    $user = rwUserWithRole(null);
    $room = ExamRoom::create(['name' => 'GuardRoom', 'building' => 'B', 'capacity' => 10]);

    $this->actingAs($user)->post(route('exam-rooms.store'), ['name' => 'Nope', 'building' => 'B'])
        ->assertForbidden();
    $this->actingAs($user)->put(route('exam-rooms.update', $room), ['name' => 'Nope'])
        ->assertForbidden();
    $this->actingAs($user)->delete(route('exam-rooms.destroy', $room))
        ->assertForbidden();
    $this->actingAs($user)->post(route('exam-sessions.store'), ['name' => 'Nope', 'exam_room_id' => $room->id, 'status' => 'pending'])
        ->assertForbidden();
    $this->actingAs($user)->post(route('camera-sources.store'), ['name' => 'Nope', 'source_type' => 'webcam', 'identifier' => '0'])
        ->assertForbidden();
    $this->actingAs($user)->post(route('model-versions.store'), ['name' => 'x.pt', 'version' => 'v9', 'weight_filename' => 'x.pt'])
        ->assertForbidden();
    // VideoAsset restore had no authorization at all in the controller.
    $this->actingAs($user)->post(route('video-assets.restore', 1))
        ->assertForbidden();

    expect(ExamRoom::where('name', 'Nope')->exists())->toBeFalse()
        ->and(ExamRoom::find($room->id))->not->toBeNull();
});

test('auditor keeps read access but cannot write rooms', function () {
    $auditor = rwUserWithRole('auditor');
    $room = ExamRoom::create(['name' => 'AuditRoomRw', 'building' => 'B', 'capacity' => 10]);

    $this->actingAs($auditor)->get(route('exam-rooms.index'))->assertOk();
    $this->actingAs($auditor)->get(route('exam-rooms.edit', $room))->assertOk();
    $this->actingAs($auditor)->post(route('exam-rooms.store'), ['name' => 'Nope', 'building' => 'B'])
        ->assertForbidden();
    $this->actingAs($auditor)->delete(route('exam-rooms.destroy', $room))
        ->assertForbidden();
});

test('invigilator may create exam sessions but not rooms', function () {
    $invigilator = rwUserWithRole('invigilator');
    $room = ExamRoom::create(['name' => 'InvRoom', 'building' => 'B', 'capacity' => 10]);

    $this->actingAs($invigilator)->post(route('exam-rooms.store'), ['name' => 'Nope', 'building' => 'B'])
        ->assertForbidden();
    $this->actingAs($invigilator)->post(route('exam-sessions.store'), ['name' => 'InvSession', 'exam_room_id' => $room->id, 'status' => 'pending'])
        ->assertRedirect();
    expect(ExamSession::where('name', 'InvSession')->exists())->toBeTrue();
});

test('exam admin may mutate rooms cameras and model versions', function () {
    $examAdmin = rwUserWithRole('exam_admin');

    $this->actingAs($examAdmin)->post(route('exam-rooms.store'), ['name' => 'EA Room', 'building' => 'B1', 'capacity' => 5])
        ->assertRedirect();
    expect(ExamRoom::where('name', 'EA Room')->exists())->toBeTrue();

    $this->actingAs($examAdmin)->post(route('camera-sources.store'), ['name' => 'EA Cam', 'source_type' => 'webcam', 'identifier' => '0'])
        ->assertRedirect();
});
