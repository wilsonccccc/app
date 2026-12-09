<?php

namespace App\Contracts;

use App\Models\Account;

/**
 * Optional comment-driver capability for fetching several post conversations
 * concurrently during reconciliation.
 */
interface BatchCommentDriver extends CommentDriver
{
    /**
     * @param  array<int|string, string>  $rootRemoteIds
     * @return array<int|string, array<int, array<string, mixed>>|\Throwable>
     */
    public function listCommentsBatch(Account $account, array $rootRemoteIds): array;
}
