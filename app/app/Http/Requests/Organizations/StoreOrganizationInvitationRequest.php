<?php

namespace App\Http\Requests\Organizations;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Services\TeamMemberQuota;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreOrganizationInvitationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }

        if ($this->filled('role') || ! is_array($this->input('permissions'))) {
            return;
        }

        $role = OrganizationRole::fromPermissions($this->input('permissions'));

        if ($role?->isAssignable()) {
            $this->merge(['role' => $role->value]);
        }
    }

    /** The organization being invited into. */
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
        $organization = $this->organization();

        return [
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                Rule::unique('organization_invitations')
                    ->where(fn ($q) => $q->where('organization_id', $organization?->id)->whereNull('accepted_at')),
            ],
            'role' => ['required', Rule::in(OrganizationRole::assignableValues())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'An invitation has already been sent to this email.',
            'role.required' => 'Choose a role.',
            'role.in' => 'Choose Creator, Publisher, Approver, or Manager.',
        ];
    }

    public function role(): OrganizationRole
    {
        return OrganizationRole::from($this->validated('role'));
    }

    public function withValidator(\Illuminate\Validation\Validator $validator): void
    {
        $validator->after(function ($validator) {
            $organization = $this->organization();
            $email = (string) $this->input('email');

            if ($organization === null) {
                return;
            }

            if (! app(TeamMemberQuota::class)->canInviteMembers($organization)) {
                $validator->errors()->add('email', 'Team invitations require a paid plan.');

                return;
            }

            /**
             * An organization holding no spaces has nothing to hand over.
             * Membership is organization-wide now, so the invitation grants
             * "every space this organization holds" — and someone who signs up
             * through one gets no space of their own, so accepting into an
             * empty organization would leave them with access to nothing.
             */
            if (! $organization->spaces()->exists()) {
                $validator->errors()->add('email', 'Create a workspace before inviting people.');

                return;
            }

            if ($organization->user?->email === $email) {
                $validator->errors()->add('email', 'This user is already the owner.');

                return;
            }

            if ($organization->allMembers()->where('email', $email)->exists()) {
                $validator->errors()->add('email', 'This user is already a member.');
            }
        });
    }
}
