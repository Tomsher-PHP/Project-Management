<?php

namespace App\Http\Requests\CustomerPortal;

use Illuminate\Foundation\Http\FormRequest;

class TicketMarkAsReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'acknowledge_initial' => ['nullable', 'boolean'],
            'message_ids' => ['nullable', 'array'],
            'message_ids.*' => ['integer', 'min:1'],
        ];
    }
}
