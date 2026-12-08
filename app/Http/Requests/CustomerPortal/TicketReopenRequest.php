<?php

namespace App\Http\Requests\CustomerPortal;

use App\Services\TicketService as CoreTicketService;
use Illuminate\Foundation\Http\FormRequest;

class TicketReopenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize and sanitize reopening reason content before validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('reason') && is_string($this->input('reason'))) {
            $sanitized = CoreTicketService::sanitizeHtml($this->input('reason'));
            $this->merge([
                'reason' => CoreTicketService::extractPlainText($sanitized) === '' ? null : $sanitized,
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => [
                'required',
                'string',
                'max:65535',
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
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Please enter a reason for reopening this ticket.',
            'attachments.max' => 'You may upload at most 5 attachments when reopening.',
            'attachments.*.mimes' => 'Allowed file types: jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx, txt.',
            'attachments.*.max' => 'Each attachment may not exceed 10 MB.',
        ];
    }
}
