<?php

namespace App\Mail\Alerts;

use App\Models\Account;
use App\Support\SettingsPanel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccountDisconnected extends Mailable implements ShouldQueue
{
    public function __construct(public Account $account) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Action needed: your '.ucfirst($this->account->social).' account was disconnected',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.account-disconnected',
            with: [
                'account' => $this->account,
                'url' => url(SettingsPanel::accounts()),
            ],
        );
    }

    /**
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
