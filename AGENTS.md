# Zilfu

Open-source social media scheduler. These are instructions for coding agents and the people driving them. To set up a local copy, follow [Contributing](landing/content/docs/contributing.md).

## Layout

A pnpm workspace (Node 24, pnpm 10). `app/` is a Laravel 12 app (PHP 8.4, PostgreSQL 18) with Inertia and React 19. It also serves the REST API and the MCP server. The [README](README.md#repository) lists the other folders.

## Checks

Run the checks for what you changed before calling it done.

A fresh checkout or worktree needs this once, from the repository root:

```bash
pnpm install
cd app
composer install
cp .env.example .env && php artisan key:generate   # only when app/.env is missing
php artisan passport:keys   # signing keys for the MCP and OAuth tests
pnpm build                  # the PHP tests render pages with the Vite manifest
cd ..
pnpm spec:export            # the PHP tests read the exported API contract
```

Then:

```bash
# Repository root, always
pnpm lint
pnpm format:check   # `pnpm format` fixes it

# In app/
php artisan test --compact   # add --filter=Name for one test
vendor/bin/pint --dirty
pnpm typecheck
pnpm test

# Repository root, for the other projects you changed
pnpm --dir landing typecheck
pnpm --dir landing test
pnpm --dir landing build
pnpm --filter @zilfu/telemetry typecheck
pnpm --filter @zilfu/telemetry test
pnpm --dir packages/sdk build
pnpm --dir packages/cli typecheck   # after the SDK build
```

- Pull request CI runs all of these except the SDK and CLI checks, which only run when a release is built. Run those yourself when you change `packages/sdk`, `packages/cli` or the API.
- PHP tests run on SQLite in memory, so they need no database.
- The OpenAPI contract is generated from the Laravel routes. The landing site and the SDK export it themselves before they build, so their checks need PHP, Composer and `app/vendor`.
- `packages/sdk/src/generated/` is generated: never edit it by hand. The release regenerates it and commits it, so pull requests leave it out. The SDK build rewrites it locally: undo that with `git checkout packages/sdk/src/generated` before you commit.

## Code

- Match the code around your change. Reuse what exists before you add a helper, a dependency or a new pattern.
- Every behavior change comes with a test: Pest in `app/tests` for PHP, and a Vitest file next to the code for TypeScript.
- Comments explain why, not what.
- Never change a migration that is already on `main`. Add a new one.
- Package guides live in `app/.claude/skills/`, with copies for other agents in `app/.agents/skills/`. Read the matching one before you work with Cashier, Passport, Pennant, Socialite, MCP, Inertia, Tailwind, shadcn or tests.
- To run the app and check a change end to end, follow `app/.claude/skills/verify/SKILL.md`.
- A new setting goes in `app/.env.example` with a blank or safe default.
- User docs in `landing/content/docs/` are for people who are not developers: short sentences, plain words. Update `updated_at` in a page's front matter whenever you change it. A new page also needs `title`, `description`, `section` and `order`.

## Commits and pull requests

- Commit messages follow Conventional Commits. The whole message is lowercase, the scope is required, and no line is longer than 100 characters: `fix(app): keep drafts after sign-out`. Common scopes are `app`, `landing`, `sdk`, `cli`, `ui`, `telemetry` and `all`.
- A git hook checks each message when you commit; `pnpm install` sets it up. CI does not check messages, so never skip the hook.
- Merging to `main` releases nothing. A maintainer runs the Release workflow by hand, and it makes one release from every commit merged since the last one. The types of those commits decide the version:
  - `feat` makes a minor release.
  - `fix`, `perf`, `refactor`, `chore(deps)` and `build(deps)` make a patch release.
  - `docs`, `test`, `ci`, `style`, other `build` and other `chore` commits release nothing.
  - A `!` before the colon, as in `feat(app)!: drop the old api`, or a `BREAKING CHANGE:` footer, makes a major release. Use either only when the maintainers agree.
- Never bump versions, tag, write release notes or edit `CHANGELOG.md`: the release workflow does it. The landing site's changelog page is built from that file.
- Pull requests are merged by squash or rebase, so every commit message ends up on `main`.

### Commits

- Keep each commit atomic: one logical change that builds and passes the checks on its own.
- Put a change's tests, docs and `app/.env.example` settings in the same commit as the change.
- A refactor goes in its own commit, before the change that needs it. Unrelated fixes go in their own pull request.

### Pull requests

- Keep each pull request to one change.
- The title follows the commit rules. A squash merge uses it as the commit on `main`, and the release notes list it, so write it for the people who use Zilfu.
- Write the description in the format below, and leave out the sections that don't apply.
- Under Changes, Product and Technical are subheadings, not list items. Lists are fine inside them.
- Checks lists only what you ran. Leave unticked anything you couldn't run, with the reason.
- Never link to an agent's session, such as a Claude Code session URL, in a description, commit or comment.

```markdown
## Summary

<What changes for people who use Zilfu, and why, in plain words. Closes #<issue>, when there is one.>

## Changes

### Product

<What people see or can do differently. "None" for internal changes.>

### Technical

<What changed in the code and why it's built this way: files, routes, migrations, settings.>

## Breaking changes

<Only when there are any: what people who run Zilfu or use the API, SDK or CLI must do.>

## How to test

<Steps a reviewer can follow, and what they should see. Leave out for docs and CI changes.>

## Screenshots

<Only when something visible changed. Use test data.>

## Checks

- [x] `<command you ran>`
- [ ] `<command you couldn't run>`: <why>
```

## Public repository

Everything here is public, including commit messages and pull requests.

- Never commit secrets, tokens, keys or real `.env` values. Tests use fakes and addresses such as `example.com` or `.test` domains.
- Leave out personal and deployment details: local paths, hostnames, IP addresses, server settings.
- Agent configuration stays local. Copy `app/.mcp.example.json`, `app/.claude/settings.example.json` or `app/.codex/config.example.toml` and drop `example` from the name; the copies are gitignored.
- `app/CLAUDE.md` and `app/AGENTS.md` hold Laravel Boost's framework guidelines and stay local. `php artisan boost:update` in `app/` writes them, and so does `composer update`. Boost reads the JavaScript packages from `app/package.json` and `app/node_modules`, so run `pnpm install` first. Without it, Boost deletes the Inertia guide and edits `app/boost.json`. Undo that with `pnpm install` and `php artisan boost:update` again, or with `git checkout app/boost.json app/.claude/skills app/.agents/skills`.
- Personal instructions go in your own user-level file, such as `~/.claude/CLAUDE.md`, not in this file.
