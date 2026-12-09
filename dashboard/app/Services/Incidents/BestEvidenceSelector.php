<?php

namespace App\Services\Incidents;

use App\Models\EventEvidence;

class BestEvidenceSelector
{
    /**
     * Score evidence frames by integrity, resolution and proximity to the
     * incident window. The first frame is never chosen by default.
     */
    public function score(EventEvidence $evidence, ?int $incidentStartFrame = null, ?int $incidentEndFrame = null): float
    {
        $score = 0.0;
        if (! empty($evidence->checksum_sha256)) {
            $score += 3.0;
        }
        if ($evidence->file_type === 'snapshot') {
            $score += 1.0;
        }
        $area = ((int) ($evidence->width ?? 0)) * ((int) ($evidence->height ?? 0));
        $score += min(3.0, $area / 100000.0);
        if ($evidence->frame_number !== null && $incidentStartFrame !== null && $incidentEndFrame !== null) {
            if ((int) $evidence->frame_number >= $incidentStartFrame && (int) $evidence->frame_number <= $incidentEndFrame) {
                $score += 2.0;
            } else {
                $distance = min(
                    abs((int) $evidence->frame_number - $incidentStartFrame),
                    abs((int) $evidence->frame_number - $incidentEndFrame)
                );
                $score -= min(2.0, $distance / 100.0);
            }
        }

        return $score;
    }

    public function select(iterable $evidences, ?int $incidentStartFrame = null, ?int $incidentEndFrame = null): ?EventEvidence
    {
        $best = null;
        $bestScore = null;
        foreach ($evidences as $evidence) {
            $score = $this->score($evidence, $incidentStartFrame, $incidentEndFrame);
            if ($bestScore === null || $score > $bestScore) {
                $best = $evidence;
                $bestScore = $score;
            }
        }

        return $best;
    }
}
