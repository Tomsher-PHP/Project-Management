<?php

namespace App\Http\Requests;

use App\Models\Project;
use App\Models\ProjectSmoPost;
use App\Services\ProjectSmoCalendarService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectSmoPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');
        $post = $this->route('post');

        abort_unless($project instanceof Project && $post instanceof ProjectSmoPost, 404);
        $calendar = app(ProjectSmoCalendarService::class);
        abort_unless($calendar->posts($project)->whereKey($post->id)->exists(), 404);

        return $calendar->canWritePosts($this->user(), $project);
    }

    public function rules(): array
    {
        return [
            'workflow_version' => ['required','integer','min:0'],
            'actual_content_type_id' => ['required', 'integer', Rule::exists('smo_content_types', 'id')],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'is_active' => ['required', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf,mp4,mov', 'max:51200'],
            'remove_attachment_ids' => ['nullable', 'array', 'max:20'],
            'remove_attachment_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'actual_content_type_id.required' => 'Select the actual content type for this post.',
            'actual_content_type_id.exists' => 'The selected content type is no longer available.',
            'scheduled_date.required' => 'Select the scheduled posting date.',
            'attachments.max' => 'You can upload up to five files at a time.',
            'attachments.*.mimes' => 'Upload JPG, PNG, WEBP, PDF, MP4 or MOV files.',
            'attachments.*.max' => 'Each attachment must not exceed 50 MB.',
        ];
    }
}
