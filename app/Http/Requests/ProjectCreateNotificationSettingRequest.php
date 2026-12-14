<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProjectCreateNotificationSettingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'is_enabled' => ['nullable', 'boolean'],
            'to_user_ids' => ['nullable', 'array'],
            'to_user_ids.*' => ['exists:users,id'],
            'to_emails' => ['nullable', 'array'],
            'to_emails.*' => ['required', 'string', 'email', 'max:255'],
            'cc_user_ids' => ['nullable', 'array'],
            'cc_user_ids.*' => ['exists:users,id'],
            'cc_emails' => ['nullable', 'array'],
            'cc_emails.*' => ['required', 'string', 'email', 'max:255'],
        ];
    }

    /**
     * Custom validation logic.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $this->validateUniqueEmails($validator, 'to_emails');
            $this->validateUniqueEmails($validator, 'cc_emails');
        });
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_enabled' => filter_var($this->input('is_enabled', false), FILTER_VALIDATE_BOOLEAN),
            'to_emails' => $this->parseEmailInput($this->input('to_emails', [])),
            'cc_emails' => $this->parseEmailInput($this->input('cc_emails', [])),
        ]);
    }

    /**
     * Custom attribute names.
     */
    public function attributes(): array
    {
        return [
            'to_user_ids.*' => 'TO user recipient',
            'to_emails' => 'TO additional email recipients',
            'to_emails.*' => 'TO email address',
            'cc_user_ids.*' => 'CC user recipient',
            'cc_emails' => 'CC additional email recipients',
            'cc_emails.*' => 'CC email address',
        ];
    }

    /**
     * Parse newline- or comma-separated email input into a trimmed array.
     */
    protected function parseEmailInput(mixed $rawEmails): array
    {
        $parsedEmails = [];
        $items = is_string($rawEmails) ? [$rawEmails] : (is_array($rawEmails) ? $rawEmails : []);

        foreach ($items as $item) {
            if (!is_string($item)) {
                continue;
            }
            foreach (preg_split('/[\r\n,]+/', $item) as $line) {
                $trimmed = trim($line);
                if ($trimmed !== '') {
                    $parsedEmails[] = $trimmed;
                }
            }
        }

        return $parsedEmails;
    }

    /**
     * Ensure no duplicate email addresses appear in a given email field.
     */
    protected function validateUniqueEmails(Validator $validator, string $field): void
    {
        $emails = $this->input($field, []);
        if (!is_array($emails)) {
            return;
        }

        $seen = [];
        foreach ($emails as $index => $email) {
            $trimmed = strtolower(trim((string) $email));
            if ($trimmed === '') {
                continue;
            }
            if (in_array($trimmed, $seen, true)) {
                $validator->errors()->add("{$field}.{$index}", "The email address '{$email}' is duplicated.");
            } else {
                $seen[] = $trimmed;
            }
        }
    }
}
