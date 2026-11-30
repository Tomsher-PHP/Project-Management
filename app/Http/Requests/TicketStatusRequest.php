<?php

namespace App\Http\Requests;

use App\Models\TicketStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketStatusRequest extends FormRequest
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
        $merged = [
            'is_default' => $this->boolean('is_default'),
        ];

        if ($this->has('name') && is_string($this->input('name'))) {
            $merged['name'] = trim($this->input('name'));
        }

        if ($this->has('is_active')) {
            $merged['is_active'] = $this->boolean('is_active');
        } elseif ($this->isMethod('post')) {
            $merged['is_active'] = true;
        }

        $this->merge($merged);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $routeParam = $this->route('ticket_status');
        $id = $routeParam instanceof TicketStatus ? $routeParam->id : $routeParam;
        $types = array_keys(TicketStatus::types());

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('ticket_statuses', 'name')
                    ->whereNull('deleted_at')
                    ->ignore($id),
            ],
            'type' => [
                'required',
                'string',
                Rule::in($types),
            ],
            'color' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/',
            ],
            'sort_order' => [
                'required',
                'integer',
                'min:1',
            ],
            'is_default' => [
                'boolean',
            ],
            'is_active' => [
                'sometimes',
                'boolean',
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
            'name.required' => 'The status name is required.',
            'name.unique' => 'This status name has already been taken.',
            'type.required' => 'The status type is required.',
            'type.in' => 'The selected status type is invalid.',
            'color.regex' => 'The color must be a valid hexadecimal colour code (e.g. #3B82F6).',
            'sort_order.required' => 'The sort order is required.',
            'sort_order.integer' => 'The sort order must be an integer.',
            'sort_order.min' => 'The sort order must be at least 1.',
        ];
    }
}
