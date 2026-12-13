<?php

use App\Models\AnalysisJob;
use App\Models\AuditLog;
use App\Models\ExamSession;
use App\Models\ModelVersion;
use App\Models\User;
use App\Models\VideoAsset;
use Database\Seeders\ModelVersionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ModelVersionSeeder::class);
    $this->admin = User::whereHas('roles', fn ($q) => $q->where('name', 'system_admin'))->first();
    $this->reviewer = User::whereHas('roles', fn ($q) => $q->where('name', 'reviewer'))->first();
    Storage::fake('local');
});

/**
 * Build a real-file upload whose bytes finfo-detect as video/mp4
 * (ftyp header) with an exact size and known SHA-256.
 *
 * @return array{0: UploadedFile, 1: string, 2: string} [file, sha256, path]
 */
function vrRecUpload(int $bytes = 2000, string $fill = 'x'): array
{
    $header = pack('N', 24).'ftyp'.'mp42'.pack('N', 0).'mp42isom';
    $content = $header.str_repeat($fill, max(0, $bytes - strlen($header)));
    $content = substr($content, 0, $bytes);
    $path = tempnam(sys_get_temp_dir(), 'vrrec').'.mp4';
    file_put_contents($path, $content);

    return [new UploadedFile($path, 'exam.mp4', 'video/mp4', null, true), hash('sha256', $content), $path];
}

function vrRecSession($admin): ExamSession
{
    return ExamSession::create(['name' => 'VR-'.uniqid(), 'status' => 'pending', 'created_by' => $admin->id]);
}

function vrRecAsset($admin, ExamSession $session, array $overrides = []): VideoAsset
{
    return VideoAsset::create(array_merge([
        'exam_session_id' => $session->id,
        'original_filename' => 'exam.mp4',
        'stored_filename' => 'vr-'.Str::uuid().'.mp4',
        'mime_type' => 'video/mp4',
        'size_bytes' => 2000,
        'checksum_sha256' => null,
        'validation_status' => 'valid',
        'uploaded_by' => $admin->id,
    ], $overrides));
}

test('checksum-verified recovery restores a trashed missing-file asset and preserves its linked trashed job', function () {
    $session = vrRecSession($this->admin);
    [$upload, $sha, $path] = vrRecUpload(2000);
    try {
        $asset = vrRecAsset($this->admin, $session, ['checksum_sha256' => $sha]);
        $model = ModelVersion::active()->first();
        $job = AnalysisJob::create([
            'exam_session_id' => $session->id, 'source_type' => 'recorded_video',
            'video_asset_id' => $asset->id, 'model_version_id' => $model->id,
            'status' => 'completed', 'config' => [], 'created_by' => $this->admin->id,
            'correlation_id' => (string) Str::uuid(),
        ]);
        $job->delete();
        $asset->delete();
        expect($asset->fresh()->trashed())->toBeTrue()
            ->and($asset->isMissingPhysicalFile())->toBeTrue();

        $response = $this->actingAs($this->admin)->post(route('video-assets.replace-file', $asset->id), ['video' => $upload]);
        $response->assertRedirect(route('video-assets.show', $asset));

        $fresh = VideoAsset::find($asset->id);
        expect($fresh)->not->toBeNull()
            ->and($fresh->trashed())->toBeFalse()
            ->and($fresh->hasPhysicalFile())->toBeTrue()
            ->and(hash_file('sha256', Storage::disk('local')->path($fresh->physicalPath())))->toBe($sha)
            ->and(AnalysisJob::withTrashed()->where('video_asset_id', $asset->id)->count())->toBe(1)
            ->and(AnalysisJob::withTrashed()->find($job->id)->trashed())->toBeTrue()
            ->and(AuditLog::where('action', 'video_file_recovered')->where('target_id', (string) $asset->id)->where('result', 'success')->exists())->toBeTrue();
    } finally {
        @unlink($path);
    }
});

