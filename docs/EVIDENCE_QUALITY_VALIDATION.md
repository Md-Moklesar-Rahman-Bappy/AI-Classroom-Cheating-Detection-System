# Evidence Quality Validation

`EvidenceQualityService::forEvent(event, evidenceCount)`:

| Quality | Rule |
|---|---|
| high | evidence present **and** confidence ≥0.60 **and** duration ≥2s |
| medium | evidence present **and** (confidence ≥0.40 **or** duration ≥1s) |
| low | evidence present but neither above; or no evidence but duration ≥2s |
| insufficient | no evidence and duration <2s/unknown |

Duration uses seconds when present, else frames/10 (processed-fps proxy,
documented approximation). Group quality = best member quality.
Detector confidence is one input; quality is **not** confidence and not a
probability of misconduct. Best-evidence selection is validated in
`IncidentGroupingTest` (checksummed, in-window evidence is stored as
`best_evidence_id`).

Limitation: sync does not persist orientation landmark quality per event, so
"landmark availability/occlusion" inputs are proxied by evidence presence and
duration rather than measured directly. Recorded as future work, not faked.
