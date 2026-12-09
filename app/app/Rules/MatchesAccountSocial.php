<?php

namespace App\Rules;

use App\Models\Account;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses an item whose `social` is not the platform its account actually
 * belongs to.
 *
 * The composer always sends the pair that matches, so this is about the API and
 * MCP callers — and the mismatch is not cosmetic: `social` is what decides the
 * per-network content ceiling, the video ceiling MediaResolver measures against,
 * and whether App\Rules\YouTubePostShape runs at all, while publishing resolves
 * its driver from the *account*. A YouTube channel posted to as `x` therefore
 * cleared every shape check YouTube needs and failed hours later inside the
 * queue; an X account posted to as `youtube` was refused for a video title X has
 * no concept of.
 */
class MatchesAccountSocial implements DataAwareRule, ValidationRule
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

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^items\.(\d+)\./', $attribute, $matches)) {
            return;
        }

        $accountId = data_get($this->data, "items.{$matches[1]}.account_id");

        if (! is_numeric($accountId)) {
            return;
        }

        $social = Account::query()->whereKey((int) $accountId)->value('social');

        /** An account nobody can find is App\Rules\AccountInSpace's refusal to make, not this one's. */
        if ($social === null || $social === $value) {
            return;
        }

        $fail('The platform must match the account this post is going to.');
    }
}
