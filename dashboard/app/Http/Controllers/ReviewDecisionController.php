<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Models\DetectionEvent;
use App\Models\ReviewDecision;
use Illuminate\Http\Request;

class ReviewDecisionController extends Controller
{
    public function store(Request $request, DetectionEvent $detectionEvent)
    {
        $request->validate(['decision' => 'required|in:confirmed_suspicious,dismissed_normal,needs_further_review', 'note' => 'nullable|string|max:500']);
        if (! auth()->user()->hasAnyRole(['reviewer', 'system_admin', 'exam_admin'])) {
            abort(403);
        }
        $decision = ReviewDecision::create(['detection_event_id' => $detectionEvent->id, 'exam_session_id' => $detectionEvent->exam_session_id, 'reviewed_by' => auth()->id(), 'decision' => $request->decision, 'note' => $request->note]);
        $detectionEvent->update(['review_status' => $request->decision, 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'reviewer_note' => $request->note]);

        $incident = $detectionEvent->incidentGroup;
        if ($incident) {
            $statuses = $incident->events()->pluck('review_status')->all();
            $reviewedCount = count(array_filter($statuses, fn ($s) => $s !== 'pending'));
            $incident->update(['review_status' => $reviewedCount === 0 ? 'pending' : ($reviewedCount === count($statuses) ? 'reviewed' : 'partially_reviewed')]);
        }

        AuditHelper::log('event_reviewed', 'detection_event', (string) $detectionEvent->id, 'success', ['decision' => $request->decision, 'review_decision_id' => $decision->id, 'incident_group_id' => $incident?->id]);

        if ($request->boolean('from_review_center')) {
            $tab = $request->input('tab', 'smart');
            if (! in_array($tab, ReviewCenterController::TABS, true)) {
                $tab = 'smart';
            }

            return redirect()->route('reviews.index', ['tab' => $tab])->with('success', 'Decision recorded');
        }

        return redirect()->route('detection-events.show', $detectionEvent)->with('success', 'Decision recorded');
    }
}
