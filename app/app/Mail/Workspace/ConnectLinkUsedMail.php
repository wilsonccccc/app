<?php

namespace App\Mail\Workspace;

use App\Models\Account;
use App\Models\Space;
use App\Support\SettingsPanel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent to the member who minted a client connect link each time a client uses
 * it — the agency's only signal that accounts arrived, and its alarm if a link
 * got passed to someone it should not have.
 */
class ConnectLinkUsedMail extends Mailable implements ShouldQueue
{
    private string $spaceName;

    /**
     * Names only, so the queued payload carries no account (and no token).
     * Private: a public property would replace the escaped view data below.
     *
     * @var list<array{name: string, social: string}>
     */
    private array $connected;

    /**
     * @param  list<Account>  $accounts
     */
    public function __construct(Space $space, array $accounts)
    {
        $this->spaceName = $space->name;
        $this->connected = array_map(fn (Account $account): array => [
            'name' => $account->display_name,
            'social' => $account->social,
        ], $accounts);
    }

    public function envelope(): Envelope
    {
        $count = count($this->connected);
        $what = $count === 1 ? $this->connected[0]['name'] : "{$count} accounts";

        return new Envelope(
            subject: "Your client connected {$what} to {$this->spaceName}",
        );
    }

    /**
     * Account names come from the client's platform profile, so they are
     * escaped as Markdown: Blade's escaping stops HTML, not a display name like
     * `[Reconnect here](https://…)` turning into a link in a Zilfu email.
     */
    private static function escapeMarkdown(string $value): string
    {
        return (string) preg_replace('/([\\`*_{}\[\]()#+\-.!|<>~])/', '\\\\$1', $value);
    }

    public function content(): Content
    {
        /** @var array<string, string> $platforms */
        $platforms = config('oauth.platform_names', []);

        return new Content(
            markdown: 'mail.connect-link-used',
            with: [
                'spaceName' => self::escapeMarkdown($this->spaceName),
                'connected' => array_map(fn (array $account): array => [
                    'name' => self::escapeMarkdown($account['name']),
                    'platform' => $platforms[$account['social']] ?? ucfirst($account['social']),
                ], $this->connected),
                'url' => url(SettingsPanel::accounts()),
            ],
        );
    }
}
