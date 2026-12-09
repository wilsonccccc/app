<?php

namespace App\Mail\Account;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The one notice an inactive user gets before users:prune-inactive deletes
 * them. Signing in is all it takes to keep the account.
 */
class InactiveAccountDeletionWarning extends Mailable implements ShouldQueue
{
    public function __construct(public User $user, public CarbonInterface $deletesOn) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your '.config('app.name').' account will be deleted on '.$this->deletesOn->format('F j'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.inactive-account-deletion-warning',
            with: [
                'name' => $this->user->name,
                'deletionDate' => $this->deletesOn->format('F j, Y'),
                'inactiveDays' => User::INACTIVE_DAYS,
                'url' => route('login'),
            ],
        );
    }
}
