<?php

namespace App\Http\Requests\Media;

use App\Services\Media\MediaLimits;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SignMediaRequest extends FormRequest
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
            'mime' => ['required', 'string', Rule::in((array) config('media.limits.mimes'))],
            /**
             * The size of the file about to be uploaded. Optional, and taken on
             * trust — the object is measured again once it lands. Sending it
             * buys an immediate refusal instead of discovering the file was too
             * large after transferring it.
             */
            'size' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $violation = app(MediaLimits::class)->uploadViolation(
                    $this->integer('size') ?: null,
                    $this->input('mime'),
                );

                if ($violation !== null) {
                    $validator->errors()->add('size', $violation);
                }
            },
        ];
    }
}
