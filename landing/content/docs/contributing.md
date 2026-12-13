---
title: Contributing
description: Report a problem, improve these docs, or run Zilfu on your computer to change the code.
section: Developers
order: 660
updated_at: 2026-12-13
---

Zilfu is developed in the open on [GitHub](https://github.com/zilfu/app). You do not have to write code to help.

## Report a problem or suggest an idea

Open an [issue](https://github.com/zilfu/app/issues). For a problem, say what you did, what you expected, and what happened. Add the exact message if there was one, and remove any API keys.

If you found a security problem, do not open an issue. Email [hello@zilfu.app](mailto:hello@zilfu.app) instead.

## Improve these docs

Every page is a Markdown file in [`landing/content/docs`](https://github.com/zilfu/app/tree/main/landing/content/docs). Edit it on GitHub and open a pull request.

We write for people who are not developers: short sentences, plain words, and one example for each task.

## See what changed

Every version and its changes are on the [releases page](https://github.com/zilfu/app/releases).

## Run Zilfu on your computer

You need Node.js 24.10 or a newer 24 version, pnpm 10, PHP 8.4, Composer 2, and PostgreSQL 18.

```bash
git clone https://github.com/zilfu/app.git zilfu
cd zilfu
pnpm install
cp app/.env.example app/.env
```

In `app/.env`, set `APP_URL=http://localhost:8000` and choose a `DB_PASSWORD`. If you have Docker, this starts PostgreSQL with the defaults from `app/.env`. Put your `DB_PASSWORD` in place of `your-db-password`:

```bash
docker run -d --name zilfu-postgres -p 127.0.0.1:5432:5432 \
  -e POSTGRES_DB=social_media -e POSTGRES_USER=root -e POSTGRES_PASSWORD=your-db-password \
  -v zilfu-postgres:/var/lib/postgresql postgres:18
```

Then start the app:

```bash
cd app
composer setup
php artisan passport:keys
composer dev
```

Open `http://localhost:8000` and sign up. Zilfu asks you to confirm your email address: the link is in `app/storage/logs/laravel.log`, or set `AUTH_VERIFY_EMAIL=false` in `app/.env` to skip this step. Your copy has no billing: with `STRIPE_SECRET` left empty in `app/.env`, every account can use everything with no limits.

To work on billing, set the `STRIPE_` values in `app/.env` to your Stripe test keys. Plans and the paywall then switch on. To give one account free access in that mode, run this in a second terminal:

```bash
cd app
php artisan plan:gift you@example.com
```

To publish scheduled posts, also run `php artisan schedule:work`.

## Where things are

| Folder         | What is in it                        |
| -------------- | ------------------------------------ |
| `app`          | The app and the API                  |
| `landing`      | The website and these docs           |
| `packages/sdk` | The [TypeScript SDK](/docs/sdk)      |
| `packages/cli` | The [CLI](/docs/cli-getting-started) |
| `docker`       | Files for running it on a server     |

## Before you open a pull request

Run the checks from the main folder:

```bash
pnpm lint
pnpm format:check
APP_URL=http://localhost pnpm spec:export
(cd app && composer test)
```

Commit messages are written in lowercase and name the part they change, such as `fix(app): keep drafts after sign-out`.
