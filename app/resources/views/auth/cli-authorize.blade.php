<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Authorize CLI access — {{ config('app.name') }}</title>

    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <meta name="theme-color" content="#ff5a36">

    <style>
        :root {
            --brand: #ff5a36;
            --ink: #18181b;
            --muted: #71717a;
            --line: #e4e4e7;
            --bg: #fafafa;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background: var(--bg);
            color: var(--ink);
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
        }

        .card {
            width: 100%;
            max-width: 26rem;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 1rem;
            padding: 2rem;
            box-shadow: 0 1px 2px rgba(0, 0, 0, .04), 0 8px 24px rgba(0, 0, 0, .06);
        }

        .brand {
            font-weight: 700;
            font-size: .95rem;
            letter-spacing: -.01em;
            color: var(--brand);
        }

        h1 {
            font-size: 1.4rem;
            line-height: 1.2;
            letter-spacing: -.02em;
            margin: 1rem 0 .5rem;
        }

        p {
            margin: 0 0 1rem;
            color: var(--muted);
            font-size: .95rem;
            line-height: 1.5;
        }

        .detail {
            border: 1px solid var(--line);
            border-radius: .75rem;
            padding: .85rem 1rem;
            margin-bottom: 1.5rem;
            font-size: .9rem;
        }

        .detail .row {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
        }

        .detail .row+.row {
            margin-top: .5rem;
        }

        .detail .label {
            color: var(--muted);
        }

        .detail .value {
            font-weight: 600;
            text-align: right;
            word-break: break-word;
        }

        .actions {
            display: flex;
            gap: .75rem;
        }

        button {
            flex: 1;
            font: inherit;
            font-weight: 600;
            padding: .7rem 1rem;
            border-radius: .65rem;
            cursor: pointer;
            border: 1px solid var(--line);
        }

        button.approve {
            background: var(--brand);
            border-color: var(--brand);
            color: #fff;
        }

        button.deny {
            background: #fff;
            color: var(--ink);
        }

        .note {
            margin: 1.25rem 0 0;
            font-size: .8rem;
            color: var(--muted);
        }
    </style>
</head>

<body>
    <main class="card">
        <div class="brand">{{ config('app.name') }}</div>
        <h1>Authorize CLI access</h1>
        <p>A command-line application is requesting an API token for your account. Approving creates a token with full
            access to the Zilfu API.</p>

        <div class="detail">
            <div class="row">
                <span class="label">Application</span>
                <span class="value">{{ $clientName }}</span>
            </div>
            <div class="row">
                <span class="label">Account</span>
                <span class="value">{{ auth()->user()->email }}</span>
            </div>
        </div>

        <form method="POST" action="{{ route('cli.approve') }}">
            @csrf
            <input type="hidden" name="redirect_uri" value="{{ $redirectUri }}">
            <input type="hidden" name="state" value="{{ $state }}">
            <input type="hidden" name="code_challenge" value="{{ $codeChallenge }}">
            <input type="hidden" name="name" value="{{ $clientName }}">

            <div class="actions">
                <button class="deny" type="submit" name="decision" value="deny">Cancel</button>
                <button class="approve" type="submit" name="decision" value="approve">Authorize</button>
            </div>
        </form>

        <p class="note">This mints a token of its own, separate from your API key. Revoke it anytime under Settings → AI &amp; API.</p>
    </main>
</body>

</html>
