{{--
    The OAuth consent screen, shown when someone connects an MCP client — a
    Claude connector, today — to their account.

    Published from laravel/mcp and then rewritten: the packaged version pulled
    Instrument Sans off fonts.bunny.net, which no other page in this app does,
    and read a $appearance variable nothing passes, so a dark-mode user got a
    white screen. Both now follow the app shell (resources/views/app.blade.php)
    instead. Passport ships no view of its own, so this is the only thing
    standing between a person and granting access — it says what is being
    granted, to whom, as whom.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">

    <title>Authorize {{ $client->name }} — {{ config('app.name') }}</title>

    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">

    {{-- The same bootstrap the app shell runs, so the consent screen does not
         flash white at a user who chose dark. --}}
    <script>
        (function() {
            try {
                var appearance = JSON.parse(localStorage.getItem('appearance') || '"light"');
                var dark = appearance === 'dark' || (appearance === 'system' &&
                    window.matchMedia('(prefers-color-scheme: dark)').matches);
                if (dark) document.documentElement.classList.add('dark');
            } catch (e) {}
        })();
    </script>

    @vite(['resources/css/app.css'])
</head>

<body class="font-sans antialiased bg-background text-foreground">
    <div class="min-h-screen flex items-center justify-center p-4">
        <div class="w-full max-w-md rounded-xl border bg-card text-card-foreground shadow-sm">
            <div class="p-6 space-y-2">
                <h1 class="text-xl font-semibold tracking-tight">
                    Connect {{ $client->name }} to {{ config('app.name') }}?
                </h1>

                <p class="text-sm text-muted-foreground">
                    {{ $client->name }} is asking to use your {{ config('app.name') }} account
                    through the MCP server. You can revoke this at any time.
                </p>
            </div>

            <div class="px-6 pb-6 space-y-4">
                <div class="rounded-lg border bg-muted/50 p-4">
                    <p class="text-xs text-muted-foreground">Signed in as</p>
                    <p class="text-sm font-medium">{{ $user->email }}</p>
                </div>

                @if (count($scopes) > 0)
                    <div class="space-y-2">
                        <p class="text-sm font-medium">It will be able to:</p>

                        <ul class="space-y-2">
                            @foreach ($scopes as $scope)
                                <li class="flex items-start gap-2 text-sm text-muted-foreground">
                                    <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-primary"></span>
                                    <span>{{ $scope->description }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <div class="flex items-center gap-3 border-t p-6">
                {{-- Deny first in the markup as well as on screen: the safe
                     choice should be the one a hurried reader reaches. --}}
                <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="state" value="">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">

                    <button type="submit"
                        class="inline-flex h-10 w-full items-center justify-center whitespace-nowrap rounded-md border border-input bg-background px-4 py-2 text-sm font-medium transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2">
                        Cancel
                    </button>
                </form>

                <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1"
                    id="authorize-form">
                    @csrf
                    <input type="hidden" name="state" value="">
                    <input type="hidden" name="client_id" value="{{ $client->id }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">

                    <button type="submit" id="authorize-button"
                        class="inline-flex h-10 w-full items-center justify-center whitespace-nowrap rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50">
                        Authorize
                    </button>
                </form>
            </div>
        </div>
    </div>

    {{--
        Approving leaves for the client's redirect URI, which on a slow
        connection is long enough to press the button twice and spend the
        one-time code. Disabling it is the whole job; the packaged version also
        polled for the navigation and called window.close() on a timer, which
        can only fire when something has already gone wrong.
    --}}
    <script>
        document.getElementById('authorize-form').addEventListener('submit', function() {
            var button = document.getElementById('authorize-button');
            button.disabled = true;
            button.textContent = 'Authorizing…';
        });
    </script>
</body>

</html>
