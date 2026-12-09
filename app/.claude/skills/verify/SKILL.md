---
name: verify
description: Build, run, and drive the Zilfu app locally to verify UI/backend changes end-to-end.
---

# Verifying Zilfu (app/) changes at runtime

All commands run from `app/`.

## Bootstrap (fresh checkout)

```bash
pnpm install && pnpm build                                  # frontend (vite build, no dev server needed)
cp .env.example .env
composer install --no-interaction
sed -i 's/^DB_CONNECTION=pgsql/DB_CONNECTION=sqlite/' .env
sed -i '/^DB_HOST=/d;/^DB_PORT=/d;/^DB_DATABASE=/d;/^DB_USERNAME=/d;/^DB_PASSWORD=/d' .env
touch database/database.sqlite
php artisan key:generate --no-interaction
php artisan migrate --force --no-interaction
php artisan serve --host=127.0.0.1 --port=8123 &
```

## Seed a drivable scenario

Write a PHP snippet and run it with `php artisan tinker --execute "require '<path>';"`. Factories are the way in:

- `User::factory()->create(['email' => 'test@example.com', 'onboarded_at' => now()])` — password is `password`; `onboarded_at` is required or `/posts` redirects to onboarding.
- `Space::factory()->create(['user_id' => $user->id])` — no `space_id` cookie needed; `ResolveCurrentSpace` falls back to the user's first space.
- `Account::factory()->create(['space_id' => ...])`, `Post::factory()->create(['account_id' => ..., 'user_id' => ..., 'scheduled_at' => ...])`.
- Media: `Media::factory()->create(['post_id' => ..., 'metadata' => ['source_url' => '/x.png']])` — `source_url` overrides the S3 URL, so drop a PNG in `public/` to get renderable media without S3.

## Drive

Playwright: install `playwright` outside the repo and launch its bundled Chromium (`npx playwright install chromium`).

- Sign in at `/signin` (email + password inputs, submit button). Wait with `page.waitForURL('**/posts**')` after clicking submit — `networkidle` resolves before the Inertia POST finishes and a premature `goto` cancels it.
- `/posts` defaults to the calendar view; it fetches posts client-side (~1.5s wait after load).
- The Edit Post panel is a side sheet; don't assert on `[role="dialog"]` visibility alone — screenshot instead.
- A cookie-consent banner overlays the bottom-left; it doesn't block interactions but appears in screenshots.
