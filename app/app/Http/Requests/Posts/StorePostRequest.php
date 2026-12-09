<?php

namespace App\Http\Requests\Posts;

use Illuminate\Foundation\Http\FormRequest;

class StorePostRequest extends FormRequest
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
        return CreatePostsRules::rules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return CreatePostsRules::messages();
    }
}