test('checksum mismatch recovery is refused and changes nothing', function () {
    $session = vrRecSession($this->admin);
    [, $expectedSha, $p1] = vrRecUpload(2000, 'a');
    [$upload, , $p2] = vrRecUpload(2000, 'b');
    try {
        $asset = vrRecAsset($this->admin, $session, ['checksum_sha256' => $expectedSha]);
        $asset->delete();

        $this->actingAs($this->admin)
            ->post(route('video-assets.replace-file', $asset->id), ['video' => $upload])
            ->assertSessionHasErrors('video');

        $fresh = VideoAsset::withTrashed()->find($asset->id);
        expect($fresh->trashed())->toBeTrue()
            ->and($fresh->isMissingPhysicalFile())->toBeTrue()
            ->and(AuditLog::where('action', 'video_recovery_checksum_mismatch')->where('target_id', (string) $asset->id)->exists())->toBeTrue();
    } finally {
        @unlink($p1);
        @unlink($p2);
    }
});

test('legacy asset without checksum recovers on exact size match and backfills checksum', function () {
    $session = vrRecSession($this->admin);
    [$upload, $sha, $path] = vrRecUpload(2000, 'z');
    try {
        $asset = vrRecAsset($this->admin, $session, ['checksum_sha256' => null, 'size_bytes' => 2000]);

        $this->actingAs($this->admin)
            ->post(route('video-assets.replace-file', $asset->id), ['video' => $upload])
            ->assertRedirect(route('video-assets.show', $asset));

        $fresh = $asset->fresh();
        expect($fresh->checksum_sha256)->toBe($sha)
            ->and($fresh->hasPhysicalFile())->toBeTrue();

        $log = AuditLog::where('action', 'video_file_recovered')->where('target_id', (string) $asset->id)->first();
        $meta = is_string($log->metadata) ? json_decode($log->metadata, true) : $log->metadata;
        expect($meta['checksum_verified'] ?? null)->toBeFalse()
            ->and($meta['checksum_previously_absent'] ?? null)->toBeTrue();
    } finally {
        @unlink($path);
    }
});

test('legacy asset without checksum refuses a different-sized upload', function () {
    $session = vrRecSession($this->admin);
    [$upload, , $path] = vrRecUpload(3000, 'q');
    try {
        $asset = vrRecAsset($this->admin, $session, ['checksum_sha256' => null, 'size_bytes' => 2000]);

        $this->actingAs($this->admin)
            ->post(route('video-assets.replace-file', $asset->id), ['video' => $upload])
            ->assertSessionHasErrors('video');

        expect($asset->fresh()->isMissingPhysicalFile())->toBeTrue()
            ->and($asset->fresh()->checksum_sha256)->toBeNull();
    } finally {
        @unlink($path);
    }
});

test('recovery refuses to overwrite a physically present file', function () {
    $session = vrRecSession($this->admin);
    [$upload, , $path] = vrRecUpload(2000, 'n');
    try {
        $asset = vrRecAsset($this->admin, $session);
        Storage::disk('local')->put($asset->physicalPath(), 'original-bytes');
        $before = hash_file('sha256', Storage::disk('local')->path($asset->physicalPath()));

        $this->actingAs($this->admin)
            ->post(route('video-assets.replace-file', $asset->id), ['video' => $upload])
            ->assertSessionHasErrors('video');

        expect(hash_file('sha256', Storage::disk('local')->path($asset->fresh()->physicalPath())))->toBe($before);
    } finally {
        @unlink($path);
    }
});

test('recovery endpoints are denied to non-admin roles', function () {
    $session = vrRecSession($this->admin);
    [$upload, , $path] = vrRecUpload(2000);
    try {
        $asset = vrRecAsset($this->admin, $session);

        $this->actingAs($this->reviewer)->get(route('video-assets.recover', $asset->id))->assertForbidden();
        $this->actingAs($this->reviewer)
            ->post(route('video-assets.replace-file', $asset->id), ['video' => $upload])
            ->assertForbidden();
        expect($asset->fresh()->isMissingPhysicalFile())->toBeTrue();
    } finally {
        @unlink($path);
    }
});
