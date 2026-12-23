<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectSmoAdditionalRequirement;
use App\Services\ProjectSmoAdditionalRequirementService;
use App\Services\ProjectSmoCalendarService;
use App\Services\ProjectSmoHistoryService;
use App\Services\ProjectSmoViewService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectSmoCalendarAllocationController extends Controller
{
    public function store(Request $request, Project $project, ProjectSmoCalendarService $calendar,
        ProjectSmoAdditionalRequirementService $service, ProjectSmoHistoryService $history,
        ProjectSmoViewService $view)
    {
        abort_if($project->trashed(),404);
        abort_unless($calendar->canManageConfiguration($request->user(),$project) && $calendar->enabled($project),403);
        $data = $request->validate([
            'allocated_date'=>['required','date_format:Y-m-d'],
            'smo_platform_id'=>['required','integer',Rule::exists('smo_platforms','id')->where('is_active',true)],
            'smo_content_type_id'=>['required','integer',Rule::exists('smo_content_types','id')->where('is_active',true)],
            'allocation_type'=>['required',Rule::in(['regular','additional'])],
            'billing_type'=>['exclude_unless:allocation_type,additional','required',Rule::in(['paid','unpaid'])],
            'reason'=>['required','string','max:2000'],
            'confirm_past'=>['nullable','boolean'],
        ]);

        if (!trim($data['reason'])) {
            throw ValidationException::withMessages(['reason'=>'Enter the requirement reason.']);
        }
        $html = DB::transaction(function () use ($project,$request,$data,$calendar,$service,$history,$view) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            abort_unless($calendar->enabled($project) && $calendar->canManageConfiguration($request->user(),$project),403);
            [$timeline,$start,$end] = $calendar->requireActiveTimeline($project);
            $date = CarbonImmutable::createFromFormat('!Y-m-d',$data['allocated_date'],'Asia/Dubai');
            if (!$date->betweenIncluded($start,$end)) {
                throw ValidationException::withMessages(['allocated_date'=>'Select a date within the active timeline.']);
            }
            if ($date->lt($calendar->today()) && empty($data['confirm_past'])) {
                throw ValidationException::withMessages(['confirm_past'=>'Confirm that you want to create an allocation for an elapsed date.']);
            }
            $month = $date->startOfMonth()->toDateString();
            // A single date is intentionally a separate source, never a recurring configuration.
            $requirement = ProjectSmoAdditionalRequirement::create([
                'project_id'=>$project->id,'project_timeline_id'=>$timeline->id,
                'smo_platform_id'=>$data['smo_platform_id'],'smo_content_type_id'=>$data['smo_content_type_id'],
                'allocation_type'=>$data['allocation_type'],'monthly_target'=>1,'scope'=>'date',
                'start_month'=>$month,'end_month'=>$month,'schedule_days'=>[$date->day],'last_day'=>false,
                'billing_type'=>$data['billing_type'] ?? null,'reason'=>trim($data['reason']),
                'is_active'=>true,'created_by'=>$request->user()->id,'updated_by'=>$request->user()->id,
            ]);
            $stats = $service->sync($project,$requirement,true,(bool)($data['confirm_past'] ?? false));
            if ($stats['created'] !== 1) {
                throw ValidationException::withMessages(['allocated_date'=>'Unable to create exactly one posting allocation for this date.']);
            }
            $history->requirement($project,(int)$timeline->id,'additional_requirement',$requirement->id,
                'calendar_allocation_created',null,[...$history->snapshot($requirement),
                    'allocated_date'=>$date->toDateString(),'allocation_result'=>$stats],
                $data['reason'],$request->user());
            // Use the existing view service to refresh only the configuration panel on the client.
            return $view->render($project);
        });

        return response()->json(['message'=>'Content configured successfully. One Planned allocation was added.',
            'month'=>substr($data['allocated_date'],0,7),'html'=>$html]);
    }
}
