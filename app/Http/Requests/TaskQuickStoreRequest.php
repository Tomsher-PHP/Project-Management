<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesAgileTaskPlacement;
use App\Models\HandoffRequest;
use App\Models\Project;
use App\Models\ProjectTimeline;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TaskQuickStoreRequest extends FormRequest
{
    use ValidatesAgileTaskPlacement;

    protected function prepareForValidation(): void
    {
        $note = $this->input('note');

        if (is_string($note)) {
            $plainText = trim(str_replace("\xc2\xa0", ' ', strip_tags($note)));

            $this->merge([
                'note' => $plainText === '' ? null : $note,
            ]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $project = $this->resolveProject();
        $projectId = $project?->id;
        $routeProject = $this->route('project');
        $requestTypes = config('project_constants.task_request_types', []);

        return [
            'project_id' => [
                Rule::requiredIf(blank($routeProject)),
                'nullable',
                'integer',
                Rule::exists('projects', 'id'),
            ],
            'project_timeline_id' => [
                Rule::excludeIf(
                    fn () => $this->input('request_type') === Task::REQUEST_TYPE_SELF
                        || ! $this->user()?->can('task.create')
                ),
                'nullable',
                'integer',
                Rule::exists('project_timelines', 'id')->where(
                    fn ($query) => $query
                        ->where('project_id', $projectId)
                        ->whereNull('deleted_at')
                        ->whereIn('status', [
                            ProjectTimeline::STATUS_ACTIVE,
                            ProjectTimeline::STATUS_COMPLETED,
                        ])
                ),
            ],
            'handoff_request_id' => [
                'nullable',
                'integer',
                Rule::exists('handoff_requests', 'id'),
                function ($attribute, $value, $fail) {
                    if (blank($value)) {
                        return;
                    }
                    $handoffRequest = HandoffRequest::find($value);
                    if (!$handoffRequest) {
                        return;
                    }

                    if (!in_array($handoffRequest->status, [HandoffRequest::STATUS_PENDING, HandoffRequest::STATUS_NOTED], true)) {
                        $fail('The selected handoff request is no longer pending or noted.');
                        return;
                    }

                    if ($this->input('request_type') === 'self') {
                        if (!Gate::allows('request-task')) {
                            $fail('You do not have permission to request a task.');
                            return;
                        }
                        if ((int) $handoffRequest->target_user_id !== (int) auth()->id()) {
                            $fail('Only the designated target user can request a task from this handoff.');
                            return;
                        }
                    }
                },
            ],
            'request_type' => ['nullable', Rule::in($requestTypes)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'note' => ['nullable', 'string'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['nullable', 'file', 'mimes:pdf,xls,xlsx,doc,docx,ppt,pptx,jpg,jpeg,png', 'max:1048576'],
            'project_milestone_id' => [
                'nullable',
                'integer',
                Rule::exists('project_milestones', 'id')->where(
                    fn($query) => $query->where('project_id', $projectId)->whereNull('deleted_at')
                ),
            ],
            'project_sprint_id' => [
                'nullable',
                'integer',
                Rule::exists('project_sprints', 'id')->where(
                    fn($query) => $query->where('project_id', $projectId)->whereNull('deleted_at')
                ),
            ],
            'parent_task_id' => [
                'nullable',
                'integer',
                Rule::exists('tasks', 'id')->where(
                    fn($query) => $query->where('project_id', $projectId)
                ),
            ],
            'task_type_id' => ['nullable', 'integer', Rule::exists('task_types', 'id')->where(fn($query) => $query->where('is_active', true))],
            'task_mode_id' => ['nullable', 'integer', Rule::exists('task_modes', 'id')->where(fn($query) => $query->where('is_active', true))],
            'priority' => ['nullable', Rule::in(array_keys(config('project_constants.task_priorities', [])))],
            'current_assignee_id' => [
                'nullable',
                'integer',
                Rule::exists('project_members', 'user_id')->where(
                    fn($query) => $query
                        ->where('project_id', $projectId)
                        ->whereNull('removed_at')
                        ->where('is_active', true)
                ),
            ],
            'current_assignee_ids' => ['nullable', 'array'],
            'current_assignee_ids.*' => [
                'nullable',
                'integer',
                Rule::exists('project_members', 'user_id')->where(
                    fn($query) => $query
                        ->where('project_id', $projectId)
                        ->whereNull('removed_at')
                        ->where('is_active', true)
                ),
            ],
            'due_date_time' => ['required', 'date'],
            'completed_at' => ['nullable', 'date'],
            'estimated_time_minutes' => ['nullable', 'integer', 'min:0'],
            'is_billable' => ['nullable', 'boolean'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'project_id.required' => 'Please choose a project.',
            'project_id.exists' => 'The selected project is invalid.',
            'project_timeline_id.exists' => 'The selected project timeline is invalid.',
            'request_type.in' => 'The selected request type is invalid.',
            'name.required' => 'Please enter a task name.',
            'project_milestone_id.exists' => 'The selected milestone is invalid.',
            'project_sprint_id.exists' => 'The selected sprint is invalid.',
            'parent_task_id.exists' => 'The selected parent task is invalid.',
            'task_type_id.exists' => 'The selected task type is invalid.',
            'task_mode_id.exists' => 'The selected task mode is invalid.',
            'current_assignee_id.exists' => 'The selected assignee is invalid.',
            'current_assignee_ids.*.exists' => 'The selected assignee is invalid.',
            'due_date_time.required' => 'Please select a due date.',
            'due_date_time.date' => 'The selected due date is invalid.',
            'estimated_time_minutes.min' => 'Estimate time cannot be less than 0 minutes.',
            'tag_ids.*.max' => 'Tags cannot be longer than 100 characters.',
            'attachments.max' => 'You can attach up to 5 files.',
            'attachments.*.mimes' => 'Allowed file types: pdf, xls, xlsx, doc, docx, ppt, pptx, jpg, jpeg, png.',
            'attachments.*.max' => 'Maximum file size is 1GB per file.',
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $project = $this->resolveProject();
                $projectId = $project?->id;
                $parentTaskId = $this->nullableIntegerInput('parent_task_id');
                $projectMilestoneId = $this->nullableIntegerInput('project_milestone_id');
                $selectedSprintId = $this->nullableIntegerInput('project_sprint_id');
                $requestType = $this->input('request_type', 'assigned');

                if (($this->filled('note') || $this->hasFile('attachments')) && ! $this->user()?->can('task.add_notes_files')) {
                    $validator->errors()->add('note', 'You do not have permission to add notes and files to tasks.');
                }

                if (! $project || ! $projectId) {
                    return;
                }

                $isAccessibleProject = Project::query()
                    ->accessibleBy($this->user())
                    ->whereKey($projectId)
                    ->exists();

                if (! $isAccessibleProject) {
                    $validator->errors()->add('project_id', 'The selected project is invalid.');

                    return;
                }

                $this->validateAgileTaskPlacement(
                    $validator,
                    $project,
                    $projectId,
                    $projectMilestoneId,
                    $selectedSprintId
                );

                if ($requestType === 'self' && $this->user()?->id) {
                    $isProjectMember = $project->activeMembers()
                        ->whereKey($this->user()->id)
                        ->exists();

                    if (! $isProjectMember) {
                        $validator->errors()->add('project_id', 'You are not allowed to request a task for the selected project.');

                        return;
                    }
                }

                if (! $parentTaskId) {
                    return;
                }

                $parentTask = Task::query()
                    ->where('project_id', $projectId)
                    ->find($parentTaskId);

                if (! $parentTask) {
                    return;
                }

                if ($project?->project_flow === 'linear') {
                    if (! empty($parentTask->project_sprint_id)) {
                        $validator->errors()->add('parent_task_id', 'The selected parent task is invalid.');
                    }

                    return;
                }

                if ($selectedSprintId) {
                    if ((int) $parentTask->project_sprint_id !== $selectedSprintId) {
                        $validator->errors()->add('parent_task_id', 'Please choose a parent task from the selected sprint.');
                    }

                    return;
                }

                $parentTask->loadMissing(['projectMilestone:id,is_backlog', 'projectSprint:id,is_backlog']);

                if ($projectMilestoneId) {
                    if ((int) $parentTask->project_milestone_id !== $projectMilestoneId || ! $parentTask->projectSprint?->is_backlog) {
                        $validator->errors()->add('parent_task_id', "Please choose a parent task from the selected milestone's backlog.");
                    }

                    return;
                }

                if (! $parentTask->projectMilestone?->is_backlog || ! $parentTask->projectSprint?->is_backlog) {
                    $validator->errors()->add('parent_task_id', 'Please choose a parent task from the project backlog.');
                }
            },
        ];
    }

    protected function resolveProject(): ?Project
    {
        $project = $this->route('project');

        if ($project instanceof Project) {
            return $project;
        }

        $projectId = $project ?: $this->input('project_id');

        if (blank($projectId)) {
            return null;
        }

        return Project::query()->find($projectId);
    }
}
