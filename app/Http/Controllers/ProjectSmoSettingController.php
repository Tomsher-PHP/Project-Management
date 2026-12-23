<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectSmoSettingRequest;
use App\Models\Project;
use App\Services\ProjectSmoViewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ProjectSmoSettingController extends Controller
{
    public function update(ProjectSmoSettingRequest $request, Project $project, ProjectSmoViewService $view): JsonResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($project, $data, $request) {
            $lockedProject = Project::query()->lockForUpdate()->findOrFail($project->id);
            $setting = $lockedProject->smoSetting()->updateOrCreate([], ['is_enabled' => $request->boolean('is_enabled')]);
            if ($setting->is_enabled) {
                $setting->postingUsers()->sync($data['posting_user_ids']);
                $setting->verificationUsers()->sync($data['verification_user_ids']);
            }
        });
        return response()->json(['message' => 'SMO settings saved successfully.', 'html' => $view->render($project)]);
    }
}
