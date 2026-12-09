<?php

namespace App\Services\Incidents;

use App\Models\DetectionEvent;

class EvidenceQualityService
{
    public const RANK = ['insufficient' => 0, 'low' => 1, 'medium' => 2, 'high' => 3];

    /**
     * Temporal evidence quality (observable support), distinct from the
     * YOLO detector confidence. Deterministic and explainable; no
     * probability is produced.
     */
    public function forEvent(DetectionEvent $event, int $evidenceCount): string
    {
        $duration = $this->durationSeconds($event);
        $confidence = $event->confidence !== null ? (float) $event->confidence : null;
        $hasEvidence = $evidenceCount > 0 || (bool) $event->evidence_available;

        if (! $hasEvidence) {
            return $duration !== null && $duration >= 2.0 ? 'low' : 'insufficient';
        }
        if ($confidence !== null && $confidence >= 0.6 && $duration !== null && $duration >= 2.0) {
            return 'high';
        }
        if (($confidence !== null && $confidence >= 0.4) || ($duration !== null && $duration >= 1.0)) {
            return 'medium';
        }

        return 'low';
    }

    public function bestOf(array $qualities): string
    {
        $best = 'insufficient';
        foreach ($qualities as $quality) {
            if ((self::RANK[$quality] ?? 0) > (self::RANK[$best] ?? 0)) {
                $best = $quality;
            }
        }

        return $best;
    }

    public function durationSeconds(DetectionEvent $event): ?float
    {
        if ($event->started_at_seconds !== null && $event->ended_at_seconds !== null) {
            return max(0.0, (float) $event->ended_at_seconds - (float) $event->started_at_seconds);
        }
        if ($event->started_at_frame !== null && $event->ended_at_frame !== null) {
            return max(0.0, ((int) $event->ended_at_frame - (int) $event->started_at_frame) / 10.0);
        }

        return null;
    }
}
