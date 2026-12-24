<?php

namespace App\Http\Requests;

use App\Models\ProjectStage;
use App\Models\StageTemplate;
use Illuminate\Foundation\Http\FormRequest;

class StageTemplateItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'stage_ids' => ['required', 'array', 'min:1'],
            'stage_ids.*' => ['required', 'integer', 'distinct', 'exists:project_stages,id'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $stageIds = array_map('intval', (array) $this->input('stage_ids', []));
            if ($stageIds === []) {
                return;
            }

            /** @var StageTemplate|null $template */
            $template = $this->route('stageTemplate');
            $existingStageIds = $template instanceof StageTemplate
                ? $template->items()->pluck('project_stage_id')->map(fn ($id) => (int) $id)->all()
                : [];

            $newlyAddedStageIds = array_values(array_diff($stageIds, $existingStageIds));
            if ($newlyAddedStageIds === []) {
                return;
            }

            $activeNewCount = ProjectStage::query()
                ->active()
                ->whereIn('id', $newlyAddedStageIds)
                ->count();

            if ($activeNewCount !== count($newlyAddedStageIds)) {
                $validator->errors()->add('stage_ids', 'Only active master stages can be newly added to a template.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'stage_ids.required' => 'A template must contain at least one stage.',
            'stage_ids.min' => 'A template must contain at least one stage.',
            'stage_ids.*.distinct' => 'Duplicate stages are not allowed within the same template.',
            'stage_ids.*.exists' => 'One or more selected stages are invalid.',
        ];
    }
}
