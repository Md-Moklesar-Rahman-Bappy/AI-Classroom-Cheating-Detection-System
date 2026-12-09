<?php

namespace App\Services\Incidents;

class IncidentPriorityService
{
    /**
     * Review priority = "review sooner". It is NOT a cheating probability
     * or score and must never be presented as one. D3 (informational) and
     * S3 (diagnostic) are always low; B4 (experimental) is capped at medium.
     *
     * @return array{priority: string, reasons: array<int, string>}
     */
    public function classify(string $eventType, string $evidenceQuality, bool $hasEvidence, int $rawCount = 1): array
    {
        if ($eventType === 'D3') {
            return ['priority' => 'low', 'reasons' => ['informational_scene_observation']];
        }
        if ($eventType === 'S3') {
            return ['priority' => 'low', 'reasons' => ['diagnostic_tracking_state']];
        }
        if (in_array($eventType, ['D1', 'S1', 'S2'], true)) {
            return ['priority' => 'low', 'reasons' => ['normal_or_insufficient_evidence']];
        }
        if (! $hasEvidence || $evidenceQuality === 'insufficient') {
            return ['priority' => 'low', 'reasons' => ['insufficient_evidence']];
        }
        if ($eventType === 'B4') {
            return ['priority' => 'medium', 'reasons' => ['experimental_seat_departure_capped']];
        }
        if ($evidenceQuality === 'high') {
            $reasons = ['high_evidence_quality'];
            if ($rawCount > 1) {
                $reasons[] = 'repeated_supporting_observations';
            }

            return ['priority' => 'high', 'reasons' => $reasons];
        }
        if ($evidenceQuality === 'medium') {
            return ['priority' => 'medium', 'reasons' => ['medium_evidence_quality']];
        }

        return ['priority' => 'low', 'reasons' => ['low_evidence_quality']];
    }
}
