<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReviewDecision extends Model
{
    public $timestamps = false;

    protected $fillable = ['detection_event_id', 'exam_session_id', 'reviewed_by', 'decision', 'note', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function event()
    {
        return $this->belongsTo(DetectionEvent::class, 'detection_event_id');
    }

    public function detectionEvent()
    {
        return $this->event();
    }

    public function session()
    {
        return $this->belongsTo(ExamSession::class, 'exam_session_id');
    }

    public function examSession()
    {
        return $this->session();
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
