<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectSmoRequirementHistory;
use App\Models\ProjectSmoPostStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProjectSmoHistoryController extends Controller
{
    public function index(Request $request, Project $project)
    {
        abort_if($project->trashed(),404);
        abort_unless($request->user()->can('view',$project) && $request->user()->can('project_smo.view'),403);
        $filters = $request->validate(['type'=>['nullable',Rule::in(['requirements','status'])],
            'page'=>['nullable','integer','min:1','max:100000'],'timeline_id'=>['nullable','integer','min:1'],
            'post_reference'=>['nullable','integer','min:1'],
            'subject_type'=>['nullable',Rule::in(['configuration','additional_requirement','timeline'])]]);
        $type = $filters['type'] ?? 'requirements';
        $query = $type === 'status' ? ProjectSmoPostStatusHistory::query() : ProjectSmoRequirementHistory::query();
        $records = $query->where('project_id',$project->id)
            ->when(!empty($filters['timeline_id']),fn ($q) => $q->where('project_timeline_id',$filters['timeline_id']))
            ->when($type === 'requirements' && !empty($filters['subject_type']),fn ($q) => $q->where('subject_type',$filters['subject_type']))
            ->when($type === 'status' && !empty($filters['post_reference']),fn ($q) => $q->where('post_reference',$filters['post_reference']))
            ->latest('id')->paginate(20)->withQueryString();
        $timelines = $project->projectTimelines()->orderByDesc('start_date')->get();
        return view('projects.partials.tabs.smo.history',compact('project','records','type','timelines','filters'));
    }
}
