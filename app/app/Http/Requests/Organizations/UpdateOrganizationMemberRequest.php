<?php

namespace App\Http\Requests\Organizations;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateOrganizationMemberRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('role') || ! is_array($this->input('permissions'))) {
            return;
        }

        $role = OrganizationRole::fromPermissions($this->input('permissions'));

        if ($role?->isAssignable()) {
            $this->merge(['role' => $role->value]);
        }
    }

    /** The organization whose member is being assigned a role. */
    public function organization(): ?Organization
    {
        $organization = $this->route('organization');

        return $organization instanceof Organization ? $organization : null;
    }

    public function authorize(): bool
    {
        $organization = $this->organization();

        return $organization !== null && Gate::allows('manageTeam', $organization);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(OrganizationRole::assignableValues())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.required' => 'Choose a role.',
            'role.in' => 'Choose Creator, Publisher, Approver, or Manager.',
        ];
    }

    public function role(): OrganizationRole
    {
        return OrganizationRole::from($this->validated('role'));
    }
}
