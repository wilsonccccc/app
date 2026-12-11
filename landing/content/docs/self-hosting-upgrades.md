---
title: Upgrades and backups
description: Update your own Zilfu server, back up its data, and find out why something does not work.
section: Self-hosting
order: 830
updated_at: 2026-12-12
---

## Upgrade

Every version is listed on the [releases page](https://github.com/zilfu/app/releases), with what changed. [Back up](#back-up) first, then run this in your Zilfu folder:

```bash
curl -fsSLO https://raw.githubusercontent.com/zilfu/app/main/docker-compose.yml
docker compose pull
docker compose up -d
```

The first command gets the newest `docker-compose.yml`. Your `.env` stays as it is. Zilfu updates the database when it starts.

To stay on one version, download the file of that version instead, by replacing `main` with it, such as `v1.21.0`. Then set `ZILFU_VERSION=1.21.0` in `.env`.

If you [run changed code](/docs/self-hosting#run-changed-code), get the new code with `git pull` instead, then install, build and start again.

Posts that are due while Zilfu is restarting go out as soon as it is back.

> Never change `APP_KEY` or rename the folder's Docker volumes during an upgrade. Zilfu would lose your connections or your data.

## Back up

Back up three things:

| What                | Why                                                     |
| ------------------- | ------------------------------------------------------- |
| The database        | Posts, accounts, team, and analytics                    |
| `.env`              | Without `APP_KEY`, the saved connections cannot be read |
| Your storage bucket | Images and videos                                       |

To save the database to a file:

```bash
docker compose exec -T postgres \
  sh -c 'pg_dump -U "$POSTGRES_USER" -Fc "$POSTGRES_DB"' > zilfu.dump
```

Keep the copy on another machine, and try to restore it once before you depend on it.

## Check that Zilfu is healthy

```bash
docker compose ps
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

For automatic checks, use `https://social.example.com/api/health`. It answers `200` when the app and the database work, and `503` when the database is down.

## Find a problem

Read the messages of one part:

```bash
docker compose logs --tail 100 publisher
```

| What you see                              | Likely cause                                                                        |
| ----------------------------------------- | ----------------------------------------------------------------------------------- |
| Posts stay **Scheduled** after their time | `scheduler` or `publisher` is not running. Start them with `docker compose up -d`   |
| The app asks you to choose a plan         | Run [`plan:gift`](/docs/self-hosting#4-create-your-account) for that account        |
| Uploads fail in the browser               | The CORS rule of your [bucket](/docs/self-hosting-configuration#storage) is missing |
| A network cannot load your image          | `AWS_URL` is not public                                                             |
| No email arrives                          | `MAIL_MAILER` is still `log`, or `worker` is not running                            |
| The browser shows no certificate          | Your domain does not point to the server yet, or ports 80 and 443 are closed        |

Still stuck? Open an [issue on GitHub](https://github.com/zilfu/app/issues).
