<?php

namespace App\Http\Requests\Posts;

use App\Models\Post;
use App\Rules\CommentContentLength;
use Illuminate\Foundation\Http\FormRequest;

class StoreScheduledCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $post = $this->route('post');

        return $post instanceof Post && $post->user_id === $this->user()?->id;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $post = $this->route('post');

        return [
            'content' => ['required', 'string', new CommentContentLength(
                CommentContentLength::for($post instanceof Post ? $post->account?->social : null),
            )],
            'delay_minutes' => ['required', 'integer', 'min:1', 'max:10080'],
        ];
    }
}
