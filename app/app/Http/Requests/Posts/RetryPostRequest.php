<?php

namespace App\Http\Requests\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;

class RetryPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $post = $this->route('post');

        if (! $post instanceof Post) {
            return false;
        }

        if ($post->user_id !== $this->user()->id) {
            return false;
        }

        if ($post->parent_id !== null) {
            return false;
        }

        return $post->status === PostStatus::Error;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
