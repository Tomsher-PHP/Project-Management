<?php

namespace App\Http\Requests;

use App\Models\TicketMessage;
use App\Services\TicketService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            $sanitized = TicketService::sanitizeHtml($this->input('body'));
            $this->merge([
                'body' => TicketService::extractPlainText($sanitized) === '' ? null : $sanitized,
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'message_type' => [
                'required',
                'string',
                Rule::in([
                    TicketMessage::TYPE_STAFF_REPLY,
                    TicketMessage::TYPE_INTERNAL_NOTE,
                ]),
            ],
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
            'message_type.required' => 'Please select a message type.',
            'message_type.in' => 'Unsupported message type selected.',
            'body.required' => 'Please enter a message before submitting.',
            'attachments.max' => 'You may upload at most 5 attachments per message.',
            'attachments.*.mimes' => 'Allowed file types: jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx, txt.',
            'attachments.*.max' => 'Each attachment may not exceed 10 MB.',
        ];
    }
}
