<?php

namespace App\Http\Requests\CustomerPortal;

use App\Services\CustomerPortal\ProjectService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('search') && is_string($this->input('search'))) {
            $this->merge([
                'search' => trim($this->input('search')),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'status_id' => ['nullable', 'integer', 'min:1'],
            'status_group' => ['nullable', 'string', Rule::in(['in_progress', 'completed'])],
            'project_stage_id' => ['nullable', 'integer', 'min:1'],
            'service_type_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'sort_by' => ['nullable', 'string', Rule::in(ProjectService::ALLOWED_SORT_COLUMNS)],
            'sort_dir' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in(ProjectService::ALLOWED_PER_PAGE)],
        ];
    }

    /**
     * Return sanitized filter values for CustomerPortal\ProjectService.
     *
     * @return array<string, mixed>
     */
    public function filterParams(): array
    {
        $validated = $this->validated();

        return [
            'search' => $validated['search'] ?? '',
            'status_id' => isset($validated['status_id']) ? (int) $validated['status_id'] : null,
            'status_group' => $validated['status_group'] ?? null,
            'project_stage_id' => isset($validated['project_stage_id']) ? (int) $validated['project_stage_id'] : null,
            'service_type_id' => isset($validated['service_type_id']) ? (int) $validated['service_type_id'] : null,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'sort_by' => $validated['sort_by'] ?? null,
            'sort_dir' => $validated['sort_dir'] ?? 'asc',
            'per_page' => isset($validated['per_page']) ? (int) $validated['per_page'] : ProjectService::DEFAULT_PER_PAGE,
        ];
    }
}
