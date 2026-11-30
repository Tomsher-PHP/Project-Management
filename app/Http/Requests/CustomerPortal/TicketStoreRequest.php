<?php

namespace App\Http\Requests\CustomerPortal;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Ticket;
use App\Services\TicketService as CoreTicketService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class TicketStoreRequest extends FormRequest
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
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        $guard = (string) config('customer_portal.authentication.guard', 'customer');
        $customer = Auth::guard($guard)->user();

        return [
            'project_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($customer): void {
                    if (! $customer instanceof Customer) {
                        $fail('The selected project is invalid or ineligible.');

                        return;
                    }

                    $eligible = Project::query()
                        ->forCustomer($customer)
                        ->whereKey((int) $value)
                        ->whereHas('projectStatus', function ($statusQuery) {
                            $statusQuery->whereIn('type', [
                                ProjectStatus::TYPE_OPEN,
                                ProjectStatus::TYPE_IN_PROGRESS,
                                ProjectStatus::TYPE_COMPLETED,
                            ]);
                        })
                        ->exists();

                    if (! $eligible) {
                        $fail('The selected project is invalid or ineligible.');
                    }
                },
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
            'category_id.exists' => 'The selected ticket category is invalid or inactive.',
            'subject.required' => 'The ticket subject is required.',
            'subject.max' => 'The ticket subject may not exceed 255 characters.',
            'description.required' => 'The ticket description is required.',
            'priority.in' => 'The selected ticket priority is invalid.',
        ];
    }
}
