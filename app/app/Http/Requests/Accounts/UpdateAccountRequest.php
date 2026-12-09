<?php

namespace App\Http\Requests\Accounts;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            /**
             * Whether the account is active. An inactive account is parked, not
             * disconnected: it publishes nothing and disappears from the
             * composer and the bio page, while its connection, posts and
             * analytics survive untouched.
             */
            'is_active' => ['required', 'boolean'],
        ];
    }
}
