<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Models\DetectionEvent;
use App\Models\VideoAsset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PlaybackController extends Controller
{
    public function show(VideoAsset $videoAsset, Request $request)
    {
        $this->authorize('view', $videoAsset);
        AuditHelper::log('playback.view', 'video_asset', (string) $videoAsset->id, 'success');

        // detection_events has no video_asset_id column: events are reached
        // via VideoAsset -> AnalysisJob -> DetectionEvent (analysis_job_id).
        // Events from different jobs of the same video are never mixed; the
        // default is the latest completed job, and a job_id belonging to a
        // different video is ignored (falls back to this video's default).
        $jobs = $videoAsset->analysisJobs()
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->get();

        $selectedJob = null;
        if ($request->filled('job_id')) {
            $selectedJob = $jobs->firstWhere('id', (int) $request->job_id);
        }
        $selectedJob ??= $jobs->firstWhere('status', 'completed') ?? $jobs->first();

        // Incident columns (review_priority/evidence_quality) only exist
        // after the incident-grouping migration; select them when present
        // so playback also works on databases that have not migrated yet.
        $columns = ['id', 'event_type', 'temporary_track_id', 'started_at_seconds', 'ended_at_seconds', 'review_status'];
        if (Schema::hasColumn('detection_events', 'review_priority')) {
            $columns[] = 'review_priority';
        }
        if (Schema::hasColumn('detection_events', 'evidence_quality')) {
            $columns[] = 'evidence_quality';
        }

        $events = $selectedJob
            ? DetectionEvent::where('analysis_job_id', $selectedJob->id)
                ->orderBy('started_at_seconds')
                ->get($columns)
            : collect();

        $fixturePath = storage_path("app/playback/{$videoAsset->id}/tracks.json");
        $hasOverlay = file_exists($fixturePath);

        return view('playback.show', compact('videoAsset', 'events', 'hasOverlay', 'jobs', 'selectedJob'));
    }

    public function tracks(VideoAsset $videoAsset)
    {
        $this->authorize('view', $videoAsset);
        $fixturePath = storage_path("app/playback/{$videoAsset->id}/tracks.json");
        if (! file_exists($fixturePath)) {
            return response()->json(['error' => 'Overlay data unavailable for this asset.'], 404);
        }
        $content = file_get_contents($fixturePath);

        return response($content, 200)
            ->header('Content-Type', 'application/json')
            ->header('Cache-Control', 'public, max-age=60')
            ->header('ETag', md5($content));
    }

    public function stream(VideoAsset $videoAsset, Request $request)
    {
        $this->authorize('view', $videoAsset);
        // VideoAsset stores the file as stored_filename under the local
        // disk's video_assets/ directory (there is no stored_path column).
        $relative = $videoAsset->stored_filename
            ? 'video_assets/'.$videoAsset->stored_filename
            : ($videoAsset->stored_path ?? null);
        if (! $relative) {
            abort(404);
        }
        $disk = Storage::disk('local');
        $fullPath = $disk->exists($relative) ? $disk->path($relative) : storage_path('app/'.$relative);
        if (! file_exists($fullPath) && $videoAsset->stored_filename) {
            $publicDisk = Storage::disk('public');
            $publicPath = $publicDisk->exists($relative) ? $publicDisk->path($relative) : storage_path('app/public/'.$relative);
            if (file_exists($publicPath)) {
                $fullPath = $publicPath;
            }
        }
        if (! file_exists($fullPath)) {
            abort(404);
        }
        $fileSize = filesize($fullPath);
        $range = $request->header('Range');
        $mime = 'video/mp4';
        if ($range) {
            $ranges = [0 => ['start' => 0, 'end' => null]];
            $rangeHeader = substr($range, 6);
            $rangesRaw = explode(',', $rangeHeader);
            $rangesParsed = [];
            foreach ($rangesRaw as $rangeStr) {
                $parts = explode('-', $rangeStr);
                $start = (int) trim($parts[0]);
                $end = isset($parts[1]) && $parts[1] !== '' ? (int) trim($parts[1]) : $fileSize - 1;
                $rangesParsed[$start] = ['start' => $start, 'end' => $end];
            }
            $start = (int) array_keys($rangesParsed)[0];
            $end = $rangesParsed[$start]['end'];
            $start = max(0, $start);
            $end = min($fileSize - 1, $end);
            $length = $end - $start + 1;
            $f = fopen($fullPath, 'rb');
            fseek($f, $start);
            $data = fread($f, $length);
            fclose($f);

            return response($data, 206)
                ->header('Content-Type', $mime)
                ->header('Accept-Ranges', 'bytes')
                ->header('Content-Range', "bytes $start-$end/$fileSize")
                ->header('Content-Length', $length)
                ->header('Cache-Control', 'public, max-age=300');
        }

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Accept-Ranges' => 'bytes',
        ]);
    }
}
