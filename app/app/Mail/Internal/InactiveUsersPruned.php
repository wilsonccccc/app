<?php

namespace App\Mail\Internal;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Admin summary of one users:prune-inactive run that warned or deleted someone. */
class InactiveUsersPruned extends Mailable implements ShouldQueue
{
    /**
     * @param  list<string>  $warned  emails warned this run
     * @param  list<string>  $deleted  emails deleted this run
     */
    public function __construct(public array $warned, public array $deleted) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Inactive users: '.count($this->warned).' warned, '.count($this->deleted).' deleted',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.inactive-users-pruned',
            with: ['warned' => $this->warned, 'deleted' => $this->deleted],
        );
    }
}
