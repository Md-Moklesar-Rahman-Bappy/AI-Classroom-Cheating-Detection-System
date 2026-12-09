<?php

namespace App\Services\Incidents;

use App\Models\AnalysisJob;
use App\Models\DetectionEvent;
use App\Models\IncidentGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EventGroupingService
{
    public function __construct(
        private EvidenceQualityService $quality = new EvidenceQualityService,
        private IncidentPriorityService $priority = new IncidentPriorityService,
        private BestEvidenceSelector $bestEvidence = new BestEvidenceSelector,
    ) {}

    public function gapSeconds(): float
    {
        return (float) (config('incidents.group_gap_seconds') ?: env('INCIDENT_GROUP_GAP_SECONDS', 30));
    }

    /**
     * Group a job's raw events into reviewable incidents. Original events
     * and their review fields are preserved; only additive grouping columns
     * are written. Re-running is idempotent via grouping_key.
     */
    public function groupJob(AnalysisJob $job): int
    {
        if (! Schema::hasTable('incident_groups') || ! Schema::hasColumn('detection_events', 'incident_group_id')) {
            return 0;
        }

        $events = DetectionEvent::where('analysis_job_id', $job->id)
            ->with('evidences')
            ->orderByRaw('COALESCE(started_at_seconds, started_at_frame / 10.0, 0) ASC')
            ->orderBy('started_at_frame')
            ->orderBy('id')
            ->get();

        $groups = [];
        $lastIndexByKey = [];
        foreach ($events as $event) {
            $trackRole = $event->event_type === 'D3' ? 0 : (int) $event->temporary_track_id;
            $time = $this->eventTime($event);
            $groupKey = $event->event_type.'|'.$trackRole;
            // Consider the most recent group for this (type, track) rather
            // than only the immediately preceding group, so interleaved
            // A-B-A sequences do not split one episode into two incidents.
            $lastIndex = $lastIndexByKey[$groupKey] ?? -1;
            $sameEpisode = $lastIndex >= 0
                && $groups[$lastIndex]['event_type'] === $event->event_type
                && $groups[$lastIndex]['track_role'] === $trackRole
                && $time !== null
                && ($time - $groups[$lastIndex]['last_time']) <= $this->gapSeconds();
            if (! $sameEpisode) {
                $groups[] = [
                    'event_type' => $event->event_type,
                    'track_role' => $trackRole,
                    'track_id' => $event->event_type === 'D3' ? null : $event->temporary_track_id,
                    'events' => [],
                    'last_time' => $time ?? 0.0,
                ];
                $lastIndex = count($groups) - 1;
            }
            $lastIndexByKey[$groupKey] = $lastIndex;
            $groups[$lastIndex]['events'][] = $event;
            if ($time !== null) {
                $groups[$lastIndex]['last_time'] = $time;
            }
        }

        $created = 0;
        DB::transaction(function () use ($job, $groups, &$created) {
            foreach ($groups as $group) {
                $members = collect($group['events']);
                $first = $members[0];
                $key = hash('sha256', implode('|', [
                    IncidentGroup::CONFIG_VERSION,
                    $job->id,
                    $group['event_type'],
                    (string) ($group['track_id'] ?? 0),
                    (string) $first->id,
                    (string) ($first->started_at_frame ?? ''),
                ]));

                $qualities = [];
                $hasEvidence = false;
                foreach ($members as $member) {
                    $count = $member->evidences->count();
                    $qualities[] = $this->quality->forEvent($member, $count);
                    $hasEvidence = $hasEvidence || $count > 0 || (bool) $member->evidence_available;
                }
                $groupQuality = $this->quality->bestOf($qualities);
                $classification = $this->priority->classify(
                    $group['event_type'], $groupQuality, $hasEvidence, count($members)
                );

                $allEvidences = $members->flatMap(fn ($m) => $m->evidences);
                $best = $this->bestEvidence->select(
                    $allEvidences,
                    $first->started_at_frame !== null ? (int) $first->started_at_frame : null,
                    ($last = $members[count($members) - 1])->ended_at_frame !== null
                        ? (int) $last->ended_at_frame
                        : ($last->started_at_frame !== null ? (int) $last->started_at_frame : null)
                );

                $reviewStatuses = $members->pluck('review_status')->all();
                $reviewedCount = count(array_filter($reviewStatuses, fn ($s) => $s !== 'pending'));
                $derivedReviewStatus = $reviewedCount === 0
                    ? 'pending'
                    : ($reviewedCount === count($members) ? 'reviewed' : 'partially_reviewed');

                $incident = IncidentGroup::updateOrCreate(
                    ['grouping_key' => $key],
                    [
                        'exam_session_id' => $job->exam_session_id ?? $first->exam_session_id,
                        'analysis_job_id' => $job->id,
                        'event_type' => $group['event_type'],
                        'temporary_track_id' => $group['track_id'],
                        'grouping_config_version' => IncidentGroup::CONFIG_VERSION,
                        'started_at_frame' => $first->started_at_frame,
                        'ended_at_frame' => $members[count($members) - 1]->ended_at_frame ?? $members[count($members) - 1]->started_at_frame,
                        'started_at_seconds' => $first->started_at_seconds,
                        'ended_at_seconds' => $members[count($members) - 1]->ended_at_seconds ?? $members[count($members) - 1]->started_at_seconds,
                        'raw_event_count' => count($members),
                        'evidence_quality' => $groupQuality,
                        'review_priority' => $classification['priority'],
                        'priority_reasons' => $classification['reasons'],
                        'best_evidence_id' => $best?->id,
                        'review_status' => $derivedReviewStatus,
                    ]
                );
                $created++;

                foreach ($members as $idx => $member) {
                    $memberClassification = $this->priority->classify(
                        $member->event_type,
                        $qualities[$idx],
                        $member->evidences->count() > 0 || (bool) $member->evidence_available,
                        1
                    );
                    DetectionEvent::where('id', $member->id)->update([
                        'incident_group_id' => $incident->id,
                        'evidence_quality' => $qualities[$idx],
                        'review_priority' => $memberClassification['priority'],
                        'priority_reasons' => $memberClassification['reasons'],
                        'grouping_config_version' => IncidentGroup::CONFIG_VERSION,
                    ]);
                }
            }
        });

        return $created;
    }

    private function eventTime(DetectionEvent $event): ?float
    {
        if ($event->started_at_seconds !== null) {
            return (float) $event->started_at_seconds;
        }
        if ($event->started_at_frame !== null) {
            return (int) $event->started_at_frame / 10.0;
        }

        return null;
    }
}
