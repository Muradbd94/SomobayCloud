<?php

namespace App\Http\Requests\Settings;

use App\Auth\LoginIdentifier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ProvisionAccountRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['mobile', 'member_number'] as $field) {
            $input = $this->input($field);
            $parsed = is_string($input) ? LoginIdentifier::parse($input) : null;

            if ($parsed !== null && $parsed['column'] === $field) {
                $this->merge([$field => $parsed['value']]);
            }
        }

        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->string('email')->toString())]);
        }
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required_without_all:mobile,member_number', 'nullable', 'string', 'email', 'max:255', 'unique:users,email'],
            'mobile' => ['nullable', 'string', 'regex:/^01[0-9]{9}$/D', 'unique:users,mobile'],
            'member_number' => ['nullable', 'string', 'regex:/^(?!(?:88)?01[0-9]{9}$)[A-Z0-9][A-Z0-9_-]{0,63}$/D', 'unique:users,member_number'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'identity_verified' => ['accepted'],
        ];
    }
}
