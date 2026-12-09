<?php

namespace App\Enums;

/**
 * Events the app fires at Resend to trigger Automations. The values are a
 * contract with the flows configured on Resend's side: renaming one here
 * silently strands the automation waiting on it, since a trigger that never
 * arrives just sits until its timeout.
 */
enum ResendEvent: string
{
    case UserCreated = 'user.created';
    case AccountConnected = 'account.connected';
    case PostCreated = 'post.created';
    case TrialStarted = 'trial.started';

    /** A trialist added a card, so the trial will convert: the reminder flow's exit. */
    case TrialConverted = 'trial.converted';

    /** The trial ran out (or was cancelled) without converting. */
    case TrialEnded = 'trial.ended';
}
