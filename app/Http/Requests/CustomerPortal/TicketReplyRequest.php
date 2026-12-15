<?php

namespace App\Http\Requests\CustomerPortal;

use App\Services\TicketService as CoreTicketService;
use Illuminate\Foundation\Http\FormRequest;

class TicketReplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize and sanitize reply content before validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('body') && is_string($this->input('body'))) {
            $sanitized = CoreTicketService::sanitizeHtml($this->input('body'));
            $this->merge([
                'body' => CoreTicketService::extractPlainText($sanitized) === '' ? null : $sanitized,
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => [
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
            'body.required' => 'Please enter a reply message.',
            'attachments.max' => 'You may upload at most 5 attachments per reply.',
            'attachments.*.mimes' => 'Allowed file types: jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx, txt.',
            'attachments.*.max' => 'Each attachment may not exceed 10 MB.',
        ];
    }
}
