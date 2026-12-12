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
- Package guides live in `app/.claude/skills/`, with copies for other agents in `app/.agents/skills/`. Read the matching one before you work with Cashier, Passport, Pennant, Socialite, MCP, Inertia, Tailwind, shadcn or Pest.
- To run the app and check a change end to end, follow `app/.claude/skills/verify/SKILL.md`.
- A new setting goes in `app/.env.example` with a blank or safe default.
- User docs in `landing/content/docs/` are for people who are not developers: short sentences, plain words. Update `updated_at` in a page's front matter whenever you change it. A new page also needs `title`, `description`, `section` and `order`.

## Commits and pull requests

- Commit messages follow Conventional Commits. The whole message is lowercase, the scope is required, and no line is longer than 100 characters: `fix(app): keep drafts after sign-out`. Common scopes are `app`, `landing`, `sdk`, `cli`, `ui`, `telemetry` and `all`.
- A git hook checks each message when you commit; `pnpm install` sets it up. CI does not check messages, so never skip the hook.
- The type decides what merging to `main` releases:
  - `feat` makes a minor release.
  - `fix`, `perf`, `refactor`, `chore(deps)` and `build(deps)` make a patch release.
  - `docs`, `test`, `ci`, `style`, other `build` and other `chore` commits release nothing.
  - A `!` before the colon, as in `feat(app)!: drop the old api`, or a `BREAKING CHANGE:` footer, makes a major release. Use either only when the maintainers agree.
- Never bump versions, tag or write release notes: the release workflow does it.
- Pull requests are merged by squash or rebase, so every commit message ends up on `main`.

### Commits

Keep each commit atomic: one logical change that makes sense on its own and can be reverted on its own.

- Each commit builds and passes the checks. Never leave a broken commit for a later one to fix.
- Put a change's tests, docs and `app/.env.example` settings in the same commit as the change.
- Keep unrelated work apart. A refactor the change needs goes in its own commit, before the change. Formatting, renames and fixes you spot along the way go in their own commits, or in their own pull request.
- The subject says what the commit does, not which files it touches: `fix(app): keep drafts after sign-out`, not `fix(app): update draft controller`.
- Add a body when the subject can't explain why: what was wrong, and why this is the fix.
- Before you ask for review, fold `wip` and `fix typo` commits into the commits they belong to. Once review starts, push new commits instead of rewriting, and give each a real message, not `address review`.
- A small change is often one commit. That's fine.

### Pull requests

- Keep each pull request to one change. Open another for anything unrelated.
- The title follows the commit rules. A squash merge uses it as the commit on `main`, and the release notes list it, so write it for the people who use Zilfu.
- Write the description in the format below. Keep every section except Screenshots, which you drop when nothing visible changed. Write "None" under Breaking changes when there are none.
- Summary, Why and Product changes are for anyone, including people who don't code: plain words, no class names. Technical changes is for reviewers: name the files, models, routes, migrations, jobs, settings and dependencies.
- Checks lists only what you ran. Tick what passed, and leave unticked anything you couldn't run, with the reason.
- Screenshots and recordings use test data only.
- Update the description when later commits change what it says.

```markdown
## Summary

<One to three sentences: what changes for people who use Zilfu.>

Closes #<issue, when there is one>

## Why

<The problem: who hits it, when, and what happens today. For a bug, its cause.>

## Product changes

- <What people see or can do differently: screens, settings, emails, and API, SDK or CLI behavior.>

## Technical changes

- <What changed in the code, and why it's built this way.>
- <Alternatives you ruled out, when a reviewer would ask.>

## Breaking changes

<Migrations, new settings, changed API responses, and anything people who run Zilfu or use the API must do. Or "None".>

## How to test

1. <Steps a reviewer can follow, in the running app where possible.>
2. <What they should see.>

## Screenshots

<Before and after, for changes people can see.>

## Checks

- [x] `<command you ran>`
- [ ] `<command you couldn't run>`: <why>

## Release

<What merging releases, from the title's type: a minor, patch or major release, or nothing.>
```

## Public repository

Everything here is public, including commit messages and pull requests.

- Never commit secrets, tokens, keys or real `.env` values. Tests use fakes and addresses such as `example.com` or `.test` domains.
- Leave out personal and deployment details: local paths, hostnames, IP addresses, server settings.
- Agent configuration stays local. Copy `app/.mcp.example.json`, `app/.claude/settings.example.json` or `app/.codex/config.example.toml` and drop `example` from the name; the copies are gitignored.
- `app/CLAUDE.md` and `app/AGENTS.md` hold Laravel Boost's framework guidelines and stay local. `php artisan boost:update` in `app/` writes them, and so does `composer update`. Boost looks for a lockfile in `app/`, but the workspace's is at the root, so it also deletes the Inertia and Tailwind guides and edits `app/boost.json`. Undo that with `git checkout app/boost.json app/.claude/skills app/.agents/skills`.
- Personal instructions go in your own user-level file, such as `~/.claude/CLAUDE.md`, not in this file.
