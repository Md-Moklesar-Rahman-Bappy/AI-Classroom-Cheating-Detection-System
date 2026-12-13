<?php

use App\Models\ExamSession;
use App\Models\User;
use App\Services\AiServiceClient;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->previewAdmin = User::where('email', 'admin@example.com')->first();
    ExamSession::create(['name' => 'PreviewStabilitySession', 'status' => 'pending', 'created_by' => $this->previewAdmin->id]);
});

test('mjpeg chunk iterator survives transient read exceptions and empty reads', function () {
    $client = new AiServiceClient('http://127.0.0.1:8001', 'dev-token-change-me', 10);
    $calls = 0;
    $reader = function () use (&$calls) {
        $calls++;
        if ($calls <= 2) {
            throw new RuntimeException('Unable to read from stream');
        }
        if ($calls === 3) {
            return 'chunk-1';
        }
        if ($calls === 4) {
            return '';
        }
        if ($calls === 5) {
            return 'chunk-2';
        }

        return '';
    };
    $isEof = function () use (&$calls) {
        return $calls >= 6;
    };
    $sleeps = 0;
    $chunks = iterator_to_array($client->mjpegChunks(
        $reader,
        $isEof,
        fn () => false,
        5,
        function () use (&$sleeps) {
            $sleeps++;
        }
    ));
    expect($chunks)->toBe(['chunk-1', 'chunk-2'])
        ->and($sleeps)->toBeGreaterThanOrEqual(1);
});

test('mjpeg chunk iterator terminates bounded when upstream stays unreadable', function () {
    $client = new AiServiceClient('http://127.0.0.1:8001', 'dev-token-change-me', 10);
    $sleeps = 0;
    $chunks = iterator_to_array($client->mjpegChunks(
        function () {
            throw new RuntimeException('Unable to read from stream');
        },
        fn () => false,
        fn () => false,
        3,
        function () use (&$sleeps) {
            $sleeps++;
        }
    ));
    expect($chunks)->toBe([])
        ->and($sleeps)->toBe(3);
});

test('mjpeg chunk iterator stops immediately when client aborted', function () {
    $client = new AiServiceClient('http://127.0.0.1:8001', 'dev-token-change-me', 10);
    $reads = 0;
    $chunks = iterator_to_array($client->mjpegChunks(
        function () use (&$reads) {
            $reads++;

            return 'data';
        },
        fn () => false,
        fn () => true,
        5,
        fn () => null
    ));
    expect($chunks)->toBe([])
        ->and($reads)->toBe(0);
});

test('live preview proxy forwards more than four frames continuously', function () {
    $jpeg = "\xFF\xD8\xFF\xE0fake-jpeg-data\xFF\xD9";
    $part = "--frame\r\nContent-Type: image/jpeg\r\nContent-Length: ".strlen($jpeg)."\r\n\r\n{$jpeg}\r\n";
    Http::fake([
        '*/live/*/preview' => Http::response(str_repeat($part, 10), 200, ['Content-Type' => 'multipart/x-mixed-replace; boundary=frame']),
    ]);

    $response = $this->actingAs($this->previewAdmin)->get(route('live.preview', (string) Str::uuid()));

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', 'multipart/x-mixed-replace; boundary=frame');
    $streamed = $response->streamedContent();
    expect(substr_count($streamed, '--frame'))->toBe(10);
});

test('live frame fallback returns latest jpeg', function () {
    $jpeg = "\xFF\xD8\xFF\xE0latest-frame\xFF\xD9";
    Http::fake([
        '*/live/*/frame' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'X-Preview-Sequence' => '42']),
    ]);

    $response = $this->actingAs($this->previewAdmin)->get(route('live.frame', (string) Str::uuid()));

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', 'image/jpeg');
    expect($response->getContent())->toBe($jpeg);
});

test('live frame fallback maps upstream conflict to 409', function () {
    Http::fake([
        '*/live/*/frame' => Http::response(['detail' => 'no frame available'], 409),
    ]);
    $this->actingAs($this->previewAdmin)->get(route('live.frame', (string) Str::uuid()))->assertStatus(409);
});

test('live frame fallback maps upstream auth failure to 401', function () {
    Http::fake([
        '*/live/*/frame' => Http::response(['detail' => 'Unauthorized'], 401),
    ]);
    $this->actingAs($this->previewAdmin)->get(route('live.frame', (string) Str::uuid()))->assertStatus(401);
});

test('live frame fallback is forbidden for unauthorized users', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('live.frame', (string) Str::uuid()))->assertStatus(403);
});

test('live health passthrough exposes preview stability diagnostics', function () {
    Http::fake([
        '*/live/*/health' => Http::response([
            'session_id' => 'x',
            'state' => 'monitoring',
            'diagnostics' => [
                'display_status' => 'ai_processing',
                'frames_captured' => 300, 'frames_processed' => 299,
                'preview_frames_emitted' => 250, 'preview_frames_generated' => 299,
                'preview_frame_sequence' => 299, 'preview_sequence' => 299,
                'active_preview_clients' => 1, 'preview_disconnect_count' => 0,
                'last_preview_frame_timestamp' => now()->timestamp,
                'preview_frame_age_seconds' => 0.1,
                'preview_fps' => 12.0, 'processing_fps' => 12.0,
                'inference_status' => 'running', 'last_safe_error_code' => null,
            ],
            'metrics' => ['fps' => 12.0, 'frame_count' => 300],
        ], 200),
    ]);

    $this->actingAs($this->previewAdmin)->get(route('live.health', (string) Str::uuid()))
        ->assertStatus(200)
        ->assertJsonPath('diagnostics.preview_frames_generated', 299)
        ->assertJsonPath('diagnostics.preview_frame_sequence', 299)
        ->assertJsonPath('diagnostics.active_preview_clients', 1)
        ->assertJsonPath('diagnostics.preview_disconnect_count', 0);
});

test('live show page has bounded mjpeg recovery and latest frame fallback', function () {
    $response = $this->actingAs($this->previewAdmin)->get(route('live.show', (string) Str::uuid()));

    $response->assertStatus(200)
        ->assertSee('data-frame-url', false)
        ->assertSee('showLatestFrameFallback', false)
        ->assertSee('restartMjpeg', false)
        ->assertSee('backoffMs', false)
        ->assertSee('mjpegAttempts', false)
        ->assertSee('onPreviewImgError', false)
        ->assertDontSee('stallPolls', false);
});
