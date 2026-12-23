<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectSmoAdditionalRequirement as Requirement;
use App\Models\SmoPlatform;
use App\Models\SmoContentType;
use App\Services\ProjectSmoCalendarService;
use App\Services\ProjectSmoAdditionalRequirementService;
use App\Services\ProjectSmoHistoryService;
use App\Services\ProjectSmoViewService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectSmoAdditionalRequirementController extends Controller
{
    public function store(Request $request, Project $project, ProjectSmoCalendarService $calendar,
        ProjectSmoAdditionalRequirementService $service, ProjectSmoHistoryService $history, ProjectSmoViewService $view)
    {
        return $this->save($request,$project,null,$calendar,$service,$history,$view);
    }

    public function update(Request $request, Project $project, Requirement $requirement, ProjectSmoCalendarService $calendar,
        ProjectSmoAdditionalRequirementService $service, ProjectSmoHistoryService $history, ProjectSmoViewService $view)
    {
        return $this->save($request,$project,$requirement,$calendar,$service,$history,$view);
    }

    private function save(Request $request, Project $project, ?Requirement $existing, ProjectSmoCalendarService $calendar,
        ProjectSmoAdditionalRequirementService $service, ProjectSmoHistoryService $history, ProjectSmoViewService $view)
    {
        $data = $request->validate([
            'smo_platform_id'=>['required','integer',Rule::exists('smo_platforms','id')->where('is_active',true)],
            'smo_content_type_id'=>['required','integer',Rule::exists('smo_content_types','id')->where('is_active',true)],
            'monthly_target'=>['required','integer','between:1,28'],
            'scope'=>['required',Rule::in(['month','remaining','entire'])],
            'month'=>['nullable','required_unless:scope,entire','date_format:Y-m'],
            'days'=>['nullable','array','max:28'],'days.*'=>['integer','between:1,28','distinct'],
            'last_day'=>['nullable','boolean'],'billing_type'=>['required',Rule::in(['paid','unpaid'])],
            'reason'=>['required','string','max:2000'],'confirm_past'=>['nullable','boolean'],
        ]);
        $days = array_map('intval',$data['days'] ?? []); sort($days);
        $lastDay = (bool)($data['last_day'] ?? false);
        if (count($days)+(int)$lastDay !== (int)$data['monthly_target'] || ($lastDay && in_array(28,$days,true))) {
            throw ValidationException::withMessages(['days'=>'Select exactly the monthly target in distinct posting days. The 28th and last day cannot be combined.']);
        }
        $stats = DB::transaction(function () use ($request,$project,$existing,$calendar,$service,$history,$data,$days,$lastDay) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            abort_unless($calendar->enabled($project) && $calendar->canManageConfiguration($request->user(),$project),403);
            [$timeline,$start,$end] = $calendar->requireActiveTimeline($project);
            $first = $data['scope'] === 'entire' ? $start->startOfMonth() : CarbonImmutable::createFromFormat('!Y-m',$data['month'],'Asia/Dubai');
            if (!$first->betweenIncluded($start->startOfMonth(),$end->startOfMonth())) {
                throw ValidationException::withMessages(['month'=>'Select a month within the active timeline.']);
            }
            $last = $data['scope'] === 'month' ? $first : $end->startOfMonth();
            $row = ['project_id'=>$project->id,'project_timeline_id'=>$timeline->id,'smo_platform_id'=>$data['smo_platform_id'],
                'smo_content_type_id'=>$data['smo_content_type_id'],'monthly_target'=>$data['monthly_target'],'scope'=>$data['scope'],
                'start_month'=>$first->toDateString(),'end_month'=>$last->toDateString(),'schedule_days'=>$days,'last_day'=>$lastDay,
                'billing_type'=>$data['billing_type'],'reason'=>$data['reason'],'is_active'=>true,'updated_by'=>$request->user()->id];
            $before = null;
            if ($existing) {
                $requirement = Requirement::query()->where('project_id',$project->id)->where('project_timeline_id',$timeline->id)
                    ->where('is_active',true)->lockForUpdate()->findOrFail($existing->id);
                if ($requirement->scope === 'date') {
                    throw ValidationException::withMessages(['scope'=>'Single-date requirements are fixed. Cancel the requirement and add a new date from the calendar.']);
                }
                if ((int)$requirement->smo_platform_id !== (int)$row['smo_platform_id'] || (int)$requirement->smo_content_type_id !== (int)$row['smo_content_type_id']) {
                    throw ValidationException::withMessages(['smo_platform_id'=>'Platform and content type are fixed for an existing additional requirement. Cancel it and add a new one.']);
                }
                $before = $history->snapshot($requirement);
                $requirement->update($row);
            } else {
                $requirement = Requirement::create([...$row,'created_by'=>$request->user()->id]);
            }
            $stats = $service->sync($project,$requirement,!$existing,(bool)($data['confirm_past'] ?? false));
            $history->requirement($project,(int)$timeline->id,'additional_requirement',$requirement->id,
                $existing ? 'additional_updated' : 'additional_created',$before,
                [...$history->snapshot($requirement),'allocation_result'=>$stats],$data['reason'],$request->user());
            return $stats;
        });
        return response()->json(['message'=>"Additional requirement saved. {$stats['created']} allocations added, {$stats['removed']} obsolete future allocations removed.",
            'html'=>$view->render($project)]);
    }

    public function cancel(Request $request, Project $project, Requirement $requirement, ProjectSmoCalendarService $calendar,
        ProjectSmoAdditionalRequirementService $service, ProjectSmoHistoryService $history, ProjectSmoViewService $view)
    {
        $data = $request->validate(['reason'=>['required','string','max:2000']]);
        DB::transaction(function () use ($request,$project,$requirement,$calendar,$service,$history,$data) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            abort_unless($calendar->enabled($project) && $calendar->canManageConfiguration($request->user(),$project),403);
            [$timeline] = $calendar->requireActiveTimeline($project);
            $requirement = Requirement::query()->where('project_id',$project->id)->where('project_timeline_id',$timeline->id)
                ->where('is_active',true)->lockForUpdate()->findOrFail($requirement->id);
            $before = $history->snapshot($requirement);
            $requirement->update(['is_active'=>false,'updated_by'=>$request->user()->id]);
            $stats = $service->sync($project,$requirement);
            $history->requirement($project,(int)$timeline->id,'additional_requirement',$requirement->id,'additional_cancelled',
                $before,[...$history->snapshot($requirement),'allocation_result'=>$stats],$data['reason'],$request->user());
        });
        return response()->json(['message'=>'Additional requirement cancelled. Prepared and historical allocations were retained.',
            'html'=>$view->render($project)]);
    }
}
