<?php

namespace App\Http\Requests\Analytics;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The reporting window, shared by the index and show endpoints.
 *
 * Both endpoints take the same two query parameters and hand them to
 * AnalyticsRange, which is what clamps and defaults them; the rules here only
 * reject input that is not a date at all, so a caller gets a 422 naming the
 * parameter instead of silently falling back to the last seven days.
 */
class AnalyticsReportRequest extends FormRequest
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
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.date' => 'The from parameter must be a date, for example 2026-07-01.',
            'to.date' => 'The to parameter must be a date, for example 2026-07-31.',
        ];
    }
}
