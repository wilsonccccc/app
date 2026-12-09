<?php

namespace App\Http\Requests\Reports;

use App\Enums\ReportRangeMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SharedReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `account_ids` is validated for shape only, never for membership.
     *
     * Checking here that every id belongs to the space would be a second
     * authority on which accounts a report covers, and the two would drift the
     * moment an account is deleted. {@see \App\Models\SharedReport::selectAccounts()}
     * filters the space's live accounts by these ids at render time, so an id
     * that is wrong — or that stops being right later — simply selects nothing.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'account_ids' => ['sometimes', 'nullable', 'array'],
            'account_ids.*' => ['integer'],
            'range_mode' => ['required', Rule::enum(ReportRangeMode::class)],
            'rolling_days' => ['required_if:range_mode,rolling', 'nullable', 'integer', 'min:1', 'max:365'],
            'starts_on' => ['required_if:range_mode,fixed', 'nullable', 'date'],
            'ends_on' => ['required_if:range_mode,fixed', 'nullable', 'date', 'after_or_equal:starts_on'],
        ];
    }

    /**
     * The two range modes are mutually exclusive, so whichever one was not
     * chosen is nulled rather than left holding a stale value from a previous
     * edit — a report switched from fixed to rolling and back would otherwise
     * silently restore dates the user thought they had replaced.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->safe()->all();
        $rolling = ReportRangeMode::from($data['range_mode']) === ReportRangeMode::Rolling;

        return [
            ...$data,
            'account_ids' => ($data['account_ids'] ?? []) === [] ? null : array_values($data['account_ids']),
            'rolling_days' => $rolling ? ($data['rolling_days'] ?? 30) : null,
            'starts_on' => $rolling ? null : ($data['starts_on'] ?? null),
            'ends_on' => $rolling ? null : ($data['ends_on'] ?? null),
        ];
    }
}
