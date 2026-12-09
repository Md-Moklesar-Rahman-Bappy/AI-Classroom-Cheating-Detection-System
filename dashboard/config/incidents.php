<?php

return [
    // Max gap (seconds) between same-type/same-track raw events in one incident.
    'group_gap_seconds' => env('INCIDENT_GROUP_GAP_SECONDS', 30),
];
