<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\ProjectSmoContentConfiguration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProjectSmoContentConfigurationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');
        $configuration = $this->route('configuration');
        abort_unless($project instanceof Project, 404);
        abort_if($configuration && (!($configuration instanceof ProjectSmoContentConfiguration) || (int) $configuration->project_id !== (int) $project->id), 404);
        return !$project->trashed() && $this->user()->can('project_smo.view')
            && $this->user()->can('project_smo.manage_configurations') && $this->user()->can('update', $project);
    }

    protected function prepareForValidation(): void
    {
        // Backward compatibility for a request from the previous single-type modal.
        $rows = $this->input('configurations');
        $oldType = $this->input('smo_content_type_id');
        if (is_array($rows) && $oldType !== null) {
            foreach ($rows as &$row) {
                if (is_array($row) && !array_key_exists('smo_content_type_id', $row)) {
                    $row['smo_content_type_id'] = $oldType;
                }
            }
            unset($row);
            $this->merge(['configurations' => $rows]);
        }
    }

    public function rules(): array
    {
        $editing = $this->route('configuration');
        return [
            'change_reason' => [$editing ? 'required' : 'nullable', 'string', 'max:2000'],
            'configurations' => ['required', 'array', 'min:1', $editing ? 'max:1' : 'max:100'],
            'configurations.*' => ['required', 'array:smo_platform_id,smo_content_type_id,monthly_target,schedule_type,schedule_rules,is_active'],
            'configurations.*.smo_platform_id' => ['required', 'integer', Rule::exists('smo_platforms', 'id')],
            'configurations.*.smo_content_type_id' => ['required', 'integer', Rule::exists('smo_content_types', 'id')],
            'configurations.*.monthly_target' => ['required', 'integer', 'min:1', 'max:28'],
            'configurations.*.schedule_type' => ['required', Rule::in(['fixed_dates', 'recurring_weekdays'])],
            'configurations.*.is_active' => ['required', 'boolean'],
            'configurations.*.schedule_rules' => ['required', 'array:days,last_day,weekdays,occurrences'],
            'configurations.*.schedule_rules.days' => ['sometimes', 'array', 'max:28'],
            'configurations.*.schedule_rules.days.*' => ['required', 'integer', 'between:1,28'],
            'configurations.*.schedule_rules.last_day' => ['sometimes', 'boolean'],
            'configurations.*.schedule_rules.weekdays' => ['sometimes', 'array', 'max:7'],
            'configurations.*.schedule_rules.weekdays.*' => ['required', 'integer', 'between:1,7'],
            'configurations.*.schedule_rules.occurrences' => ['sometimes', 'array', 'max:4'],
            'configurations.*.schedule_rules.occurrences.*' => ['required', 'integer', 'between:1,4'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) return;
            $seen = [];
            foreach ($this->input('configurations') as $key => $configuration) {
                $pair = (int) $configuration['smo_platform_id'].':'.(int) $configuration['smo_content_type_id'];
                if (isset($seen[$pair])) {
                    $validator->errors()->add("configurations.$key.smo_content_type_id", 'A platform can have multiple content types, but each platform/content type combination must be unique.');
                }
                $seen[$pair] = true;
                $rules = $configuration['schedule_rules'];
                $field = "configurations.$key.schedule_rules";
                $target = (int) $configuration['monthly_target'];
                if ($configuration['schedule_type'] === 'fixed_dates') {
                    $days = array_map('intval', $rules['days'] ?? []);
                    $lastDay = (bool) ($rules['last_day'] ?? false);
                    if (count($days) !== count(array_unique($days))) {
                        $validator->errors()->add($field, 'Posting dates must be unique.');
                    }
                    if ($lastDay && in_array(28, $days, true)) {
                        $validator->errors()->add($field, 'The 28th and last day overlap in February.');
                    }
                    $count = count($days) + (int) $lastDay;
                } else {
                    $days = array_map('intval', $rules['weekdays'] ?? []);
                    $occurrences = array_map('intval', $rules['occurrences'] ?? []);
                    if (count($days) !== count(array_unique($days)) || count($occurrences) !== count(array_unique($occurrences))) {
                        $validator->errors()->add($field, 'Weekdays and occurrences must be unique.');
                    }
                    $count = count($days) * count($occurrences);
                }
                if ($count !== $target) {
                    $validator->errors()->add($field, "Select exactly $target posting days for this platform and content type.");
                }
            }
        });
    }

    public function normalizedConfigurations(): array
    {
        $data = $this->validated();
        $sort = static function (array $values): array {
            $values = array_values(array_map('intval', $values)); sort($values); return $values;
        };
        return array_values(array_map(static function (array $row) use ($sort): array {
            $rules = $row['schedule_rules'];
            return [
                'smo_content_type_id' => (int) $row['smo_content_type_id'],
                'smo_platform_id' => (int) $row['smo_platform_id'],
                'monthly_target' => (int) $row['monthly_target'],
                'schedule_type' => $row['schedule_type'],
                'schedule_rules' => $row['schedule_type'] === 'fixed_dates'
                    ? ['days' => $sort($rules['days'] ?? []), 'last_day' => (bool) ($rules['last_day'] ?? false)]
                    : ['weekdays' => $sort($rules['weekdays'] ?? []), 'occurrences' => $sort($rules['occurrences'] ?? [])],
                'is_active' => (bool) $row['is_active'],
            ];
        }, $data['configurations']));
    }
}
