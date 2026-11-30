<?php

namespace App\Http\Requests;

use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize request inputs before validation.
     */
    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('subject') && is_string($this->input('subject'))) {
            $merged['subject'] = trim($this->input('subject'));
        }

        if ($this->has('priority') && is_string($this->input('priority'))) {
            $merged['priority'] = trim($this->input('priority'));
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
            'subject' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],
            'category_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('ticket_categories', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'priority' => [
                'sometimes',
                'required',
                'string',
                Rule::in(array_keys(Ticket::priorities())),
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
            'subject.required' => 'The ticket subject is required.',
            'subject.max' => 'The ticket subject may not exceed 255 characters.',
            'category_id.required' => 'The ticket category is required.',
            'category_id.exists' => 'The selected ticket category is invalid or inactive.',
            'priority.required' => 'The ticket priority is required.',
            'priority.in' => 'The selected ticket priority is invalid.',
        ];
    }
}
