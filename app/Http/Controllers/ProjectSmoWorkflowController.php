<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectSmoPost;
use App\Models\SmoStatus;
use App\Services\ProjectSmoCalendarService;
use App\Services\ProjectSmoWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectSmoWorkflowController extends Controller
{
    public function update(Request $request, Project $project, ProjectSmoPost $post,
        ProjectSmoCalendarService $calendar, ProjectSmoWorkflowService $workflow)
    {
        abort_if($project->trashed(),404);
        abort_unless($request->user()->can('view',$project) && $request->user()->can('project_smo.view'),403);
        $data = $request->validate(['smo_status_id'=>['required','integer',Rule::exists('smo_statuses','id')->where('is_active',true)],
            'remarks'=>['nullable','string','max:2000'],'workflow_version'=>['required','integer','min:0']]);
        DB::transaction(function () use ($request,$project,$post,$calendar,$workflow,$data) {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            abort_unless($calendar->enabled($project),403);
            $post = $calendar->posts($project)->lockForUpdate()->findOrFail($post->id);
            $workflow->ensureVersion($post,(int)$data['workflow_version']);
            $target = SmoStatus::query()->where('is_active',true)->lockForUpdate()->findOrFail($data['smo_status_id']);
            $workflow->changeStatus($project,$post,$request->user(),$target,$data['remarks'] ?? null);
        });
        return response()->json(['message'=>'Post status updated successfully.']);
    }
}
