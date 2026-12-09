<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Models\User;
use App\Models\VideoAsset;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class HelpController extends Controller
{
    private const ADMIN_ROLES = ['system_admin', 'exam_admin'];

    private const EVIDENCE_ROLES = ['system_admin', 'exam_admin', 'invigilator', 'reviewer', 'auditor'];

    public function index(): View
    {
        $user = auth()->user();
        $modules = $this->moduleCatalog($user);
        $guides = $this->featureGuides($modules);
        $documents = $this->visibleDocumentation($user);
        $steps = $this->gettingStartedSteps($modules);
        $faqs = $this->faqs();
        $troubleshooting = $this->troubleshooting();

        $searchableCount = count($steps)
            + count($guides)
            + count($faqs)
            + count($documents)
            + count($troubleshooting)
            + 2;

        return view('help.index', [
            'steps' => $steps,
            'guides' => $guides,
            'faqs' => $faqs,
            'troubleshooting' => $troubleshooting,
            'documents' => $documents,
            'searchableCount' => $searchableCount,
            'supportEmail' => (string) config('help.support_email'),
            'supportMailto' => $this->supportMailto('AI Classroom System Support'),
            'bugMailto' => $this->supportMailto(
                'AI Classroom Bug Report',
                "Steps to reproduce:\n1. \n2. \n\nJob ID / Remote Job ID / Correlation ID:\nYour role:\nWhat happened:\nExpected behaviour:\n"
            ),
            'helpCssReady' => $this->viteEntryReady('resources/css/help.css'),
            'helpJsReady' => $this->viteEntryReady('resources/js/help.js'),
        ]);
    }

    public function documentationIndex(): View
    {
        return view('help.documentation.index', [
            'documents' => $this->visibleDocumentation(auth()->user()),
            'helpCssReady' => $this->viteEntryReady('resources/css/help.css'),
            'helpJsReady' => $this->viteEntryReady('resources/js/help.js'),
        ]);
    }

    public function documentationShow(string $slug): View
    {
        $documents = $this->documentationCatalogue();
        abort_unless(isset($documents[$slug]), 404);

        $document = $documents[$slug];

        if ($document['restricted']) {
            abort_unless(auth()->user()->hasAnyRole(self::ADMIN_ROLES), 403);
        }

        return view('help.documentation.show', [
            'document' => $document,
            'slug' => $slug,
            'documents' => $this->visibleDocumentation(auth()->user()),
            'helpCssReady' => $this->viteEntryReady('resources/css/help.css'),
            'helpJsReady' => $this->viteEntryReady('resources/js/help.js'),
        ]);
    }

    private function documentationCatalogue(): array
    {
        return [
            'user-manual' => [
                'title' => 'User Manual',
                'description' => 'End-to-end workflow: rooms, sessions, uploads, analysis jobs, incident review, evidence and reports.',
                'audience' => 'All verified users',
                'icon' => 'bi-book',
                'restricted' => false,
            ],
            'administrator-guide' => [
                'title' => 'Administrator Guide',
                'description' => 'Roles and permissions, queue and AI-service checks, model versions, audit logs, trash and security operations.',
                'audience' => 'System and exam administrators',
                'icon' => 'bi-shield-lock',
                'restricted' => true,
            ],
            'troubleshooting-guide' => [
                'title' => 'Troubleshooting Guide',
                'description' => 'Diagnose pending or failed jobs, missing Remote Job IDs, missing evidence, 403 errors and live preview failures.',
                'audience' => 'All verified users',
                'icon' => 'bi-tools',
                'restricted' => false,
            ],
        ];
    }

    private function visibleDocumentation(User $user): array
    {
        return collect($this->documentationCatalogue())
            ->filter(fn (array $document) => ! $document['restricted'] || $user->hasAnyRole(self::ADMIN_ROLES))
            ->map(fn (array $document, string $slug) => $document + ['slug' => $slug])
            ->values()
            ->all();
    }

    private function moduleCatalog(User $user): array
    {
        return [
            'profile' => [
                'route' => 'profile.edit',
                'label' => 'Profile',
                'permission' => 'Verified account',
                'allowed' => true,
            ],
            'rooms' => [
                'route' => 'exam-rooms.index',
                'label' => 'Exam Rooms',
                'permission' => 'Verified account',
                'allowed' => true,
            ],
            'sessions' => [
                'route' => 'exam-sessions.index',
                'label' => 'Exam Sessions',
                'permission' => 'Verified account',
                'allowed' => true,
            ],
            'cameras' => [
                'route' => 'camera-sources.index',
                'label' => 'Camera Sources',
                'permission' => 'Verified account',
                'allowed' => true,
            ],
            'videos' => [
                'route' => 'video-assets.index',
                'label' => 'Video Assets',
                'permission' => 'System administrator, exam administrator, invigilator, reviewer or auditor',
                'allowed' => $user->can('viewAny', VideoAsset::class),
            ],
            'jobs' => [
                'route' => 'analysis-jobs.index',
                'label' => 'Analysis Jobs',
                'permission' => 'System administrator, exam administrator, invigilator, reviewer or auditor',
                'allowed' => $user->can('viewAny', AnalysisJob::class),
            ],
            'events' => [
                'route' => 'detection-events.index',
                'label' => 'Detection Events',
                'permission' => 'Verified account',
                'allowed' => true,
            ],
            'incidents' => [
                'route' => 'incidents.index',
                'label' => 'Smart Incident Review',
                'permission' => 'Verified account',
                'allowed' => true,
            ],
            'evidence' => [
                'route' => 'evidence.index',
                'label' => 'Evidence',
                'permission' => 'System administrator, exam administrator, invigilator, reviewer or auditor',
                'allowed' => $user->hasAnyRole(self::EVIDENCE_ROLES),
            ],
            'live' => [
                'route' => 'live.index',
                'label' => 'Live Monitoring',
                'permission' => 'System administrator, exam administrator, invigilator, reviewer or auditor',
                'allowed' => $user->hasAnyRole(self::EVIDENCE_ROLES),
            ],
            'reports' => [
                'route' => 'reports.index',
                'label' => 'Reports',
                'permission' => 'System administrator, exam administrator, invigilator, reviewer or auditor',
                'allowed' => $user->hasAnyRole(ReportController::REPORT_ROLES),
            ],
            'metrics' => [
                'route' => 'metrics.index',
                'label' => 'Processing Metrics',
                'permission' => 'Verified account',
                'allowed' => true,
            ],
            'trash' => [
                'route' => 'trash.index',
                'label' => 'Trash',
                'permission' => 'System or exam administrator',
                'allowed' => $user->hasAnyRole(self::ADMIN_ROLES),
            ],
        ];
    }

    private function moduleUrl(array $module): ?string
    {
        if (! $module['allowed'] || ! Route::has($module['route'])) {
            return null;
        }

        return route($module['route']);
    }

    private function gettingStartedSteps(array $modules): array
    {
        $step = function (string $title, string $text, string $moduleKey, string $note, string $keywords, ?string $permission = null) use ($modules) {
            $module = $modules[$moduleKey] ?? null;

            return [
                'title' => $title,
                'text' => $text,
                'note' => $note,
                'keywords' => $keywords,
                'permission' => $permission ?? ($module['permission'] ?? 'Verified account'),
                'url' => $module ? $this->moduleUrl($module) : null,
                'label' => $module['label'] ?? 'Profile',
            ];
        };

        return [
            $step(
                'Sign in with your authorized account',
                'Sign in with a verified account that has been assigned the role for your duties. Your role controls which modules you can open.',
                'profile',
                'If you repeatedly see 403 Forbidden, your account is missing the required role. Ask an administrator to assign it.',
                'login sign in account role permission 403 forbidden'
            ),
            $step(
                'Create an exam room',
                'Create the physical room first and record useful location or camera-position notes.',
                'rooms',
                'A room that still has sessions cannot be deleted.',
                'exam room create building capacity'
            ),
            $step(
                'Create an exam session in that room',
                'Create a session, associate it with the room, and only start it when the examination is ready.',
                'sessions',
                'Jobs and uploads are attached to a session, so pick the correct session before uploading.',
                'exam session create associate room'
            ),
            $step(
                'Add a camera source if you monitor live',
                'For live monitoring, register the camera or source first. Recorded-video jobs do not need a camera source.',
                'cameras',
                'Never store camera passwords in notes or screenshots; credentials entered in the form are encrypted.',
                'camera source live rtsp webcam test source'
            ),
            $step(
                'Upload the examination video',
                'Upload a supported recording to the correct session and wait for the upload to be validated.',
                'videos',
                'A video linked to analysis jobs cannot be deleted. If the file is missing on the server, upload it again.',
                'upload video recording file mp4 moved delete linked jobs'
            ),
            $step(
                'Create an analysis job',
                'Select the session, the recorded video and an active model version, then submit the job.',
                'jobs',
                'Creating a job requires the system administrator or exam administrator role, even if you may view the job list.',
                'create analysis job model version recorded video queue',
                'Viewing: system administrator, exam administrator, invigilator, reviewer or auditor. Creating: system or exam administrator'
            ),
            $step(
                'Monitor processing and read failures',
                'Open the job and check its status, progress, failure reason and Remote Job ID. Sync updates status from the AI service; retry is only available for failed or cancelled jobs to system and exam administrators.',
                'jobs',
                'A job stuck in pending usually means the queue worker is not running. A failed job shows its failure reason on the job page.',
                'pending processing failed failure_reason remote job id sync retry cancel queued stuck'
            ),
            $step(
                'Review events and grouped incidents',
                'Start with high and medium review-priority incidents, open the grouped evidence, and record a human decision. The default incident queue hides reviewed and low-priority items.',
                'incidents',
                'An alert is not proof of misconduct. B4 Possible Seat Departure is experimental and capped at medium priority.',
                'review events incidents grouped grouping evidence quality priority b4 experimental decision'
            ),
            $step(
                'Read the report and download it if needed',
                'Open Reports for the job summary, or download the PDF report for a completed job. Failed jobs stay listed with their failure reason.',
                'reports',
                'A pending job has no report yet. Wait for completion or check the failure reason first.',
                'report reports download pdf completed failed summary'
            ),
        ];
    }

    private function featureGuides(array $modules): array
    {
        $guide = function (string $key, string $title, string $icon, string $accent, string $text, string $keywords) use ($modules) {
            $module = $modules[$key];

            return [
                'title' => $title,
                'icon' => $icon,
                'accent' => $accent,
                'text' => $text,
                'keywords' => $keywords,
                'permission' => $module['permission'],
                'url' => $this->moduleUrl($module),
            ];
        };

        return collect([
            $guide('videos', 'Video Assets', 'bi-camera-video', 'primary', 'Upload, view, edit and manage examination recordings.', 'upload video recording playback'),
            $guide('jobs', 'Analysis Jobs', 'bi-cpu', 'violet', 'Create analysis jobs and monitor processing status, progress and failures.', 'job remote job id correlation status failed retry sync'),
            $guide('events', 'Detection Events', 'bi-exclamation-triangle', 'danger', 'Understand event types, timestamps, temporary track IDs and review status.', 'events d1 d2 b1 b2 b3 b4 b5 track review'),
            $guide('incidents', 'Smart Incident Review', 'bi-shield-check', 'teal', 'Review grouped incidents in priority order and inspect their best supporting evidence.', 'incident grouping grouped review priority evidence quality'),
            $guide('live', 'Live Monitoring', 'bi-broadcast', 'info', 'Understand live-source status, preview and monitoring controls. Starting or stopping a session needs the invigilator role or above.', 'live monitoring webcam rtsp preview stream start stop'),
            $guide('metrics', 'Processing Metrics', 'bi-bar-chart', 'warning', 'Interpret FPS, latency and the processing metrics recorded for each job.', 'metrics fps latency processing performance'),
            $guide('evidence', 'Evidence', 'bi-file-earmark-bar-graph', 'teal', 'Browse snapshots and clips attached to events, and download evidence you are authorized to view.', 'evidence snapshot clip download image'),
            $guide('reports', 'Reports', 'bi-file-text', 'primary', 'Open per-job reports, check completed and failed jobs, and download the PDF report.', 'report pdf download summary completed failed'),
            $guide('trash', 'Trash', 'bi-trash', 'danger', 'Restore soft-deleted records. Permanent deletion is restricted to system administrators.', 'trash restore deleted soft delete force delete permanent'),
        ])->reject(fn (array $guide) => $guide['url'] === null)->values()->all();
    }

    private function faqs(): array
    {
        return [
            [
                'q' => 'Why is my analysis job still pending?',
                'a' => 'The job is queued but has not been picked up, usually because the Laravel queue worker is not running. An administrator should check the queue worker and the job page failure reason before retrying.',
                'keywords' => 'pending queued stuck queue worker job not processing',
            ],
            [
                'q' => 'Why did my analysis job fail?',
                'a' => 'Open the job page and read the failure reason. Common causes are a missing or unreadable video file, an unavailable AI service, or a remote job that reported an error. System and exam administrators can retry a failed or cancelled job, which creates a new job.',
                'keywords' => 'failed job failure_reason error retry ai service unavailable missing video',
            ],
            [
                'q' => 'What is the Remote Job ID and where do I find it?',
                'a' => 'The Remote Job ID (remote_job_id) is the identifier assigned by the AI service when a job is submitted, distinct from this dashboard job ID and correlation ID. It appears on the analysis job page once the job has been submitted. Give the job ID, Remote Job ID and correlation ID to support; without a Remote Job ID the job was never submitted to the AI service.',
                'keywords' => 'remote job id remote_job_id correlation id job id ai service sync',
            ],
            [
                'q' => 'Why are there no detected events?',
                'a' => 'A completed analysis can legitimately contain zero reviewable events. Check that the job completed, the correct session, video and model were used, and the processing metrics look sane before assuming an error.',
                'keywords' => 'no events zero detections completed job empty',
            ],
            [
                'q' => 'How does event grouping into incidents work?',
                'a' => 'Raw detection events from the same job are grouped into incidents by event type, temporary track and temporal proximity, so related observations are reviewed once with their supporting evidence instead of one alert at a time. Grouping reduces review workload; the individual events remain traceable inside the incident.',
                'keywords' => 'grouping grouped incidents group raw events track temporal window',
            ],
            [
                'q' => 'What does evidence quality mean?',
                'a' => 'Evidence quality (high, medium, low or insufficient) describes how strongly the observable evidence supports an event, based on factors such as evidence attached to the event, detector confidence and observation duration. It is distinct from detector confidence alone and is a review aid, not a probability of cheating.',
                'keywords' => 'evidence quality high medium low insufficient confidence duration',
            ],
            [
                'q' => 'How is review priority decided?',
                'a' => 'Review priority (high, medium or low) is a review order, not a cheating probability. It is driven mainly by evidence quality and event type: high evidence quality raises priority, insufficient or low evidence lowers it, informational D3 and diagnostic S3 events are always low priority, and B4 is capped at medium.',
                'keywords' => 'review priority high medium low queue order priority rules',
            ],
            [
                'q' => 'Why is B4 Possible Seat Departure experimental?',
                'a' => 'B4 depends on reliable seat-region, tracking and temporal evidence, so it is flagged experimental, capped at medium priority, and never fires from tracking loss alone. Uncertainty, occlusion or a missing seat region should be checked manually before relying on a B4 observation.',
                'keywords' => 'b4 seat departure experimental leaving seat roi track lost',
            ],
            [
                'q' => 'Does an AI alert prove cheating?',
                'a' => 'No. Alerts represent observable events requiring human review. They are not proof of academic misconduct, and final decisions remain with authorized human reviewers and the institution.',
                'keywords' => 'proof cheating misconduct human review responsible ai',
            ],
            [
                'q' => 'What does Tracking Lost mean?',
                'a' => 'The tracker temporarily or permanently lost an anonymous track. Tracking loss alone does not establish that someone left a seat and must not be read as a seat-departure finding.',
                'keywords' => 'tracking lost track lost s3 tracker occlusion',
            ],
            [
                'q' => 'How does live monitoring work and why is preview unavailable?',
                'a' => 'Live monitoring starts a session on the AI service for a chosen exam session and source (webcam, RTSP, HTTP or test source); only one source can be monitored at a time. If the preview is unavailable, check that the session is still monitoring, the source is reachable, and the AI service is healthy. Starting and stopping require an invigilator role or above.',
                'keywords' => 'live monitoring preview unavailable stream webcam rtsp session health',
            ],
            [
                'q' => 'Can I restore deleted records from Trash?',
                'a' => 'Eligible soft-deleted records can be restored from Trash, subject to authorization and data-integrity checks. Trash is limited to system and exam administrators, and permanent deletion from Trash is restricted to system administrators.',
                'keywords' => 'trash restore deleted soft delete permanent force delete',
            ],
            [
                'q' => 'Where do I get the report for a job?',
                'a' => 'Open Reports and choose the job. Completed jobs have a readable report and a downloadable PDF; failed jobs are listed with their failure reason, and pending jobs show as awaiting completion. Report access follows the report roles assigned to your account.',
                'keywords' => 'reports report pdf download completed failed pending',
            ],
            [
                'q' => 'Why can I not access a module or delete a video?',
                'a' => 'Your account may not have the required role or permission for that module. A video linked to analysis jobs is also protected from deletion to preserve record integrity. Contact an administrator if you believe your role is wrong.',
                'keywords' => '403 forbidden access permission role cannot delete video linked jobs',
            ],
        ];
    }

    private function troubleshooting(): array
    {
        return [
            [
                'problem' => 'Job remains Pending',
                'action' => 'Ask an administrator to check that the queue worker is running, then refresh the job page.',
                'keywords' => 'pending queued stuck queue worker',
            ],
            [
                'problem' => 'Job failed',
                'action' => 'Read the failure reason on the job page. Check for a missing video file or an unavailable AI service, then retry as a system or exam administrator.',
                'keywords' => 'failed failure_reason error retry remote job id',
            ],
            [
                'problem' => 'No Remote Job ID on the job',
                'action' => 'The job was never submitted to the AI service. Check the failure reason and AI service health, then create or retry the job.',
                'keywords' => 'remote job id remote_job_id missing never submitted sync correlation',
            ],
            [
                'problem' => 'AI Service unavailable',
                'action' => 'Verify FastAPI service health and configuration with an administrator.',
                'keywords' => 'ai service unavailable fastapi health connection',
            ],
            [
                'problem' => 'Video file unavailable',
                'action' => 'Verify the protected upload exists and is readable, or re-upload it to the correct session.',
                'keywords' => 'video file missing unavailable not found re-upload readable',
            ],
            [
                'problem' => '403 Forbidden',
                'action' => 'Verify your assigned role and permissions with an administrator. Restricted modules are hidden here until you are authorized.',
                'keywords' => '403 forbidden permission role access denied',
            ],
            [
                'problem' => 'No evidence available',
                'action' => 'Check whether evidence was generated and synchronized for the event, and confirm your role allows evidence access.',
                'keywords' => 'evidence missing none unavailable snapshot quality',
            ],
            [
                'problem' => 'Live preview unavailable',
                'action' => 'Check that monitoring is still running for the session, the source is reachable, and the AI service reports the session healthy.',
                'keywords' => 'live preview stream unavailable session health source',
            ],
        ];
    }

    private function supportMailto(string $subject, ?string $body = null): string
    {
        $query = 'subject='.rawurlencode($subject);

        if ($body !== null) {
            $query .= '&body='.rawurlencode($body);
        }

        return 'mailto:'.(string) config('help.support_email').'?'.$query;
    }

    private function viteEntryReady(string $entry): bool
    {
        $manifestPath = public_path('build/manifest.json');

        if (! is_file($manifestPath)) {
            return false;
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        return is_array($manifest) && isset($manifest[$entry]);
    }
}
