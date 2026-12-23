<?php

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectSmoSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');
        $user = $this->user();

        if (!$project instanceof Project || !$user) {
            return false;
        }

        return !$project->trashed()
            && $user->can('project_smo.view')
            && $user->can('project_smo.manage_settings')
            && $user->can('update', $project);
    }

    public function rules(): array
    {
        if (!$this->boolean('is_enabled')) {
            return [
                'is_enabled' => ['required', 'boolean'],
            ];
        }

        return [
            'is_enabled' => ['required', 'boolean'],

            'posting_user_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'posting_user_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('users', 'id')
                    ->where('is_active', true),
            ],

            'verification_user_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'verification_user_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('users', 'id')
                    ->where('is_active', true),
            ],
        ];
    }
}
