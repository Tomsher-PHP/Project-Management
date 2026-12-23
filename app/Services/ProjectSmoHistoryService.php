<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectSmoPost;
use App\Models\ProjectSmoRequirementHistory;
use App\Models\ProjectSmoPostStatusHistory;
use App\Models\SmoStatus;
use App\Models\User;

class ProjectSmoHistoryService
{
    public function snapshot($source): array
    {
        $source->load(['platform', 'contentType']);
        $data = $source->attributesToArray();
        unset($data['created_at'], $data['updated_at']);
        if (isset($data['start_month'])) $data['start_month'] = $source->start_month->toDateString();
        if (isset($data['end_month'])) $data['end_month'] = $source->end_month->toDateString();
        return array_merge($data, ['platform_name'=>$source->platform?->name, 'content_type_name'=>$source->contentType?->name]);
    }

    public function requirement(Project $project, ?int $timelineId, string $subjectType, ?int $subjectId,
        string $action, ?array $before, ?array $after, ?string $reason, ?User $actor): void
    {
        ProjectSmoRequirementHistory::create([
            'project_id'=>$project->id,'project_timeline_id'=>$timelineId,'subject_type'=>$subjectType,
            'subject_id'=>$subjectId,'action'=>$action,'before_values'=>$before,'after_values'=>$after,
            'reason'=>$reason,'actor_id'=>$actor?->id,'actor_name'=>$actor?->name,
        ]);
    }

    public function status(Project $project, ProjectSmoPost $post, ?SmoStatus $from, SmoStatus $to,
        string $action, ?string $remarks, ?User $actor, ?string $title = null): void
    {
        $source = $post->source();
        ProjectSmoPostStatusHistory::create([
            'project_id'=>$project->id,'project_timeline_id'=>$post->project_timeline_id,'post_id'=>$post->id,
            'post_reference'=>$post->id,'post_title'=>$title ?? $post->title,'platform_name'=>$source?->platform?->name,
            'content_type_name'=>$post->actualContentType?->name ?? $source?->contentType?->name,
            'allocated_date'=>$post->allocated_date,'from_code'=>$from?->code,'from_name'=>$from?->name,
            'to_code'=>$to->code,'to_name'=>$to->name,'action'=>$action,'remarks'=>$remarks,
            'actor_id'=>$actor?->id,'actor_name'=>$actor?->name,
        ]);
    }
}
