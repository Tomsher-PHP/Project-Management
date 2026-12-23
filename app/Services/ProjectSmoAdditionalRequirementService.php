<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectSmoAdditionalRequirement as Requirement;
use App\Models\ProjectSmoPost;
use App\Models\SmoStatus;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

class ProjectSmoAdditionalRequirementService
{
    public function __construct(private ProjectSmoCalendarService $calendar) {}

    public static function dates(array $days, bool $lastDay, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $result = [];
        for ($month = $start->startOfMonth(); $month->lte($end); $month = $month->addMonthNoOverflow()) {
            $numbers = $lastDay ? [...$days, $month->daysInMonth] : $days;
            foreach (array_unique($numbers) as $number) {
                if ((int)$number < 1 || (int)$number > $month->daysInMonth) continue;
                $date = $month->day((int)$number);
                if ($date->betweenIncluded($start,$end)) $result[] = $date->toDateString();
            }
        }
        sort($result);
        return array_values(array_unique($result));
    }

    public function desired(Requirement $requirement, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $first = CarbonImmutable::parse($requirement->start_month->toDateString(),'Asia/Dubai')->startOfMonth();
        $last = CarbonImmutable::parse($requirement->end_month->toDateString(),'Asia/Dubai')->endOfMonth()->startOfDay();
        $from = $start->gt($first) ? $start : $first;
        $to = $end->lt($last) ? $end : $last;
        return $from->gt($to) ? [] : self::dates($requirement->schedule_days,$requirement->last_day,$from,$to);
    }

    /** Caller locks project row. Initial save may backfill with explicit confirmation; edits/sync only affect blank future dates. */
    public function sync(Project $project, Requirement $requirement, bool $initial = false, bool $confirmPast = false): array
    {
        [$timeline,$start,$end] = $this->calendar->requireActiveTimeline($project);
        abort_unless((int)$requirement->project_id === (int)$project->id && (int)$requirement->project_timeline_id === (int)$timeline->id,404);
        $desired = $requirement->is_active ? $this->desired($requirement,$start,$end) : [];
        $today = $this->calendar->today()->toDateString();
        if ($initial && !$desired) throw ValidationException::withMessages(['days'=>'No selected days fall within the active timeline and effective months.']);
        if ($initial && !$confirmPast && collect($desired)->contains(fn ($date) => $date < $today)) {
            throw ValidationException::withMessages(['confirm_past'=>'Confirm that you want to generate additional allocations for elapsed dates.']);
        }
        $plannedId = SmoStatus::idFor('planned');
        $allocationType = $requirement->allocation_type ?? 'additional';
        $existing = $requirement->posts()->get()->keyBy(fn ($post) => $post->allocated_date->toDateString());
        $eligible = $existing->filter(fn ($post,$date) => $date >= $today && $post->is_active && !$post->prepared_at
            && !$post->title && !$post->description && $post->scheduled_date->equalTo($post->allocated_date)
            && (int)$post->smo_status_id === $plannedId
            && (int)$post->allocated_content_type_id === (int)$post->actual_content_type_id);
        $desiredMap = array_fill_keys($desired,true);
        $obsolete = $eligible->filter(fn ($post,$date) => !isset($desiredMap[$date]))->pluck('id');
        $removed = $obsolete->isEmpty() ? 0 : $requirement->posts()->whereIn('id',$obsolete)->whereDoesntHave('attachments')->delete();
        $keep = $eligible->filter(fn ($post,$date) => isset($desiredMap[$date]))->pluck('id');
        if ($keep->isNotEmpty()) {
            $requirement->posts()->whereIn('id',$keep)->whereDoesntHave('attachments')
                ->where(function ($q) use ($requirement) {
                    if ($requirement->billing_type === null) $q->whereNotNull('billing_type');
                    else $q->whereNull('billing_type')->orWhere('billing_type','!=',$requirement->billing_type);
                })
                ->update(['billing_type'=>$requirement->billing_type,'workflow_version'=>DB::raw('workflow_version + 1')]);
        }
        $rows = [];
        foreach ($desired as $date) {
            if ($existing->has($date) || (!$initial && $date < $today)) continue;
            $rows[] = ['project_smo_content_configuration_id'=>null,'additional_requirement_id'=>$requirement->id,
                'project_timeline_id'=>$timeline->id,'smo_status_id'=>$plannedId,'allocation_type'=>$allocationType,
                'billing_type'=>$requirement->billing_type,'allocated_content_type_id'=>$requirement->smo_content_type_id,
                'actual_content_type_id'=>$requirement->smo_content_type_id,'allocated_date'=>$date,'scheduled_date'=>$date,
                'is_active'=>true,'created_at'=>now(),'updated_at'=>now()];
        }
        foreach (array_chunk($rows,500) as $chunk) ProjectSmoPost::query()->insert($chunk);
        return ['created'=>count($rows),'removed'=>$removed,'desired'=>count($desired)];
    }

    public function syncActiveRequirements(Project $project): int
    {
        [$timeline,$start,$end] = $this->calendar->requireActiveTimeline($project);
        $count = 0;
        $history = app(ProjectSmoHistoryService::class);
        foreach (Requirement::query()->where('project_id',$project->id)->where('project_timeline_id',$timeline->id)
            ->where('is_active',true)->with(['platform','contentType'])->get() as $requirement) {
            if (!$requirement->platform?->is_active || !$requirement->contentType?->is_active) continue;
            // Entire/remaining scopes follow extensions or shortening of the SAME timeline.
            $before = $history->snapshot($requirement);
            if ($requirement->scope === 'entire') $requirement->start_month = $start->startOfMonth()->toDateString();
            if (in_array($requirement->scope,['entire','remaining'],true)) $requirement->end_month = $end->startOfMonth()->toDateString();
            if ($requirement->isDirty()) $requirement->save();
            $stats = $this->sync($project,$requirement);
            $count += $stats['created'];
            $after = $history->snapshot($requirement);
            if ($before !== $after || $stats['created'] || $stats['removed']) {
                $history->requirement($project,(int)$timeline->id,'additional_requirement',$requirement->id,'additional_timeline_sync',
                    $before,[...$after,'allocation_result'=>$stats],'Additional requirement reconciled with the active timeline.',null);
            }
        }
        return $count;
    }
}
