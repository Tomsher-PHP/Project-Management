<?php

namespace App\Http\Requests;

use App\Models\Ticket;
use App\Services\TicketService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketStoreRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize and sanitize inputs before validation.
     */
    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('subject') && is_string($this->input('subject'))) {
            $merged['subject'] = trim($this->input('subject'));
        }

        if ($this->has('description') && is_string($this->input('description'))) {
            $sanitized = TicketService::sanitizeHtml($this->input('description'));
            $merged['description'] = TicketService::extractPlainText($sanitized) === '' ? null : $sanitized;
        }

        if ($this->has('priority') && is_string($this->input('priority'))) {
            $trimmedPriority = trim($this->input('priority'));
            $merged['priority'] = $trimmedPriority === '' ? null : $trimmedPriority;
        }

        if ($this->has('category_id') && $this->input('category_id') === '') {
            $merged['category_id'] = null;
        }

        if (! empty($merged)) {
            $this->merge($merged);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'project_id' => [
                'required',
                'integer',
                Rule::exists('projects', 'id')->whereNull('deleted_at'),
            ],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('ticket_categories', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'subject' => [
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'required',
                'string',
                'max:65535',
            ],
            'priority' => [
                'nullable',
                'string',
                Rule::in(array_keys(Ticket::priorities())),
            ],
            'attachments' => [
                'nullable',
                'array',
                'max:5',
            ],
            'attachments.*' => [
                'file',
                'mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,txt',
                'max:10240',
            ],
        ];
    }

    /**
     * Get custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'project_id.required' => 'Please select a project.',
            'project_id.exists' => 'The selected project is invalid.',
            'category_id.exists' => 'The selected ticket category is invalid or inactive.',
            'subject.required' => 'The ticket subject is required.',
            'subject.max' => 'The ticket subject may not exceed 255 characters.',
            'description.required' => 'The ticket description is required.',
            'priority.in' => 'The selected ticket priority is invalid.',
            'attachments.max' => 'You may upload at most 5 attachments.',
            'attachments.*.mimes' => 'Allowed file types: jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx, txt.',
            'attachments.*.max' => 'Each attachment may not exceed 10 MB.',
        ];
    }
}
