<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IncidentGroup extends Model
{
    public const CONFIG_VERSION = 'incident-grouping-v1';

    protected $fillable = [
        'exam_session_id', 'analysis_job_id', 'event_type', 'temporary_track_id',
        'grouping_key', 'grouping_config_version', 'started_at_frame', 'ended_at_frame',
        'started_at_seconds', 'ended_at_seconds', 'raw_event_count', 'evidence_quality',
        'review_priority', 'priority_reasons', 'best_evidence_id', 'review_status',
    ];

    protected $casts = ['priority_reasons' => 'array'];

    public function job()
    {
        return $this->belongsTo(AnalysisJob::class, 'analysis_job_id');
    }

    public function session()
    {
        return $this->belongsTo(ExamSession::class, 'exam_session_id');
    }

    public function events()
    {
        return $this->hasMany(DetectionEvent::class, 'incident_group_id');
    }

    public function bestEvidence()
    {
        return $this->belongsTo(EventEvidence::class, 'best_evidence_id');
    }
}
