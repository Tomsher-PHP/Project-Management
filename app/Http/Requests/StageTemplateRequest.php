<?php

namespace App\Http\Requests;

use App\Models\ProjectStage;
use App\Models\StageTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StageTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $routeParam = $this->route('stageTemplate');
        $id = $routeParam instanceof StageTemplate ? $routeParam->getKey() : $routeParam;

        $rules = [
            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('stage_templates', 'name')->ignore($id)->whereNull('deleted_at'),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ];

        if ($this->isMethod('POST')) {
            $rules['stage_ids'] = ['required', 'array', 'min:1'];
            $rules['stage_ids.*'] = [
                'required',
                'integer',
                'distinct',
                Rule::exists('project_stages', 'id')->where(function ($query) {
                    $query->where('is_active', true)->whereNull('deleted_at');
                }),
            ];
        }

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $isActive = $this->has('is_active') ? $this->boolean('is_active') : true;
            $isDefault = $this->boolean('is_default');

            if ($isDefault && ! $isActive) {
                $validator->errors()->add('is_default', 'An inactive template cannot be set as the default template.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Template name is required.',
            'name.max' => 'Template name may not be greater than 150 characters.',
            'name.unique' => 'A stage template with this name already exists.',
            'stage_ids.required' => 'A template must contain at least one stage.',
            'stage_ids.min' => 'A template must contain at least one stage.',
            'stage_ids.*.distinct' => 'Duplicate stages are not allowed within the same template.',
            'stage_ids.*.exists' => 'Only active master stages can be added to a template.',
        ];
    }
}
