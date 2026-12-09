<?php

namespace App\Http\Requests\Reviews;

use App\Models\Space;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SubmitForApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $space = $this->route('space');

        return $space instanceof Space && Gate::allows('createPosts', $space);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'post_id' => ['required', 'integer'],
            'at' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
