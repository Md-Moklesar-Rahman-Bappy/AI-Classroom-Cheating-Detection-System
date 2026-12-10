<?php

namespace App\Http\Controllers;

use App\Helpers\AuditHelper;
use App\Models\AnalysisJob;
use App\Models\CameraSource;
use App\Models\DetectionEvent;
use App\Models\EventEvidence;
use App\Models\ExamRoom;
use App\Models\ExamSession;
use App\Models\IncidentGroup;
use App\Models\ModelVersion;
use App\Models\ReviewDecision;
use App\Models\User;
use App\Models\VideoAsset;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TrashController extends Controller
{
    private array $allowed = [
        'ExamRoom' => ExamRoom::class,
        'ExamSession' => ExamSession::class,
        'CameraSource' => CameraSource::class,
        'VideoAsset' => VideoAsset::class,
        'AnalysisJob' => AnalysisJob::class,
        'DetectionEvent' => DetectionEvent::class,
        'EventEvidence' => EventEvidence::class,
        'User' => User::class,
        'ModelVersion' => ModelVersion::class,
    ];

    private array $labels = [
        'ExamRoom' => 'Exam Room',
        'ExamSession' => 'Exam Session',
        'CameraSource' => 'Camera Source',
        'VideoAsset' => 'Video Asset',
        'AnalysisJob' => 'Analysis Job',
        'DetectionEvent' => 'Detection Event',
        'EventEvidence' => 'Evidence',
        'User' => 'User',
        'ModelVersion' => 'Model Version',
    ];

    private array $searchFields = [
        'ExamRoom' => 'name',
        'ExamSession' => 'name',
        'CameraSource' => 'name',
        'VideoAsset' => 'original_filename',
        'AnalysisJob' => 'correlation_id',
        'DetectionEvent' => 'event_type',
        'EventEvidence' => 'file_path',
        'User' => 'email',
        'ModelVersion' => 'name',
    ];

    private function assertAllowed(?string $type): string
    {
        if (! $type || ! array_key_exists($type, $this->allowed)) {
            abort(400, 'Invalid trash type');
        }

        return $this->allowed[$type];
    }

    private function authRestore(): void
    {
        if (! auth()->user()->hasAnyRole(['system_admin', 'exam_admin'])) {
            abort(403);
        }
    }

    private function authForce(): void
    {
        if (! auth()->user()->hasAnyRole(['system_admin'])) {
            abort(403);
        }
    }

    public function index(Request $request)
    {
        $this->authRestore();

        $typeFilter = $request->query('type');
        if ($typeFilter && ! array_key_exists($typeFilter, $this->allowed)) {
            abort(400, 'Invalid trash type');
        }
        $search = trim((string) $request->query('q', ''));
        $types = $typeFilter ? [$typeFilter] : array_keys($this->allowed);

        $rows = collect();
        $perTypeCounts = [];
        foreach ($this->allowed as $type => $class) {
            $perTypeCounts[$type] = $class::onlyTrashed()->count();
        }

        foreach ($types as $type) {
            $class = $this->allowed[$type];
            $query = $class::onlyTrashed()->latest('deleted_at');
            if ($search !== '') {
                $field = $this->searchFields[$type];
                $query->where($field, 'like', '%'.$search.'%');
            }
            foreach ($query->get() as $record) {
                $blocker = $this->restoreBlocker($type, $record);
                $permanentBlocker = $this->permanentBlocker($type, $record);
                $rows->push([
                    'type' => $type,
                    'label' => $this->labels[$type],
                    'id' => $record->id,
                    'name' => $this->displayName($type, $record),
                    'deleted_at' => $record->deleted_at,
                    'deleted_by' => null,
                    'linked' => $this->linkedSummary($type, $record),
                    'restore_blocker' => $blocker,
                    'restore_category' => $this->restoreCategory($blocker),
                    'restore_category_label' => $this->restoreCategoryLabel($blocker),
                    'recoverable' => $blocker === null,
                    'permanent_blocker' => $permanentBlocker,
                    'permanent_category' => $this->permanentCategory($type, $record, $permanentBlocker),
                ]);
            }
        }

        $rows = $rows->sortByDesc(fn ($r) => $r['deleted_at']?->timestamp ?? 0)->values();

        $summary = [
            'total' => array_sum($perTypeCounts),
            'videos' => $perTypeCounts['VideoAsset'] ?? 0,
            'jobs' => $perTypeCounts['AnalysisJob'] ?? 0,
            'recoverable' => $rows->where('recoverable', true)->count(),
            'restricted' => $rows->whereNotNull('permanent_blocker')->count(),
        ];
        if ($typeFilter || $search !== '') {
            $summary['total'] = $rows->count();
        }

        $page = max(1, (int) $request->query('page', 1));
        $perPage = 15;
        $paged = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('trash.index', [
            'items' => $paged,
            'summary' => $summary,
            'types' => $this->labels,
            'perTypeCounts' => $perTypeCounts,
            'typeFilter' => $typeFilter,
            'search' => $search,
        ]);
    }

    public function restore(Request $request, int $id)
    {
        $this->authRestore();
        $type = $request->query('type');
        $class = $this->assertAllowed($type);
        $record = $class::onlyTrashed()->findOrFail($id);

        $blocker = $this->restoreBlocker($type, $record);
        if ($blocker !== null) {
            AuditHelper::log(strtolower($type).'.restore', strtolower($type), (string) $id, 'failure', ['reason' => $blocker]);

            return back()->with('error', 'Cannot restore: '.$blocker);
        }

        $record->restore();
        AuditHelper::log(strtolower($type).'.restore', strtolower($type), (string) $id, 'success', ['permanent' => false]);

        return back()->with('success', 'Record restored.');
    }

    public function bulkRestore(Request $request)
    {
        $this->authRestore();
        $parsed = $this->parseBulk($request, 'RESTORE SELECTED');
        [$restored, $skipped] = $this->restoreParsed($parsed);

        $message = "$restored item(s) restored.";
        if ($skipped > 0) {
            $message .= " $skipped item(s) skipped because linked or parent records are unavailable.";
        }

        return redirect()->route('trash.index')->with($skipped > 0 && $restored === 0 ? 'error' : 'success', $message);
    }

    public function forceDelete(Request $request, int $id)
    {
        $this->authForce();
        $type = $request->query('type');
        $class = $this->assertAllowed($type);
        $record = $class::onlyTrashed()->findOrFail($id);

        $blocker = $this->permanentBlocker($type, $record);
        if ($blocker !== null) {
            AuditHelper::log(strtolower($type).'.force_delete', strtolower($type), (string) $id, 'failure', ['reason' => $blocker, 'permanent' => false]);

            return back()->with('error', 'Permanent deletion restricted: '.$blocker);
        }

        $this->performForceDelete($type, $record);
        AuditHelper::log(strtolower($type).'.force_delete', strtolower($type), (string) $id, 'success', ['permanent' => true]);

        return back()->with('success', 'Permanently deleted.');
    }

    public function bulkForceDelete(Request $request)
    {
        $this->authForce();
        $parsed = $this->parseBulk($request, 'DELETE PERMANENTLY');

        $deleted = 0;
        $blocked = 0;
        foreach ($parsed as [$type, $id]) {
            $class = $this->allowed[$type];
            $record = $class::onlyTrashed()->find($id);
            if (! $record) {
                continue;
            }
            $blocker = $this->permanentBlocker($type, $record);
            if ($blocker !== null) {
                $blocked++;
                AuditHelper::log(strtolower($type).'.force_delete', strtolower($type), (string) $id, 'failure', ['reason' => $blocker, 'permanent' => false, 'bulk' => true]);

                continue;
            }
            $this->performForceDelete($type, $record);
            AuditHelper::log(strtolower($type).'.force_delete', strtolower($type), (string) $id, 'success', ['permanent' => true, 'bulk' => true]);
            $deleted++;
        }

        $message = "$deleted item(s) permanently deleted.";
        if ($blocked > 0) {
            $message .= " $blocked item(s) were restricted and preserved.";
        }

        return redirect()->route('trash.index')->with($blocked > 0 && $deleted === 0 ? 'error' : 'success', $message);
    }

    /**
     * Accepts legacy (ids[] + type) or unified (items[] = "Type:id") payloads.
     *
     * @return array<int, array{0:string,1:int}>
     */
    private function parseBulk(Request $request, string $confirmation): array
    {
        $items = $request->input('items');
        if (is_array($items) && $items !== []) {
            $request->validate([
                'items' => ['array', 'min:1'],
                'items.*' => ['string', 'distinct', 'regex:/^('.implode('|', array_keys($this->allowed)).'):\d+$/'],
                'confirmation' => ['required', 'string', 'in:'.$confirmation],
            ]);
            $parsed = [];
            foreach ($items as $item) {
                [$type, $id] = explode(':', $item, 2);
                $parsed[] = [$type, (int) $id];
            }

            return $parsed;
        }

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
            'type' => ['required', 'string', 'in:'.implode(',', array_keys($this->allowed))],
            'confirmation' => ['required', 'string', 'in:'.$confirmation],
        ]);

        return array_map(fn ($id) => [$data['type'], (int) $id], $data['ids']);
    }

    private function restoreParsed(array $parsed): array
    {
        $restored = 0;
        $skipped = 0;
        DB::transaction(function () use ($parsed, &$restored, &$skipped) {
            foreach ($parsed as [$type, $id]) {
                $class = $this->allowed[$type];
                $record = $class::onlyTrashed()->find($id);
                if (! $record) {
                    $skipped++;

                    continue;
                }
                if ($this->restoreBlocker($type, $record) !== null) {
                    $skipped++;
                    AuditHelper::log(strtolower($type).'.restore', strtolower($type), (string) $id, 'failure', ['bulk' => true]);

                    continue;
                }
                $record->restore();
                AuditHelper::log(strtolower($type).'.restore', strtolower($type), (string) $id, 'success', ['bulk' => true]);
                $restored++;
            }
        });

        return [$restored, $skipped];
    }

    private function performForceDelete(string $type, $record): void
    {
        $evidencePath = $type === 'EventEvidence' ? $record->file_path : null;
        $recordId = $record->id;

        // Row removal is transactional; the physical evidence file (only
        // reachable for an eligible leaf record) is removed afterwards so a
        // failed delete never leaves a dangling file operation half-done.
        DB::transaction(function () use ($record) {
            $record->forceDelete();
        });

        if ($evidencePath) {
            try {
                if (Storage::disk('local')->exists($evidencePath)) {
                    Storage::disk('local')->delete($evidencePath);
                }
            } catch (\Throwable $e) {
                AuditHelper::log('evidence.file_delete_failed', strtolower($type), (string) $recordId, 'failure', ['error' => $e->getMessage()]);
            }
        }
    }

    private function restoreCategory(?string $blocker): string
    {
        if ($blocker === null) {
            return 'recoverable';
        }
        if (str_contains($blocker, 'physical video file is missing')) {
            return 'missing_file';
        }
        if (str_contains($blocker, 'also deleted')) {
            return 'parent_deleted';
        }
        if (str_contains($blocker, 'no longer exists')) {
            return 'missing_parent';
        }

        return 'linked_records';
    }

    private function restoreCategoryLabel(?string $blocker): string
    {
        return match ($this->restoreCategory($blocker)) {
            'recoverable' => 'Recoverable',
            'missing_file' => 'Missing physical file',
            'parent_deleted' => 'Restore parent first',
            'missing_parent' => 'Parent missing',
            default => 'Linked records',
        };
    }

    private function permanentCategory(string $type, $record, ?string $blocker): string
    {
        if ($blocker === null) {
            return 'eligible';
        }
        if ($type === 'DetectionEvent' && ReviewDecision::where('detection_event_id', $record->id)->exists()) {
            return 'protected_audit_history';
        }
        if (in_array($type, ['VideoAsset', 'AnalysisJob', 'EventEvidence'], true)) {
            return 'retention_restricted';
        }
        if (str_contains($blocker, 'still has linked') || str_contains($blocker, 'belongs to')) {
            return 'linked_records';
        }

        return 'retention_restricted';
    }

    private function displayName(string $type, $record): string
    {
        return match ($type) {
            'VideoAsset' => $record->original_filename ?? ('Video #'.$record->id),
            'AnalysisJob' => 'Job #'.$record->id.($record->correlation_id ? ' · '.substr($record->correlation_id, 0, 8) : ''),
            'DetectionEvent' => ($record->event_type ?? 'Event').' #'.$record->id,
            'EventEvidence' => basename($record->file_path ?? ('Evidence #'.$record->id)),
            'User' => trim(($record->name ?? '').' <'.($record->email ?? '').'>'),
            'ModelVersion' => trim(($record->name ?? '').' '.($record->version ?? '')),
            default => $record->name ?? (($this->labels[$type] ?? $type).' #'.$record->id),
        };
    }

    private function linkedSummary(string $type, $record): string
    {
        $parts = [];
        $add = function (string $label, int $count) use (&$parts) {
            if ($count > 0) {
                $parts[] = "$count $label";
            }
        };

        switch ($type) {
            case 'ExamRoom':
                $add('session(s)', ExamSession::withTrashed()->where('exam_room_id', $record->id)->count());
                break;
            case 'ExamSession':
                $add('job(s)', AnalysisJob::withTrashed()->where('exam_session_id', $record->id)->count());
                $add('video(s)', VideoAsset::withTrashed()->where('exam_session_id', $record->id)->count());
                $add('event(s)', DetectionEvent::withTrashed()->where('exam_session_id', $record->id)->count());
                break;
            case 'CameraSource':
                $add('job(s)', AnalysisJob::withTrashed()->where('camera_source_id', $record->id)->count());
                break;
            case 'VideoAsset':
                $add('job(s)', AnalysisJob::withTrashed()->where('video_asset_id', $record->id)->count());
                break;
            case 'AnalysisJob':
                $add('event(s)', DetectionEvent::withTrashed()->where('analysis_job_id', $record->id)->count());
                $add('evidence', EventEvidence::withTrashed()->whereHas('event', fn ($q) => $q->withTrashed()->where('analysis_job_id', $record->id))->count());
                $add('review(s)', ReviewDecision::whereHas('event', fn ($q) => $q->withTrashed()->where('analysis_job_id', $record->id))->count());
                break;
            case 'DetectionEvent':
                $add('evidence', EventEvidence::withTrashed()->where('detection_event_id', $record->id)->count());
                $add('review(s)', ReviewDecision::where('detection_event_id', $record->id)->count());
                break;
            case 'ModelVersion':
                $add('job(s)', AnalysisJob::withTrashed()->where('model_version_id', $record->id)->count());
                $add('event(s)', DetectionEvent::withTrashed()->where('model_version_id', $record->id)->count());
                break;
            case 'User':
                $add('created session(s)', ExamSession::withTrashed()->where('created_by', $record->id)->count());
                $add('created job(s)', AnalysisJob::withTrashed()->where('created_by', $record->id)->count());
                $add('review(s)', DetectionEvent::withTrashed()->where('reviewed_by', $record->id)->count());
                break;
        }

        return $parts ? implode(' · ', $parts) : '—';
    }

    private function parentState($model, string $relatedClass, $foreignKey): ?string
    {
        $id = $recordId = $model->{$foreignKey} ?? null;
        if (! $id) {
            return null;
        }
        $parent = $relatedClass::withTrashed()->find($id);
        if (! $parent) {
            return 'parent record no longer exists';
        }
        if ($parent->trashed()) {
            return 'parent record is also deleted — restore the parent first';
        }

        return null;
    }

    private function restoreBlocker(string $type, $record): ?string
    {
        switch ($type) {
            case 'VideoAsset':
                if ($reason = $this->parentState($record, ExamSession::class, 'exam_session_id')) {
                    return 'exam session: '.$reason;
                }
                $stored = $record->stored_filename;
                if ($stored && ! Storage::disk('local')->exists('video_assets/'.$stored)) {
                    return 'physical video file is missing; record cannot return as a valid video asset';
                }

                return null;
            case 'AnalysisJob':
                if ($reason = $this->parentState($record, ExamSession::class, 'exam_session_id')) {
                    return 'exam session: '.$reason;
                }
                if ($reason = $this->parentState($record, ModelVersion::class, 'model_version_id')) {
                    return 'model version: '.$reason;
                }
                if ($record->video_asset_id && ($reason = $this->parentState($record, VideoAsset::class, 'video_asset_id'))) {
                    return 'video asset: '.$reason;
                }

                return null;
            case 'DetectionEvent':
                if ($reason = $this->parentState($record, AnalysisJob::class, 'analysis_job_id')) {
                    return 'analysis job: '.$reason;
                }
                if ($reason = $this->parentState($record, ExamSession::class, 'exam_session_id')) {
                    return 'exam session: '.$reason;
                }

                return null;
            case 'EventEvidence':
                if ($reason = $this->parentState($record, DetectionEvent::class, 'detection_event_id')) {
                    return 'detection event: '.$reason;
                }

                return null;
            case 'ExamSession':
                if ($record->exam_room_id && ($reason = $this->parentState($record, ExamRoom::class, 'exam_room_id'))) {
                    return 'exam room: '.$reason;
                }

                return null;
            case 'CameraSource':
                if ($record->exam_session_id && ($reason = $this->parentState($record, ExamSession::class, 'exam_session_id'))) {
                    return 'exam session: '.$reason;
                }

                return null;
            default:
                return null;
        }
    }

    /**
     * Permanent deletion is intentionally narrow and evidence-based, not a
     * blanket type ban. A record is eligible only when no live or trashed
     * child still references it (most such FKs cascade on delete, so a
     * force-delete would otherwise silently destroy linked history).
     * Video assets, analysis jobs and evidence files are always retained:
     * jobs null/cascade their whole event+evidence+review tree, and
     * evidence is preserved under the evidence-retention policy.
     */
    private function permanentBlocker(string $type, $record): ?string
    {
        return match ($type) {
            'ExamRoom' => ExamSession::withTrashed()->where('exam_room_id', $record->id)->exists()
                ? 'exam room still has linked exam sessions'
                : null,
            'CameraSource' => AnalysisJob::withTrashed()->where('camera_source_id', $record->id)->exists()
                ? 'camera source still has linked analysis jobs'
                : null,
            'VideoAsset' => 'video assets with analysis history are retained; permanent deletion is restricted',
            'AnalysisJob' => 'analysis jobs, their events, evidence and review decisions are retained',
            'DetectionEvent' => $this->detectionEventPermanentBlocker($record),
            'EventEvidence' => 'evidence files are retained under evidence-preservation policy',
            'ExamSession' => $this->examSessionPermanentBlocker($record),
            'User' => $this->userPermanentBlocker($record),
            'ModelVersion' => (AnalysisJob::withTrashed()->where('model_version_id', $record->id)->exists()
                    || DetectionEvent::withTrashed()->where('model_version_id', $record->id)->exists())
                ? 'model version still has linked jobs or events'
                : null,
            default => 'permanent deletion is restricted for this record type',
        };
    }

    private function detectionEventPermanentBlocker($record): ?string
    {
        if (EventEvidence::withTrashed()->where('detection_event_id', $record->id)->exists()) {
            return 'detection event still has linked evidence';
        }
        if (ReviewDecision::where('detection_event_id', $record->id)->exists()) {
            return 'detection event has review decisions (protected audit history)';
        }
        if (! empty($record->incident_group_id)) {
            return 'detection event belongs to an incident group';
        }

        return null;
    }

    private function examSessionPermanentBlocker($record): ?string
    {
        $hasLinks = AnalysisJob::withTrashed()->where('exam_session_id', $record->id)->exists()
            || VideoAsset::withTrashed()->where('exam_session_id', $record->id)->exists()
            || DetectionEvent::withTrashed()->where('exam_session_id', $record->id)->exists()
            || CameraSource::withTrashed()->where('exam_session_id', $record->id)->exists()
            || IncidentGroup::where('exam_session_id', $record->id)->exists();

        return $hasLinks ? 'exam session still has linked records' : null;
    }

    private function userPermanentBlocker($record): ?string
    {
        // created_by / uploaded_by / reviewed_by FKs cascade on user delete,
        // so any such child (even trashed) makes the user ineligible.
        $hasLinks = ExamSession::withTrashed()->where('created_by', $record->id)->exists()
            || AnalysisJob::withTrashed()->where('created_by', $record->id)->exists()
            || VideoAsset::withTrashed()->where('uploaded_by', $record->id)->exists()
            || ReviewDecision::where('reviewed_by', $record->id)->exists();

        return $hasLinks ? 'user still has linked sessions, jobs, videos or reviews' : null;
    }
}
