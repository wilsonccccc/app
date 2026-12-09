<?php

namespace App\Http\Requests\Posts;

use App\Enums\PostStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPostRequest extends FormRequest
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
            'status' => ['sometimes', Rule::enum(PostStatus::class)],
            'statuses' => ['sometimes', 'array'],
            'statuses.*' => [Rule::enum(PostStatus::class)],
            'account_id' => ['sometimes', 'integer'],
            'account_ids' => ['sometimes', 'array'],
            'account_ids.*' => ['integer'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
