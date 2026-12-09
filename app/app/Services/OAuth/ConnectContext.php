<?php

namespace App\Services\OAuth;

use App\Models\Account;
use App\Models\ConnectLink;
use App\Models\Space;
use App\Models\User;
use App\Support\SettingsPanel;
use Illuminate\Http\RedirectResponse;

/**
 * Who a connect is happening for: a signed-in member, or an agency's client
 * arriving through a ConnectLink with no Zilfu login at all.
 *
 * The provider round trip, the account writes and the page picker are the
 * same for both; what differs is who authorizes it, whose rollout access
 * decides the platforms, and where the person lands afterwards. Those three
 * answers live here so the controllers ask instead of branching.
 */
final class ConnectContext
{
    private function __construct(
        public readonly Space $space,
        public readonly ?User $member,
        public readonly ?ConnectLink $link,
    ) {}

    public static function member(Space $space, User $user): self
    {
        return new self($space, $user, null);
    }

    public static function link(ConnectLink $link): self
    {
        return new self($link->space, null, $link);
    }

    public function isGuest(): bool
    {
        return $this->link !== null;
    }

    /**
     * Whose rollout access decides what may be connected. For a client it is
     * the member who minted the link: the link offers exactly what they could
     * have connected themselves.
     */
    public function gateUser(): User
    {
        return $this->member ?? $this->link->creator;
    }

    /**
     * @param  string|array{title: string, description: string}  $message
     */
    public function fail(string|array $message): RedirectResponse
    {
        return $this->isGuest()
            ? $this->landing()->with('connect_error', $message)
            : $this->landing()->with('oauth_error', $message);
    }

    /**
     * @param  list<Account>  $accounts  what was written, so a client can be shown exactly what they shared
     */
    public function succeed(string $message, ?string $redirectTo = null, array $accounts = []): RedirectResponse
    {
        if ($this->isGuest()) {
            return $this->landing()
                ->with('connect_success', $message)
                ->with('connect_accounts', array_map(fn (Account $account): int => $account->id, $accounts));
        }

        return redirect($redirectTo ?: SettingsPanel::accounts())->with('oauth_success', $message);
    }

    /**
     * Where the person goes back to with nothing to say: a member to their
     * accounts, a client to their link page. The link's URL comes from the
     * link itself, so this holds in any browser the provider hands back to.
     */
    public function landing(): RedirectResponse
    {
        return $this->isGuest()
            ? redirect()->to($this->link->url())
            : redirect()->to(SettingsPanel::accounts());
    }
}
