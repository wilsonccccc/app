<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Assistant Provider
    |--------------------------------------------------------------------------
    |
    | The provider the in-app assistant talks to. The assistant is switched on
    | by that provider's API key, the same way a social platform is switched
    | on by its OAuth keys: leave the key unset and the page explains that the
    | assistant is not set up instead of offering a chat that cannot answer.
    |
    */

    'default' => env('AI_PROVIDER', 'anthropic'),

    /*
    |--------------------------------------------------------------------------
    | Assistant Model
    |--------------------------------------------------------------------------
    |
    | Leave unset to use the provider's own default text model.
    |
    */

    'model' => env('AI_MODEL'),

    'assistant' => [
        // The assistant is a feature flag, off until it is turned on for a
        // person with `php artisan feature:assistant`. This opens it to all.
        'everyone' => (bool) env('ASSISTANT_FOR_EVERYONE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Providers
    |--------------------------------------------------------------------------
    |
    | Only the providers the assistant is offered on. This replaces the SDK's
    | longer list, so a key for anything else does not switch the assistant on.
    |
    */

    'providers' => [
        'anthropic' => [
            'driver' => 'anthropic',
            'key' => env('ANTHROPIC_API_KEY'),
            'url' => env('ANTHROPIC_URL', 'https://api.anthropic.com/v1'),
        ],

        'openai' => [
            'driver' => 'openai',
            'key' => env('OPENAI_API_KEY'),
            'url' => env('OPENAI_URL', 'https://api.openai.com/v1'),
        ],

        'gemini' => [
            'driver' => 'gemini',
            'key' => env('GEMINI_API_KEY'),
            'url' => env('GEMINI_URL', 'https://generativelanguage.googleapis.com/v1beta/'),
        ],
    ],

];
