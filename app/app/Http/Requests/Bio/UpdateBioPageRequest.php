<?php

namespace App\Http\Requests\Bio;

use App\Enums\BioTheme;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBioPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private const HEX_COLOR = 'regex:/^#([0-9a-f]{6}|[0-9a-f]{8})$/i';

    /** @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $bioPage = $this->route('space')->bioPage;

        return [
            'slug' => ['sometimes', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9\-]*[a-z0-9]$/', Rule::unique('bio_pages', 'slug')->ignore($bioPage?->id)],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'theme' => ['sometimes', 'string', Rule::in(array_column(BioTheme::cases(), 'value'))],
            'settings' => ['sometimes', 'array:colors,btn_radius,font'],
            'settings.colors' => ['required_with:settings', 'array:bg,text,btn_bg,btn_text,btn_border'],
            'settings.colors.bg' => ['required_with:settings', 'string', self::HEX_COLOR],
            'settings.colors.text' => ['required_with:settings', 'string', self::HEX_COLOR],
            'settings.colors.btn_bg' => ['required_with:settings', 'string', self::HEX_COLOR],
            'settings.colors.btn_text' => ['required_with:settings', 'string', self::HEX_COLOR],
            'settings.colors.btn_border' => ['nullable', 'string', self::HEX_COLOR],
            'settings.btn_radius' => ['required_with:settings', Rule::in(['sharp', 'rounded', 'pill'])],
            'settings.font' => ['required_with:settings', Rule::in(array_keys(config('bio.fonts')))],
            'is_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
