<?php

namespace App\Http\Requests\Posts;

use App\Enums\ScheduledCommentStatus;
use App\Models\ScheduledComment;
use App\Rules\CommentContentLength;
use Illuminate\Foundation\Http\FormRequest;

class UpdateScheduledCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $comment = $this->route('scheduledComment');

        if (! $comment instanceof ScheduledComment || $comment->user_id !== $this->user()?->id) {
            return false;
        }

        return in_array($comment->status, [ScheduledCommentStatus::Pending, ScheduledCommentStatus::Scheduled], true);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $comment = $this->route('scheduledComment');

        return [
            'content' => ['sometimes', 'string', new CommentContentLength(
                CommentContentLength::for($comment instanceof ScheduledComment ? $comment->account?->social : null),
            )],
            'delay_minutes' => ['sometimes', 'integer', 'min:1', 'max:10080'],
        ];
    }
}
