<?php

namespace App\Http\Requests\Media;

use Illuminate\Foundation\Http\FormRequest;

class IngestMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'url' => ['required', 'string'],
            'type' => ['nullable', 'string'],
            'mime' => ['nullable', 'string'],
            'name' => ['nullable', 'string', 'max:255'],
        ];
    }
}
