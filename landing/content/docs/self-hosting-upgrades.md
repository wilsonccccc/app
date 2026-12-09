---
title: Upgrades and backups
description: Update your own Zilfu server, back up its data, and find out why something does not work.
section: Self-hosting
order: 830
updated_at: 2026-12-04
---

## Upgrade

Every version is listed on the [releases page](https://github.com/zilfu/app/releases), with what changed. [Back up](#back-up) first, then run this in the Zilfu folder, with the version you want:

```bash
git fetch --tags
git checkout v1.20.0

pnpm install --frozen-lockfile
(cd app && composer install)
pnpm build:images

docker compose --env-file app/.env.production run --rm migrate
docker compose --env-file app/.env.production up -d
docker compose --env-file app/.env.production --profile background up -d
```

Posts that are due while Zilfu is restarting go out as soon as it is back.

> Never change `APP_KEY` or rename the folder's Docker volumes during an upgrade. Zilfu would lose your connections or your data.

## Back up

Back up three things:

| What                  | Why                                                     |
| --------------------- | ------------------------------------------------------- |
| The database          | Posts, accounts, team, and analytics                    |
| `app/.env.production` | Without `APP_KEY`, the saved connections cannot be read |
| Your storage bucket   | Images and videos                                       |

To save the database to a file:

```bash
docker compose --env-file app/.env.production exec -T postgres \
  sh -c 'pg_dump -U "$POSTGRES_USER" -Fc "$POSTGRES_DB"' > zilfu.dump
```

Keep the copy on another machine, and try to restore it once before you depend on it.

## Check that Zilfu is healthy

```bash
docker compose --env-file app/.env.production --profile background ps
```

You should see these parts running:

| Part        | What it does                                    |
| ----------- | ----------------------------------------------- |
| `app`       | The app and the API                             |
| `ingress`   | HTTPS and incoming traffic                      |
| `postgres`  | The database                                    |
| `scheduler` | Starts posts when they are due. Run only one    |
| `publisher` | Publishes posts                                 |
| `worker`    | Sends email and webhooks                        |
| `sync`      | Collects comments, analytics, and earlier posts |
| `landing`   | The marketing and documentation pages           |

For automatic checks, use `https://social.example.com/api/health`. It answers `200` when the app and the database work, and `503` when the database is down.

## Find a problem

Read the messages of one part:

```bash
docker compose --env-file app/.env.production logs --tail 100 publisher
```

| What you see                                    | Likely cause                                                                        |
| ----------------------------------------------- | ----------------------------------------------------------------------------------- |
| Posts stay **Scheduled** after their time       | `scheduler` or `publisher` is not running. Start them with `--profile background`   |
| The app asks you to choose a plan               | Run [`plan:gift`](/docs/self-hosting#4-create-your-account) for that account        |
| "Set INFRA_TAG to the PostgreSQL image version" | Add `INFRA_TAG=local` to your settings                                              |
| Uploads fail in the browser                     | The CORS rule of your [bucket](/docs/self-hosting-configuration#storage) is missing |
| A network cannot load your image                | `AWS_URL` is not public                                                             |
| No email arrives                                | `MAIL_MAILER` is still `log`, or `worker` is not running                            |
| The browser shows no certificate                | Your domain does not point to the server yet, or ports 80 and 443 are closed        |

Still stuck? Open an [issue on GitHub](https://github.com/zilfu/app/issues).
