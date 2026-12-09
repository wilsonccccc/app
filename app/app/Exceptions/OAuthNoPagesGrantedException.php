<?php

namespace App\Exceptions;

/**
 * The platform authorized the user but shared no pages with the app — on
 * Facebook this happens when every Page is left unticked on the consent
 * screen, which otherwise lands the user on an empty import screen.
 */
class OAuthNoPagesGrantedException extends \Exception
{
    public function __construct(public string $social)
    {
        parent::__construct("No {$social} pages were granted to the app.");
    }
}
