<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AiServiceException extends \RuntimeException
{
    public function __construct(string $message, public int $statusCode = 500, public ?array $details = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, $statusCode, $previous);
    }
}

class AiServiceClient
{
    private string $baseUrl;

    private string $token;

    private int $timeout;

    private int $connectTimeout;

    private int $retryAttempts;

    private int $retryDelayMs;

    public function __construct(?string $baseUrl = null, ?string $token = null, ?int $timeout = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? config('ai.ai_service.base_url'), '/');
        $this->token = $token ?? config('ai.ai_service.token');
        $this->timeout = $timeout ?? config('ai.ai_service.timeout');
        $this->connectTimeout = config('ai.ai_service.connect_timeout');
        $this->retryAttempts = config('ai.ai_service.retry_attempts');
        $this->retryDelayMs = config('ai.ai_service.retry_delay_ms');
    }

    private function client(string $correlationId, bool $retry = true): PendingRequest
    {
        $client = Http::baseUrl($this->baseUrl)
            ->timeout($this->timeout)
            ->connectTimeout($this->connectTimeout)
            ->withHeaders([
                'X-Correlation-Id' => $correlationId,
                'Accept' => 'application/json',
            ]);
        if ($retry) {
            $client = $client->retry($this->retryAttempts, $this->retryDelayMs, function ($exception, $request) {
                return $exception instanceof ConnectionException;
            }, false);
        }
        if ($this->token && $this->token !== 'dev-token-change-me') {
            $client = $client->withToken($this->token);
        }

        return $client;
    }

    private function redact(string $message): string
    {
        return preg_replace("/(token|password|secret|key)=[^&\s]+/i", '$1=[REDACTED]', $message) ?? $message;
    }

    public function healthCheck(?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        try {
            $response = $this->client($correlationId)->get('/api/v1/health');
            if ($response->failed()) {
                throw new AiServiceException($this->redact('Health check failed: '.$response->body()), $response->status());
            }

            return $response->json();
        } catch (AiServiceException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('AI health check failed', ['correlation_id' => $correlationId, 'error' => $this->redact($e->getMessage())]);
            throw new AiServiceException('AI service unavailable', 503, null, $e);
        }
    }

    public function createRecordedJob(string $filePath, string $originalFilename, ?string $correlationId = null, ?string $mimeType = null, ?int $fileSize = null, ?string $checksum = null, ?string $modelVersion = null, ?array $config = null, ?int $dashboardJobId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $stream = null;
        try {
            if (! file_exists($filePath)) {
                throw new AiServiceException('Local video file not found', 404);
            }
            $mimeType = $mimeType ?? mime_content_type($filePath) ?: 'video/mp4';
            $fileSize = $fileSize ?? filesize($filePath);
            if ($fileSize === 0) {
                throw new AiServiceException('Empty file', 422);
            }
            if ($checksum === null) {
                $checksum = hash_file('sha256', $filePath);
            }
            $stream = fopen($filePath, 'r');
            if ($stream === false) {
                throw new AiServiceException('Failed to open video file', 500);
            }
            $response = $this->client($correlationId)
                ->timeout(300)
                ->attach('file', $stream, $originalFilename, ['Content-Type' => $mimeType])
                ->post('/api/v1/jobs/recorded', [
                    'original_filename' => $originalFilename,
                    'mime_type' => $mimeType,
                    'file_size' => (string) $fileSize,
                    'file_checksum' => $checksum,
                    'model_version' => $modelVersion ?? 'yolo11n.pt',
                    'config' => $config ? json_encode($config) : null,
                    'correlation_id' => $correlationId,
                    'dashboard_job_id' => $dashboardJobId ? (string) $dashboardJobId : null,
                ]);
            if (is_resource($stream)) {
                fclose($stream);
                $stream = null;
            }
            if ($response->failed()) {
                $body = $this->redact($response->body());
                // Also redact paths
                $body = preg_replace('/[A-Z]:\\\\[^\\s"]+/', '[REDACTED_PATH]', $body) ?? $body;
                $body = preg_replace('/\/[^\\s"]+\/(storage|video_assets)[^\s"]*/', '[REDACTED_PATH]', $body) ?? $body;
                Log::warning('AI create job failed', ['correlation_id' => $correlationId, 'status' => $response->status(), 'body' => $body]);
                if ($response->status() === 401) {
                    throw new AiServiceException('AI authentication failed', 401);
                }
                if ($response->status() === 422) {
                    throw new AiServiceException('Invalid video: '.$body, 422);
                }
                if ($response->status() === 413) {
                    throw new AiServiceException('File too large: '.$body, 413);
                }
                throw new AiServiceException('AI job creation failed: '.$body, $response->status());
            }
            $data = $response->json();
            // Do not log absolute paths
            Log::info('AI job created', ['correlation_id' => $correlationId, 'job_id' => $data['job_id'] ?? $data['remote_job_id'] ?? null]);

            return $data;
        } catch (AiServiceException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $msg = $this->redact($e->getMessage());
            $msg = preg_replace('/[A-Z]:\\\\[^\\s"]+/', '[REDACTED_PATH]', $msg) ?? $msg;
            Log::error('AI create job exception', ['correlation_id' => $correlationId, 'error' => $msg]);
            throw new AiServiceException('AI service unavailable during upload', 503, null, $e);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function getJob(string $jobId, ?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        try {
            $response = $this->client($correlationId)->get("/api/v1/jobs/{$jobId}");
            if ($response->failed()) {
                if ($response->status() === 404) {
                    throw new AiServiceException('Job not found', 404);
                }
                throw new AiServiceException($this->redact($response->body()), $response->status());
            }

            return $response->json();
        } catch (AiServiceException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new AiServiceException('AI service unavailable', 503, null, $e);
        }
    }

    /**
     * Look a remote job up by the stable Laravel correlation id. This is the
     * reconciliation path for "response lost after remote acceptance": the
     * caller can recover the remote job id instead of submitting a duplicate.
     * Throws AiServiceException(404) when the AI service has no such job
     * (confirmed absent) and AiServiceException(503/other) when the outcome
     * cannot be determined.
     */
    public function getJobByCorrelation(string $correlationId, ?string $headerCorrelationId = null): array
    {
        $headerCorrelationId = $headerCorrelationId ?? $correlationId;
        try {
            $response = $this->client($headerCorrelationId)->get('/api/v1/jobs/by-correlation/'.rawurlencode($correlationId));
            if ($response->failed()) {
                if ($response->status() === 404) {
                    throw new AiServiceException('Job not found', 404);
                }
                throw new AiServiceException($this->redact($response->body()), $response->status());
            }

            return $response->json() ?? [];
        } catch (AiServiceException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new AiServiceException('AI service unavailable', 503, null, $e);
        }
    }

    public function getEvents(string $jobId, ?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId)->get("/api/v1/jobs/{$jobId}/events");
        if ($response->failed()) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        return $response->json();
    }

    public function getMetrics(string $jobId, ?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId)->get("/api/v1/jobs/{$jobId}/metrics");
        if ($response->failed()) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        return $response->json();
    }

    public function getEvidence(string $jobId, ?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId)->get("/api/v1/jobs/{$jobId}/evidence");
        if ($response->failed()) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        return $response->json();
    }

    public function cancelJob(string $jobId, ?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId)->post("/api/v1/jobs/{$jobId}/cancel");
        if ($response->failed()) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        return $response->json();
    }

    public function retryJob(string $jobId, ?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId)->post("/api/v1/jobs/{$jobId}/retry");
        if ($response->failed()) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        return $response->json();
    }

    public function createLiveSession(array $payload, ?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId)->post('/api/v1/live/start', $payload);
        if ($response->failed()) {
            $body = $this->redact($response->body());
            if ($response->status() === 401) {
                throw new AiServiceException('AI authentication failed', 401);
            }
            if ($response->status() === 409) {
                throw new AiServiceException('Already monitoring: '.$body, 409);
            }
            if ($response->status() === 422) {
                throw new AiServiceException('Invalid live source: '.$body, 422);
            }
            throw new AiServiceException('Live start failed: '.$body, $response->status());
        }

        return $response->json();
    }

    public function stopLiveSession(string $sessionId, ?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId)->post("/api/v1/live/{$sessionId}/stop");
        if ($response->failed() && $response->status() !== 404) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        return $response->json() ?? ['session_id' => $sessionId, 'status' => 'stopped'];
    }

    public function getLiveHealth(string $sessionId, ?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId)->get("/api/v1/live/{$sessionId}/health");
        if ($response->failed()) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        return $response->json();
    }

    public function setLivePreviewQuality(string $sessionId, string $previewProfile, ?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId)->post("/api/v1/live/{$sessionId}/preview-quality", [
            'preview_profile' => $previewProfile,
        ]);
        if ($response->failed()) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        return $response->json();
    }

    public function getLiveEvents(string $sessionId, ?string $correlationId = null): array
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId)->get("/api/v1/live/{$sessionId}/events");
        if ($response->failed()) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        return $response->json();
    }

    public function getLiveEvidenceFile(string $sessionId, string $filename, ?string $correlationId = null): string
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId)->get("/api/v1/live/{$sessionId}/evidence/".rawurlencode(basename($filename)));
        if ($response->failed()) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        return $response->body();
    }

    public function mjpegChunks(callable $reader, callable $isEof, callable $isAborted, int $maxIdleAttempts = 5, ?callable $idleSleep = null): iterable
    {
        $idleAttempts = 0;
        while (true) {
            if ($isAborted()) {
                break;
            }
            try {
                $chunk = $reader();
            } catch (\Throwable) {
                $chunk = '';
            }
            if ($chunk === '' || $chunk === false) {
                if ($isEof()) {
                    break;
                }
                $idleAttempts++;
                if ($idleAttempts > $maxIdleAttempts) {
                    break;
                }
                if ($idleSleep !== null) {
                    $idleSleep();
                } else {
                    usleep(20000);
                }

                continue;
            }
            $idleAttempts = 0;
            yield $chunk;
        }
    }

    public function proxyLivePreview(string $sessionId, ?string $correlationId = null)
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId, false)
            ->connectTimeout($this->connectTimeout)
            ->withHeaders(['Accept' => 'multipart/x-mixed-replace'])
            ->withOptions([
                'stream' => true,
                'timeout' => 0,
                'read_timeout' => 2,
                'curl' => [CURLOPT_NOSIGNAL => 1],
            ])
            ->get("/api/v1/live/{$sessionId}/preview");
        if ($response->failed()) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        $body = $response->toPsrResponse()->getBody();
        $contentType = $response->header('Content-Type') ?? 'multipart/x-mixed-replace; boundary=frame';

        $previewHeaders = [];
        foreach (['X-Preview-Profile', 'X-Preview-Width', 'X-Preview-Height', 'X-Preview-Jpeg-Quality', 'X-Actual-Preview-Width', 'X-Actual-Preview-Height'] as $h) {
            $v = $response->header($h);
            if ($v !== null && $v !== '') {
                $previewHeaders[$h] = $v;
            }
        }

        return response()->stream(function () use ($body) {
            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }
            try {
                foreach ($this->mjpegChunks(
                    fn () => $body->read(8192),
                    fn () => (bool) $body->eof(),
                    fn () => connection_aborted(),
                ) as $chunk) {
                    echo $chunk;
                    if (ob_get_level() > 0) {
                        @ob_flush();
                    }
                    flush();
                }
            } finally {
                $body->close();
            }
        }, 200, array_merge([
            'Content-Type' => $contentType,
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ], $previewHeaders));
    }

    public function getLiveFrame(string $sessionId, ?string $correlationId = null)
    {
        $correlationId = $correlationId ?? (string) Str::uuid();
        $response = $this->client($correlationId, false)
            ->withHeaders(['Accept' => 'image/jpeg'])
            ->get("/api/v1/live/{$sessionId}/frame");
        if ($response->failed()) {
            throw new AiServiceException($this->redact($response->body()), $response->status());
        }

        $frameHeaders = [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ];
        foreach (['X-Preview-Profile', 'X-Preview-Width', 'X-Preview-Height', 'X-Preview-Sequence', 'X-Actual-Preview-Width', 'X-Actual-Preview-Height'] as $h) {
            $v = $response->header($h);
            if ($v !== null && $v !== '') {
                $frameHeaders[$h] = $v;
            }
        }

        return response($response->body(), 200, $frameHeaders);
    }
}
