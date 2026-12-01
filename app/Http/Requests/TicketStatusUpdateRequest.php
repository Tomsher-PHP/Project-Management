<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketStatusUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('reason') && is_string($this->input('reason'))) {
            $trimmed = trim($this->input('reason'));
            $this->merge(['reason' => $trimmed === '' ? null : $trimmed]);
        }
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status_id' => [
                'required',
                'integer',
                Rule::exists('ticket_statuses', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'reason' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status_id.required' => 'Please select a target status.',
            'status_id.exists' => 'The selected ticket status is invalid or inactive.',
            'reason.max' => 'The reason may not exceed 2000 characters.',
        ];
    }
}
