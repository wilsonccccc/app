<?php

namespace App\Http\Requests\Backoffice;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexUserRequest extends FormRequest
{
    /**
     * Sort keys the listing accepts, mapped to the column (or count alias) each
     * orders by.
     */
    public const SORTS = [
        'name' => 'name',
        'last_activity' => 'last_activity_at',
        'joined' => 'created_at',
        'accounts' => 'accounts_count',
        'posts' => 'created_posts_count',
    ];

    /** Organization role tabs; see User::scopeWithOrganizationRole(). */
    public const ROLES = ['solo', 'owner', 'member'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string'],
            'activity' => ['nullable', 'string', Rule::in(['inactive'])],
            'plan' => ['nullable', 'string', Rule::in(array_column(User::planFilterOptions(), 'key'))],
            'accounts' => ['nullable', 'string', Rule::in(['with', 'without'])],
            'role' => ['nullable', 'string', Rule::in(self::ROLES)],
            'sort' => ['nullable', 'string', Rule::in(array_keys(self::SORTS))],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
        ];
    }

    public function messages(): array
    {
        return [
            'search.string' => 'Enter a valid search term.',
            'activity.in' => 'Choose a valid activity filter.',
            'plan.in' => 'Choose a valid plan.',
            'accounts.in' => 'Choose a valid accounts filter.',
            'role.in' => 'Choose a valid role.',
            'sort.in' => 'Choose a valid sort column.',
            'direction.in' => 'Choose a valid sort direction.',
        ];
    }
}
