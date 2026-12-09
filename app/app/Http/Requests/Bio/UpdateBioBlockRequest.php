<?php

namespace App\Http\Requests\Bio;

use App\Models\BioBlock;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBioBlockRequest extends FormRequest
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
            'content' => ['sometimes', 'array'],
            'is_visible' => ['sometimes', 'boolean'],
        ];

        if (! $this->has('content')) {
            return $rules;
        }

        /** @var BioBlock $block */
        $block = $this->route('block');

        return array_merge($rules, $this->contentRules($block->type->value));
    }
}
