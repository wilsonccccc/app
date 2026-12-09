<?php

namespace App\Http\Requests\Reviews;

use App\Models\Space;
use Illuminate\Foundation\Http\FormRequest;

class StoreReviewCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $space = $this->route('space');
        $user = $this->user();

        return $space instanceof Space
            && $user !== null
            && $space->isAccessibleBy($user)
            && ! $space->isReadOnlyBy($user);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
        ];
    }
}
