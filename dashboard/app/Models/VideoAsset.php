<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class VideoAsset extends Model
{
    use SoftDeletes;

    protected $fillable = ['exam_session_id', 'original_filename', 'stored_filename', 'mime_type', 'size_bytes', 'duration_seconds', 'width', 'height', 'fps', 'codec', 'checksum_sha256', 'validation_status', 'validation_error', 'uploaded_by'];

    protected $dates = ['deleted_at'];

    public function session()
    {
        return $this->belongsTo(ExamSession::class, 'exam_session_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function analysisJobs()
    {
        return $this->hasMany(AnalysisJob::class, 'video_asset_id');
    }

    public function linkedJobCount(): Attribute
    {
        return new Attribute(
            get: fn () => $this->analysisJobs()->count(),
            set: fn ($value) => null,
        );
    }

    /**
     * Relative path of the physical file on the local (private) disk.
     */
    public function physicalPath(): string
    {
        return 'video_assets/'.$this->stored_filename;
    }

    /**
     * True only when the physical file exists on the local disk, is
     * readable and is non-empty. A database record whose file is missing
     * (or empty) must not be treated as analyzable.
     */
    public function hasPhysicalFile(): bool
    {
        try {
            $disk = Storage::disk('local');

            return $this->stored_filename
                && $disk->exists($this->physicalPath())
                && $disk->size($this->physicalPath()) > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function isMissingPhysicalFile(): bool
    {
        return ! $this->hasPhysicalFile();
    }

    /**
     * Human-readable explanation with re-upload instructions for records
     * whose physical file is missing or empty.
     */
    public function missingFileReason(): string
    {
        return 'Physical video file is missing or empty on the server (expected: '
            .$this->physicalPath()
            .'). This video cannot be analyzed. An administrator can recover the original '
            .'recording in place via Recover file (Video Assets detail or Trash); '
            .'linked jobs, evidence and reviews are preserved.';
    }
}
