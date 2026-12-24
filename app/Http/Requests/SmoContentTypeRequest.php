<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SmoContentTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (
            $this->isMethod('POST')
            && blank($this->input('code'))
            && is_string($this->input('name'))
        ) {
            $this->merge([
                'code' => Str::slug($this->input('name'), '_'),
            ]);
        }
    }

    public function rules(): array
    {
        $rules = [
            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'sort_order' => [
                'required',
                'integer',
                'min:0',
                'max:4294967295',
            ],
        ];

        if ($this->isMethod('POST')) {
            $rules['code'] = [
                'required',
                'string',
                'max:100',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('smo_content_types', 'code'),
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Please enter the content type name.',
            'code.required' => 'Please enter a valid content type code.',
            'code.unique' => 'This content type code already exists.',
            'code.regex' => 'Code must contain only lowercase letters, numbers and underscores.',
            'sort_order.required' => 'Please enter the sort order.',
        ];
    }
}