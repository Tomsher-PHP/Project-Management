<?php

namespace App\Services;

use App\Models\Project;
use App\Models\SmoPlatform;
use App\Models\SmoContentType;
use App\Models\User;
use App\Models\ProjectSmoAdditionalRequirement;

class ProjectSmoViewService
{
    public function render(Project $project): string
    {
        $setting = $project->smoSetting()->with(['postingUsers', 'verificationUsers'])->first();
        $configurations = $project->smoContentConfigurations()->with(['platform', 'contentType'])->orderBy('smo_content_type_id')->orderBy('smo_platform_id')->get();
        // Include inactive existing masters so their configuration can still be viewed/deactivated.
        $platforms = SmoPlatform::query()->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $configurations->pluck('smo_platform_id')))->orderBy('name')->get();
        $contentTypes = SmoContentType::query()->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $configurations->pluck('smo_content_type_id')))->orderBy('name')->get();
        $users = User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $calendar = app(ProjectSmoCalendarService::class);
        $activeTimeline = $calendar->activeTimeline($project);
        $activePeriod = $calendar->timelinePeriod($activeTimeline);
        $additionalRequirements = ProjectSmoAdditionalRequirement::query()->where('project_id',$project->id)
            ->with(['platform','contentType','timeline'])->withCount('posts')->latest('id')->get();
        $allocationSummary = $activePeriod ? $calendar->posts($project)->where('project_timeline_id',$activeTimeline->id)
            ->whereBetween('allocated_date',[$activePeriod[0]->toDateString(),$activePeriod[1]->toDateString()])
            ->where('is_active',true)->whereHas('status',fn ($q) => $q->where('code','!=','cancelled'))
            ->selectRaw("SUBSTR(allocated_date,1,7) as allocation_month, allocation_type, billing_type, COUNT(*) as allocation_count")
            ->groupByRaw("SUBSTR(allocated_date,1,7), allocation_type, billing_type")->get()->groupBy('allocation_month') : collect();
        return view('projects.partials.tabs.smo.index', compact('project', 'setting', 'configurations', 'platforms', 'contentTypes', 'users', 'activeTimeline', 'activePeriod', 'additionalRequirements', 'allocationSummary'))->render();
    }
}
