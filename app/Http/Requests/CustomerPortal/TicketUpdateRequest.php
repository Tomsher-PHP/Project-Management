<?php

namespace App\Http\Requests\CustomerPortal;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Services\TicketService as CoreTicketService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class TicketUpdateRequest extends FormRequest
{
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
            $sanitized = CoreTicketService::sanitizeHtml($this->input('description'));
            $merged['description'] = CoreTicketService::extractPlainText($sanitized) === '' ? null : $sanitized;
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
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        $guard = (string) config('customer_portal.authentication.guard', 'customer');
        $customer = Auth::guard($guard)->user();
        $ticketId = (int) $this->route('ticket');

        $existingCategoryId = null;
        if ($customer instanceof Customer && $ticketId > 0) {
            $existingCategoryId = Ticket::query()
                ->forCustomer($customer)
                ->whereKey($ticketId)
                ->value('category_id');
        }

        return [
            'category_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($existingCategoryId): void {
                    $categoryId = (int) $value;
                    $category = TicketCategory::query()->find($categoryId);

                    if (! $category) {
                        $fail('The selected ticket category is invalid.');

                        return;
                    }

                    // Allow preserving an unchanged inactive category, but reject switching to an inactive one.
                    if (! $category->is_active && (int) $existingCategoryId !== $categoryId) {
                        $fail('The selected ticket category is inactive.');
                    }
                },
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
                'required',
                'string',
                Rule::in(array_keys(Ticket::priorities())),
            ],
            'removed_attachment_ids' => [
                'nullable',
                'array',
            ],
            'removed_attachment_ids.*' => [
                'integer',
                'min:1',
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
            'category_id.required' => 'Please select a ticket category.',
            'subject.required' => 'The ticket subject is required.',
            'subject.max' => 'The ticket subject may not exceed 255 characters.',
            'description.required' => 'The ticket description is required.',
            'priority.required' => 'Please select a priority.',
            'priority.in' => 'The selected ticket priority is invalid.',
        ];
    }
}
