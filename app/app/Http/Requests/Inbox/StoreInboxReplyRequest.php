<?php

namespace App\Http\Requests\Inbox;

use App\Models\InboxComment;
use App\Rules\CommentContentLength;
use Illuminate\Foundation\Http\FormRequest;

class StoreInboxReplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $inboxComment = $this->route('inboxComment');

        return [
            'content' => ['required', 'string', new CommentContentLength(
                CommentContentLength::for($inboxComment instanceof InboxComment ? $inboxComment->account?->social : null),
            )],
        ];
    }
}
