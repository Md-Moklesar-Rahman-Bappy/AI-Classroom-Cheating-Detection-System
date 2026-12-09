<h2 class="h4 fw-bold">Start with the job page</h2>
<p class="text-muted">
    For any analysis problem, open the analysis job and note its status, failure reason,
    dashboard job ID, Remote Job ID, correlation ID and timestamps. Those five facts answer
    most support questions and protect you from guessing.
</p>

<h2 class="h4 fw-bold mt-4">Job stuck in pending or queued</h2>
<ul>
    <li>The queue worker is probably not running. Ask an administrator to check the worker service.</li>
    <li>Confirm the job has not already been cancelled or failed on the remote side; use Sync after the AI service is healthy.</li>
</ul>

<h2 class="h4 fw-bold mt-4">Job failed</h2>
<ul>
    <li>Read the failure reason first &mdash; missing, unreadable or empty video files are common causes.</li>
    <li>If there is no Remote Job ID, the job never reached the AI service; fix the file or service first, then retry.</li>
    <li>Retry (system or exam administrator) creates a new job; keep the old job ID for traceability.</li>
</ul>

<h2 class="h4 fw-bold mt-4">403 Forbidden everywhere</h2>
<p class="text-muted">
    Your role does not cover that module. Restricted links are hidden on the Help page for
    exactly this reason. Ask an administrator to confirm your assigned role; do not share
    accounts to work around it.
</p>

<h2 class="h4 fw-bold mt-4">No events, no evidence, or low evidence quality</h2>
<ul>
    <li>A completed job can legitimately produce zero events.</li>
    <li>Evidence quality reflects attached evidence, confidence and observation duration; low or insufficient quality lowers review priority by design.</li>
    <li>If evidence was generated but not synchronized, note the job and event IDs and escalate with the correlation ID.</li>
</ul>

<h2 class="h4 fw-bold mt-4">Live preview unavailable</h2>
<ul>
    <li>Confirm monitoring is still running for that session (only one source at a time).</li>
    <li>Confirm the source is reachable and the AI service reports the session healthy.</li>
    <li>Restarting monitoring requires the invigilator role or above.</li>
</ul>

<h2 class="h4 fw-bold mt-4">Escalating a bug</h2>
<p class="text-muted">
    Use Report a Bug on the Help page and include: steps to reproduce, your role, job ID,
    Remote Job ID, correlation ID, timestamps, and what you expected versus what happened.
    Never include passwords, camera credentials, tokens or personal student data.
</p>
