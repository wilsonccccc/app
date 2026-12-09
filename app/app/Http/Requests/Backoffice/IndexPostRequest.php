<?php

namespace App\Http\Requests\Backoffice;

use App\Enums\PostStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'from' => $this->input('from', now()->utc()->subDays(29)->toDateString()),
            'to' => $this->input('to', now()->utc()->addDays(7)->toDateString()),
            'statuses' => $this->input('statuses', array_column(PostStatus::cases(), 'value')),
        ]);
    }

    public function rules(): array
    {
        return [
            'account_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'statuses' => ['required', 'array', 'min:1'],
            'statuses.*' => ['required', 'integer', Rule::enum(PostStatus::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'from.date_format' => 'Choose a valid start date.',
            'to.date_format' => 'Choose a valid end date.',
            'to.after_or_equal' => 'The end date must be on or after the start date.',
            'statuses.required' => 'Select at least one post status.',
            'statuses.*.enum' => 'Select a valid post status.',
        ];
    }
}
