<?php

namespace App\Http\Requests\Organizations;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The organization and its brand, in one request.
 *
 * The two were separate endpoints briefly, which meant one page with two Save
 * buttons and a reader having to work out which fields belonged to which. They
 * are stored in two places — the name is a column, the rest is a jsonb blob —
 * but that is a storage detail, not something the form should expose.
 */
class UpdateOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The name is required rather than nullable: it is the fallback every
     * unbranded report and the sidebar switcher print, so blanking it would
     * leave both with nothing to show.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['sometimes', 'required', 'string', 'timezone:all'],
            'accent' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'footer' => ['sometimes', 'nullable', 'string', 'max:200'],
            'hide_zilfu' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'timezone.timezone' => 'Choose a valid timezone.',
            'accent.regex' => 'The accent must be a hex colour such as #4f46e5.',
        ];
    }

    /**
     * The brand fields only, so a form that posts a subset does not blank the
     * rest of the blob.
     *
     * The name is absent because it is a column of its own, and the logo
     * because it is written by its own upload endpoint — letting a text form
     * carry an S3 key would let one organization point at another's object.
     *
     * @return array<string, mixed>
     */
    public function branding(): array
    {
        return $this->safe()->only(['accent', 'footer', 'hide_zilfu']);
    }
}
