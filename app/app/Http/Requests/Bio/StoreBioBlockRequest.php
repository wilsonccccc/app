<?php

namespace App\Http\Requests\Bio;

use App\Enums\BioBlockType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBioBlockRequest extends FormRequest
{
    use ValidatesBioBlockContent;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $rules = [
            'type' => ['required', 'string', Rule::in(array_column(BioBlockType::cases(), 'value'))],
            'content' => ['required', 'array'],
            'is_visible' => ['sometimes', 'boolean'],
        ];

        return array_merge($rules, $this->contentRules($this->input('type')));
    }
}
