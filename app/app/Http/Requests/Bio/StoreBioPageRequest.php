<?php

namespace App\Http\Requests\Bio;

use App\Enums\BioTheme;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBioPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9\-]*[a-z0-9]$/', 'unique:bio_pages,slug'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'theme' => ['required', 'string', Rule::in(array_column(BioTheme::cases(), 'value'))],
        ];
    }
}
