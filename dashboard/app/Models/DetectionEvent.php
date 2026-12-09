<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DetectionEvent extends Model
{
    use SoftDeletes;

    protected $fillable = ['exam_session_id', 'analysis_job_id', 'remote_event_id', 'model_version_id', 'source_type', 'temporary_track_id', 'event_type', 'event_status', 'started_at_frame', 'ended_at_frame', 'started_at_seconds', 'ended_at_seconds', 'confidence', 'rule_score', 'evidence_available', 'review_status', 'reviewed_by', 'reviewed_at', 'reviewer_note', 'archived_at', 'trigger_frame_number', 'trigger_timestamp', 'last_detection_frame_number', 'last_detection_timestamp', 'last_detection_bbox_json', 'absence_processed_frames', 'absence_source_frames_json', 'bbox_format', 'processed_frame_width', 'processed_frame_height', 'source_frame_width', 'source_frame_height', 'temporal_status', 'trigger_sha256', 'last_detected_sha256', 'evidence_integrity_status', 'evidence_completeness_status', 'missing_frame_reason', 'suppressed_duplicate_count', 'track_generation', 'association_confidence', 'reassociation_reason', 'incident_group_id', 'evidence_quality', 'review_priority', 'priority_reasons', 'grouping_config_version'];

    public const EVENT_CODES = ['D1', 'D2', 'D3', 'B1', 'B2', 'B3', 'B4', 'B5', 'S1', 'S2', 'S3'];

    public const CATEGORY_MAP = ['D1' => 'detection', 'D2' => 'detection', 'D3' => 'detection', 'B1' => 'behavior', 'B2' => 'behavior', 'B3' => 'behavior', 'B4' => 'behavior', 'B5' => 'behavior', 'S1' => 'system', 'S2' => 'system', 'S3' => 'system'];

    /** D3 is informational and S3 diagnostic; neither is a suspicious incident. */
    public const INFORMATIONAL_CODES = ['D3', 'S1'];

    public const DIAGNOSTIC_CODES = ['S3', 'S2'];

    public function getEventCategoryAttribute(): string
    {
        return self::CATEGORY_MAP[$this->event_type] ?? 'unknown';
    }

    protected $casts = ['evidence_available' => 'boolean', 'reviewed_at' => 'datetime', 'priority_reasons' => 'array'];

    public function incidentGroup()
    {
        return $this->belongsTo(IncidentGroup::class, 'incident_group_id');
    }

    public function reviewDecisions()
    {
        return $this->hasMany(ReviewDecision::class, 'detection_event_id');
    }

    public function job()
    {
        return $this->belongsTo(AnalysisJob::class, 'analysis_job_id');
    }

    public function analysisJob()
    {
        return $this->belongsTo(AnalysisJob::class, 'analysis_job_id');
    }

    public function evidences()
    {
        return $this->hasMany(EventEvidence::class, 'detection_event_id');
    }

    public function evidence()
    {
        return $this->hasMany(EventEvidence::class, 'detection_event_id');
    }

    public function session()
    {
        return $this->belongsTo(ExamSession::class, 'exam_session_id');
    }

    public function modelVersion()
    {
        return $this->belongsTo(ModelVersion::class, 'model_version_id');
    }
}
