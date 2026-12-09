<?php

namespace App\Exceptions;

class OAuthScopeDeniedException extends \Exception
{
    /**
     * @param  list<string>  $missingScopes
     */
    public function __construct(public array $missingScopes)
    {
        parent::__construct('OAuth scopes denied by user: '.implode(', ', $missingScopes));
    }
}
