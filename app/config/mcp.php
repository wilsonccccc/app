<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Redirect Domains
    |--------------------------------------------------------------------------
    |
    | Which hosts a dynamically registered OAuth client may send users back to
    | after they approve the connector. The package ships "*"; an allow-list is
    | the point of the setting, since /oauth/register is unauthenticated by
    | design and anyone may create a client.
    |
    | Both Claude hosts are listed on purpose. Anthropic's callback is
    | https://claude.ai/api/mcp/auth_callback today and they have said it may
    | move to claude.com, so dropping either one would break the connector on
    | the day they switch. Add a host here only for a client we intend to
    | support; a client registering any other redirect gets a 400.
    |
    */

    'redirect_domains' => [
        'https://claude.ai',
        'https://claude.com',
    ],

    /*
    |--------------------------------------------------------------------------
    | Allowed Custom Schemes
    |--------------------------------------------------------------------------
    |
    | Native desktop OAuth clients like Cursor and VS Code use private-use URI
    | schemes (RFC 8252) for redirect callbacks instead of standard schemes
    | like HTTPS. Here, you may list which custom schemes you will allow.
    |
    | Deliberately empty: those clients already connect with a personal access
    | token (see resources/js/features/settings/domain/mcp-clients.ts), so
    | nothing needs a private-use scheme yet. A scheme listed here has no host
    | to validate against, so add one only when a client actually requires it.
    |
    */

    'custom_schemes' => [
        // 'claude',
        // 'cursor',
        // 'vscode',
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization Server
    |--------------------------------------------------------------------------
    |
    | Here you may configure the OAuth authorization server issuer identifier
    | per RFC 8414. This value appears in your protected resource and auth
    | server metadata endpoints. When null, this defaults to `url('/')`.
    |
    */

    'authorization_server' => null,

];
