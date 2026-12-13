<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Models\ExamSession;
use App\Models\VideoAsset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VideoAssetController extends Controller
{
    public function index(Request $request)
    {
        $query = VideoAsset::with('session');
        if ($request->boolean('trashed')) {
            $query = VideoAsset::onlyTrashed()->with('session');
        }
        $assets = $query->latest()->paginate(10)->withQueryString();
        $canViewPlayback = auth()->user()->hasAnyRole(['system_admin', 'exam_admin', 'invigilator', 'reviewer']);

        return view('video-assets.index', compact('assets', 'canViewPlayback'));
    }

    public function create()
    {
        $sessions = ExamSession::all();

        return view('video-assets.create', compact('sessions'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'exam_session_id' => 'required|exists:exam_sessions,id',
            'video' => 'required|file|mimes:mp4,avi,mov,mkv|max:512000',
        ]);
        $file = $request->file('video');
        $mime = $file->getMimeType();
        $allowedMimes = ['video/mp4', 'video/avi', 'video/quicktime', 'video/x-msvideo', 'video/x-matroska'];
        if (! in_array($mime, $allowedMimes) && ! str_starts_with($mime, 'video/')) {
            return back()->withErrors(['video' => 'Invalid video MIME: '.$mime])->withInput();
        }
        $stored = Str::uuid().'.'.$file->getClientOriginalExtension();
        $path = $file->storeAs('video_assets', $stored, 'local');
        if (! $path) {
            return back()->withErrors(['video' => 'Failed to store file'])->withInput();
        }
        // Validate not empty - use file getSize for fake files
        if ($file->getSize() === 0) {
            Storage::disk('local')->delete($path);

            return back()->withErrors(['video' => 'Empty file'])->withInput();
        }
        $asset = VideoAsset::create([
            'exam_session_id' => $request->exam_session_id,
            'original_filename' => $file->getClientOriginalName(),
            'stored_filename' => $stored,
            'mime_type' => $mime,
            'size_bytes' => $file->getSize(),
            'checksum_sha256' => hash_file('sha256', $file->getRealPath()) ?: null,
            'validation_status' => 'valid',
            'uploaded_by' => auth()->id(),
        ]);
        AuditHelper::log('video_uploaded', 'video_asset', (string) $asset->id, 'success', ['original' => $asset->original_filename, 'size' => $asset->size_bytes]);
        $this->cleanAbandoned();

        return redirect()->route('video-assets.index')->with('success', 'Video uploaded (ID '.$asset->id.')');
    }

    public function show(VideoAsset $videoAsset)
    {
        return view('video-assets.show', compact('videoAsset'));
    }

    public function edit(VideoAsset $videoAsset)
    {
        $sessions = ExamSession::all();

        return view('video-assets.edit', compact('videoAsset', 'sessions'));
    }

    public function update(Request $request, VideoAsset $videoAsset)
    {
        $request->validate([
            'exam_session_id' => 'required|exists:exam_sessions,id',
            'original_filename' => 'nullable|string|max:255',
            'validation_status' => 'nullable|in:pending,valid,invalid',
        ]);
        $videoAsset->update([
            'exam_session_id' => $request->exam_session_id,
            'original_filename' => $request->original_filename ?? $videoAsset->original_filename,
            'validation_status' => $request->validation_status ?? $videoAsset->validation_status,
        ]);
        AuditHelper::log('video_updated', 'video_asset', (string) $videoAsset->id, 'success');

        return redirect()->route('video-assets.index')->with('success', 'Updated');
    }

    public function destroy(VideoAsset $videoAsset)
    {
        if ($videoAsset->analysisJobs()->exists()) {
            AuditHelper::log('video_delete_blocked', 'video_asset', (string) $videoAsset->id, 'failure', [
                'reason' => 'linked_jobs_exist',
                'linked_count' => $videoAsset->analysisJobs()->count(),
            ]);

            return back()->withErrors(['video' => 'Cannot delete video with linked jobs (count: '.$videoAsset->analysisJobs()->count().')']);
        }
        $id = $videoAsset->id;
        $videoAsset->delete();
        AuditHelper::log('video_deleted', 'video_asset', (string) $id, 'success', [
            'filename' => $videoAsset->original_filename,
        ]);

        return redirect()->route('video-assets.index')->with('success', 'Deleted (soft)');
    }

    /**
     * Recovery page for an asset whose physical file is missing. Works for
     * soft-deleted assets too (implicit binding would 404 on those), which
     * is exactly the state of the historical missing-file records.
     */
    public function recoverPage($id)
    {
        $videoAsset = VideoAsset::withTrashed()->findOrFail($id);
        $this->authorize('update', $videoAsset);

        return view('video-assets.recover', compact('videoAsset'));
    }

    /**
     * Safe in-place recovery of a missing physical video file.
     *
     * The historical record (and every linked job/evidence/review) is
     * preserved: the verified file is written to the asset's original
     * stored path, never to a new asset. Replacement is refused when a
     * physical file already exists. Identity of the replacement is proven
     * against the recorded SHA-256 checksum when one exists; legacy
     * records without a checksum must match the recorded byte size
     * exactly and the recovery is audit-logged as unverified-by-checksum.
     */
    public function replaceFile(Request $request, $id)
    {
        $videoAsset = VideoAsset::withTrashed()->findOrFail($id);
        $this->authorize('update', $videoAsset);

        if (! $videoAsset->isMissingPhysicalFile()) {
            return back()->withErrors(['video' => 'Physical file already present for this asset. Replacement is refused so a valid historical video can never be overwritten.']);
        }

        $request->validate([
            'video' => 'required|file|mimes:mp4,avi,mov,mkv|max:512000',
        ]);
        $file = $request->file('video');
        $mime = $file->getMimeType();
        $allowedMimes = ['video/mp4', 'video/avi', 'video/quicktime', 'video/x-msvideo', 'video/x-matroska'];
        if (! in_array($mime, $allowedMimes) && ! str_starts_with($mime, 'video/')) {
            return back()->withErrors(['video' => 'Invalid video MIME: '.$mime]);
        }
        if ($file->getSize() === 0) {
            return back()->withErrors(['video' => 'Empty file']);
        }

        $checksum = hash_file('sha256', $file->getRealPath()) ?: null;
        $checksumVerified = false;
        if ($videoAsset->checksum_sha256) {
            if (! $checksum || ! hash_equals(strtolower($videoAsset->checksum_sha256), strtolower($checksum))) {
                AuditHelper::log('video_recovery_checksum_mismatch', 'video_asset', (string) $videoAsset->id, 'failure', [
                    'expected_checksum_prefix' => substr((string) $videoAsset->checksum_sha256, 0, 12),
                    'actual_checksum_prefix' => $checksum ? substr($checksum, 0, 12) : null,
                ]);

                return back()->withErrors(['video' => 'Uploaded file checksum does not match the checksum recorded for this asset. Recovery refused; nothing was changed. Upload the original recording.']);
            }
            $checksumVerified = true;
        } elseif ($videoAsset->size_bytes > 0 && (int) $file->getSize() !== (int) $videoAsset->size_bytes) {
            AuditHelper::log('video_recovery_size_mismatch', 'video_asset', (string) $videoAsset->id, 'failure', [
                'recorded_size' => (int) $videoAsset->size_bytes,
                'uploaded_size' => (int) $file->getSize(),
            ]);

            return back()->withErrors(['video' => 'Uploaded file size does not match the size recorded for this asset (no checksum was recorded). Recovery refused; nothing was changed. Upload the original recording.']);
        }

        $disk = Storage::disk('local');
        $tempStored = 'video_assets/.recover-'.Str::uuid().'.tmp';
        $disk->putFileAs('video_assets', $file, basename($tempStored));
        try {
            $disk->move($tempStored, $videoAsset->physicalPath());
        } catch (\Throwable $e) {
            $disk->delete($tempStored);
            AuditHelper::log('video_recovery_write_failed', 'video_asset', (string) $videoAsset->id, 'failure', ['error' => $e->getMessage()]);

            return back()->withErrors(['video' => 'Failed to store recovered file. Nothing was changed.']);
        }

        $writtenChecksum = hash_file('sha256', $disk->path($videoAsset->physicalPath())) ?: null;
        if ($checksum && $writtenChecksum && strtolower($writtenChecksum) !== strtolower($checksum)) {
            $disk->delete($videoAsset->physicalPath());
            AuditHelper::log('video_recovery_write_checksum_failed', 'video_asset', (string) $videoAsset->id, 'failure', []);

            return back()->withErrors(['video' => 'Stored file failed checksum verification and was removed. Nothing was changed.']);
        }

        $wasTrashed = $videoAsset->trashed();
        $hadChecksum = (bool) $videoAsset->checksum_sha256;
        DB::transaction(function () use ($videoAsset, $file, $checksum, $mime, $wasTrashed) {
            $videoAsset->update([
                'mime_type' => $mime,
                'size_bytes' => $file->getSize(),
                'checksum_sha256' => $checksum,
                'validation_status' => 'valid',
                'validation_error' => null,
            ]);
            if ($wasTrashed) {
                $videoAsset->restore();
            }
        });

        AuditHelper::log('video_file_recovered', 'video_asset', (string) $videoAsset->id, 'success', [
            'checksum_verified' => $checksumVerified,
            'checksum_previously_absent' => ! $hadChecksum,
            'was_trashed' => $wasTrashed,
            'linked_jobs_including_trashed' => $videoAsset->analysisJobs()->withTrashed()->count(),
            'size_bytes' => (int) $file->getSize(),
        ]);

        return redirect()->route('video-assets.show', $videoAsset)
            ->with('success', 'Video file recovered for this asset. Linked jobs and history were preserved.');
    }

    public function restore($id)
    {
        $v = VideoAsset::onlyTrashed()->findOrFail($id);
        $v->restore();
        AuditHelper::log('video_restored', 'video_asset', (string) $id);

        return back()->with('success', 'Video restored');
    }

    private function cleanAbandoned(): void
    {
        try {
            $files = Storage::disk('local')->files('video_assets');
            foreach ($files as $f) {
                $path = Storage::disk('local')->path($f);
                if (file_exists($path) && time() - filemtime($path) > 3600) {
                    $basename = basename($f);
                    if (! VideoAsset::where('stored_filename', $basename)->exists()) {
                        Storage::disk('local')->delete($f);
                    }
                }
            }
        } catch (\Throwable $e) {
        }
    }
}
