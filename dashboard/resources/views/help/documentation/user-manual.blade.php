<h2 class="h4 fw-bold">What this system does</h2>
<p class="text-muted">
    The AI Classroom system records examination sessions, analyses recordings (or live
    sources) with an AI service, groups detections into incidents, and presents evidence
    for human review. AI alerts indicate observable events that require human review;
    an alert is not proof of academic misconduct.
</p>

<h2 class="h4 fw-bold mt-4">Recorded-video workflow</h2>
<ol>
    <li class="mb-2">
        <strong>Create an exam room, then an exam session</strong> in that room.
        Jobs and uploads belong to a session.
    </li>
    <li class="mb-2">
        <strong>Upload the examination video</strong> to the correct session and wait for
        validation. A video linked to analysis jobs cannot be deleted.
    </li>
    <li class="mb-2">
        <strong>Create an analysis job</strong> with the session, video and an active model
        version (system or exam administrator). Note the dashboard job ID and, once submitted,
        the Remote Job ID and correlation ID on the job page.
    </li>
    <li class="mb-2">
        <strong>Monitor the job.</strong> Pending means queued; check the failure reason if a
        job fails. Sync refreshes remote status. Retry creates a new job for failed or cancelled
        jobs (system or exam administrator).
    </li>
    <li class="mb-2">
        <strong>Review incidents first.</strong> The default incident queue shows unreviewed
        high and medium priority incidents. Open an incident to see its grouped events, best
        evidence and evidence quality, then record a human decision.
    </li>
    <li class="mb-2">
        <strong>Read the report.</strong> Reports summarise each job; completed jobs can be
        downloaded as PDF. Failed jobs remain listed with their failure reason.
    </li>
</ol>

<h2 class="h4 fw-bold mt-4">Events, grouping and priority</h2>
<p class="text-muted">
    Detection events (for example D1/D2 detections and B-series behaviour observations)
    are grouped into incidents by event type, temporary track and temporal proximity.
    Review priority is a review order driven mainly by evidence quality and event type;
    it is never a probability of cheating. B4 Possible Seat Departure is experimental,
    capped at medium priority, and never fires from tracking loss alone.
</p>

<h2 class="h4 fw-bold mt-4">Live monitoring</h2>
<p class="text-muted">
    Register a camera source, choose a session and source type, then start monitoring.
    Only one source is monitored at a time. Starting and stopping require the invigilator
    role or above. If the preview fails, check session health and source reachability first.
</p>

<h2 class="h4 fw-bold mt-4">Trash and restore</h2>
<p class="text-muted">
    Deleted records are soft-deleted first. System and exam administrators can restore
    eligible records from Trash; permanent deletion is restricted to system administrators.
</p>
