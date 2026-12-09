<?php

namespace App\Http\Requests\Analytics;

use App\Services\Analytics\Reporting\PostList;

/**
 * The post list's window, ordering and page.
 *
 * It extends the report request because the window is the same window and must
 * stay the same window — the list and the report are read side by side, and a
 * `from` that parsed differently between them would put a post in one and not
 * the other.
 *
 * `sort` is only checked to be a string here. Which keys exist depends on the
 * account's metric catalogue, which this request cannot see, so PostList raises
 * the 422 that names them.
 */
class AnalyticsPostsRequest extends AnalyticsReportRequest
{
    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'sort' => ['sometimes', 'string'],
            'dir' => ['sometimes', 'in:asc,desc'],
            'per_page' => ['sometimes', 'integer', 'min:'.PostList::MIN_PER_PAGE, 'max:'.PostList::MAX_PER_PAGE],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'dir.in' => 'The dir parameter must be asc or desc.',
            'per_page.min' => 'The per_page parameter must be between '.PostList::MIN_PER_PAGE.' and '.PostList::MAX_PER_PAGE.'.',
            'per_page.max' => 'The per_page parameter must be between '.PostList::MIN_PER_PAGE.' and '.PostList::MAX_PER_PAGE.'.',
            'page.min' => 'The page parameter starts at 1.',
        ];
    }
}
