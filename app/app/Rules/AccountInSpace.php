<?php

namespace App\Rules;

use App\Models\Account;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses an item aimed at an account that does not belong to the space the
 * post is being created in.
 *
 * `exists:accounts,id` only asks whether the row exists anywhere, and the gate
 * above it only asks whether the caller may post to *this* space — so between
 * the two, an id belonging to somebody else's space passed both and PostCreator
 * wrote the post against it unscoped, publishing to a channel the caller has no
 * access to. Nothing downstream re-checks: PublishPost resolves its driver and
 * its token from the account on the post.
 *
 * It lives here rather than in the controller because CreatePostsRules is
 * shared by the REST/web store path and the MCP tool, and only the tool carried
 * the check.
 */
class AccountInSpace implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * The same sentence `exists` earns, deliberately: an account in another
     * workspace is one this caller cannot see, and saying it belongs elsewhere
     * would answer a question they are not entitled to ask.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $spaceId = $this->data['space_id'] ?? null;

        if (! is_numeric($value) || ! is_numeric($spaceId)) {
            return;
        }

        $belongs = Account::query()
            ->whereKey((int) $value)
            ->where('space_id', (int) $spaceId)
            ->exists();

        if (! $belongs) {
            $fail('Account not found.');
        }
    }
}
