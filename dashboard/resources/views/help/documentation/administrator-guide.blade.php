<div class="alert alert-warning" role="note">
    <i class="bi bi-shield-lock me-2" aria-hidden="true"></i>
    Restricted documentation: this guide is available only to system and exam administrators.
    Do not share its contents, credentials or internal configuration outside authorized staff.
</div>

<h2 class="h4 fw-bold mt-4">Roles at a glance</h2>
<div class="table-responsive">
    <table class="table table-hover align-middle mb-4">
        <caption class="visually-hidden">What each role is broadly permitted to do</caption>
        <thead class="table-light">
            <tr>
                <th scope="col">Role</th>
                <th scope="col">Typical access</th>
            </tr>
        </thead>
        <tbody>
            <tr><th scope="row">System administrator</th><td>Everything, including users, security centre, trash permanent deletion and model management.</td></tr>
            <tr><th scope="row">Exam administrator</th><td>Rooms, sessions, cameras, uploads, jobs, reports, metrics and trash restore.</td></tr>
            <tr><th scope="row">Invigilator</th><td>Monitoring, evidence, reports and metrics.</td></tr>
            <tr><th scope="row">Reviewer</th><td>Event and incident review decisions, evidence and reports.</td></tr>
            <tr><th scope="row">Auditor</th><td>Read-only audit logs, evidence, reports and metrics.</td></tr>
        </tbody>
    </table>
</div>

<h2 class="h4 fw-bold mt-4">Service checks when jobs stall</h2>
<ul>
    <li class="mb-2"><strong>Queue worker:</strong> confirm the Laravel queue worker service is running; jobs stuck in pending are the classic symptom of a stopped worker.</li>
    <li class="mb-2"><strong>AI service:</strong> confirm the FastAPI service is healthy and reachable from the dashboard before retrying jobs.</li>
    <li class="mb-2"><strong>Storage:</strong> confirm uploaded video files exist, are readable and are not empty. Missing files fail jobs before submission and leave no Remote Job ID.</li>
    <li class="mb-2"><strong>Identifiers:</strong> always capture the dashboard job ID, Remote Job ID and correlation ID, plus the failure reason and timestamps, before escalating.</li>
</ul>

<h2 class="h4 fw-bold mt-4">Users, models and audit</h2>
<ul>
    <li class="mb-2">User accounts and role assignment are system-administrator only. Prefer assigning the least role that lets a person do their job.</li>
    <li class="mb-2">Only active model versions should be offered for new jobs. A model linked to jobs cannot be deleted.</li>
    <li class="mb-2">Audit logs record sensitive views and actions (reports, evidence, incidents, trash, security). Check them when investigating access questions; never edit them by hand.</li>
    <li class="mb-2">The Security Centre (system administrator only) handles blocked login sources.</li>
</ul>

<h2 class="h4 fw-bold mt-4">Trash guardrails</h2>
<p class="text-muted">
    Restores are available to system and exam administrators. Permanent deletion from Trash
    is system-administrator only and irreversible &mdash; verify the record, its linked jobs
    and any retention requirements before using it.
</p>
