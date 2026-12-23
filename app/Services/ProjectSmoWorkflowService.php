<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectSmoPost;
use App\Models\SmoStatus;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ProjectSmoWorkflowService
{
    public const APPROVAL_STATUSES = ['approved', 'changes_requested', 'rejected'];
    public const REASON_STATUSES = ['changes_requested', 'rejected', 'cancelled'];

    public function __construct(private ProjectSmoCalendarService $calendar, private ProjectSmoHistoryService $history) {}

    public function canApprove(User $user, Project $project): bool
    {
        if ($project->trashed() || !$user->is_active || !$user->can('view',$project) || !$user->can('project_smo.view')) return false;
        $setting = $project->smoSetting()->where('is_enabled',true)->first();
        return $setting && $setting->verificationUsers()->where('users.id',$user->id)->exists();
    }

    public function hasApprover(Project $project): bool
    {
        $setting = $project->smoSetting()->where('is_enabled', true)->first();
        return $setting && $setting->verificationUsers()->where('users.is_active',true)->exists();
    }

    public function sourceEditable(ProjectSmoPost $post, ?int $activeTimelineId): bool
    {
        $source = $post->source();
        return $activeTimelineId && (int)$post->project_timeline_id === $activeTimelineId
            && $source && $source->is_active && $source->platform?->is_active && $source->contentType?->is_active;
    }

    public function mayEdit(ProjectSmoPost $post, bool $canWrite, ?int $activeTimelineId): bool
    {
        return $canWrite && $this->sourceEditable($post,$activeTimelineId)
            && !in_array($post->statusCode(),['published','cancelled'],true);
    }

    public function mayDelete(ProjectSmoPost $post, bool $canWrite, ?int $activeTimelineId): bool
    {
        return $this->mayEdit($post,$canWrite,$activeTimelineId) && $post->prepared_at !== null
            && in_array($post->statusCode(),['planned','content_created','changes_requested','rejected'],true);
    }

    /** Target-based permissions; there is no compulsory status sequence. */
    public static function maySelectStatus(string $current, string $target, bool $active,
        bool $write, bool $approve, bool $manage): bool
    {
        if ($target === $current) return false;
        if ($target === 'cancelled') return $manage;
        // Only a manager can reopen a cancellation. An inactive post cannot progress.
        if ($current === 'cancelled' && !$manage) return false;
        if (!$active && $target !== 'planned') return false;
        if (in_array($target, self::APPROVAL_STATUSES, true)) return $approve;
        return $write;
    }

    public function statusesFor(ProjectSmoPost $post, $statuses, bool $write, bool $approve,
        bool $manage, ?int $activeTimelineId)
    {
        return collect($statuses)->filter(fn (SmoStatus $status) =>
            $post->prepared_at && $this->sourceEditable($post,$activeTimelineId)
            && $status->is_active
            && self::maySelectStatus($post->statusCode(), $status->code, $post->is_active, $write, $approve, $manage)
        )->values();
    }

    public function ensureVersion(ProjectSmoPost $post, int $version): void
    {
        if ((int)$post->workflow_version !== $version) {
            throw ValidationException::withMessages(['post'=>'This post was changed by another user. Close the modal and refresh the tab before continuing.']);
        }
    }

    /** Caller holds the project and post locks. */
    public function changeStatus(Project $project, ProjectSmoPost $post, User $actor,
        SmoStatus $target, ?string $remarks): void
    {
        $timeline = $this->calendar->activeTimeline($project);
        $period = $this->calendar->timelinePeriod($timeline);
        $allowed = $this->statusesFor($post, [$target],
            $this->calendar->canWritePosts($actor,$project), $this->canApprove($actor,$project),
            $this->calendar->canManageConfiguration($actor,$project) && $this->calendar->enabled($project),
            $period ? (int)$timeline->id : null);
        if ($allowed->isEmpty()) {
            throw ValidationException::withMessages(['smo_status_id'=>'This status is not available for this post or your assigned role.']);
        }
        if (in_array($target->code,self::REASON_STATUSES,true) && !trim((string)$remarks)) {
            throw ValidationException::withMessages(['remarks'=>'Enter a reason for this status change.']);
        }
        if ($target->code === 'pending_approval' && !$this->hasApprover($project)) {
            throw ValidationException::withMessages(['smo_status_id'=>'Assign at least one active approval user in SMO Settings first.']);
        }
        if (in_array($target->code,['pending_approval','approved','scheduled','published'],true)
            && (!$period || $post->scheduled_date->toDateString() < $period[0]->toDateString()
                || $post->scheduled_date->toDateString() > $period[1]->toDateString())) {
            throw ValidationException::withMessages(['scheduled_date'=>'The scheduled date must be within the active timeline.']);
        }
        $this->setStatus($project,$post,$target->code,'manual_status_change',$remarks,$actor);
    }

    public function setStatus(Project $project, ProjectSmoPost $post, string $code, string $action,
        ?string $remarks, ?User $actor, ?string $title = null): void
    {
        $from = $post->status;
        $to = SmoStatus::query()->where('code',$code)->where('is_active',true)->firstOrFail();
        $post->smo_status_id = $to->id;
        $post->workflow_version = (int)$post->workflow_version + 1;
        if ($code === 'published') $post->published_at = now();
        elseif ($from?->code === 'published' || $code === 'planned') $post->published_at = null;
        $post->updated_by = $actor?->id ?? $post->updated_by;
        $post->save();
        $post->setRelation('status',$to);
        $this->history->status($project,$post,$from,$to,$action,$remarks,$actor,$title);
    }

    public function afterContentSave(Project $project, ProjectSmoPost $post, bool $material, User $actor): void
    {
        // Saving content is not a workflow transition. Preserve the current status.
        // Legacy NULL status rows receive Planned, not Content Created.
        if (!$post->smo_status_id) $post->smo_status_id = SmoStatus::idFor('planned');
        $post->workflow_version = (int)$post->workflow_version + 1;
        $post->save();
    }
}
