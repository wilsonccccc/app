---
title: Self-hosting
description: Run Zilfu on your own server with Docker, from a fresh copy of the code to your first sign-in.
section: Self-hosting
order: 800
updated_at: 2026-12-04
---

Zilfu is open source under the [AGPL-3.0 license](https://github.com/zilfu/app/blob/main/LICENSE), so you can run it on your own server for free. If you change the code and offer it to others as a service, you must share your changes.

This guide is for people who are comfortable with a terminal and Docker. If you would rather not run a server, use [zilfu.app](https://zilfu.app).

## Before you start

You need:

- **A Linux server** with Docker and Docker Compose, and a domain name that points to it.
- **An S3-compatible storage bucket**, such as Amazon S3 or Cloudflare R2. Images and videos are stored there, and the files must be publicly readable.
- **Your own developer app for each network.** Networks do not let you use ours. Some of them review your app before it can publish, which can take days or weeks. See [Connect networks](/docs/self-hosting-networks).
- **Tools to build Zilfu:** Node.js 24.10 or a newer 24 version, pnpm 10, PHP 8.4, and Composer 2.

## Install

### 1. Get the code

```bash
git clone https://github.com/zilfu/app.git zilfu
cd zilfu
pnpm install --frozen-lockfile
(cd app && composer install)
```

### 2. Create your settings file

```bash
cp app/.env.example app/.env.production
(cd app && php artisan key:generate --show)
```

The second command prints a key. Open `app/.env.production` and set these values. Replace the example domain with your own, and **add** the lines that are not there yet:

```bash
APP_KEY=base64:the-key-you-just-created
APP_URL=https://social.example.com
VITE_APP_NAME=Zilfu

DB_DATABASE=zilfu
DB_USERNAME=zilfu
DB_PASSWORD=a-long-random-password

LOG_CHANNEL=stderr
LOG_LEVEL=info

# Add these lines
INFRA_TAG=local
SITE_ADDRESS=social.example.com
HTTP_BIND=0.0.0.0:80
HTTPS_BIND=0.0.0.0:443
SESSION_SECURE_COOKIE=true
```

Then fill in storage and email. [Configuration](/docs/self-hosting-configuration) explains them.

> Keep `APP_KEY` safe and never change it. Without it, Zilfu cannot read the connections to your social accounts.

### 3. Build and start

```bash
pnpm build:images
docker compose --env-file app/.env.production run --rm migrate
docker compose --env-file app/.env.production up -d
docker compose --env-file app/.env.production --profile background up -d
```

The last command starts the parts that publish posts, send email, and collect comments and analytics. Without it the app opens, but nothing goes out.

HTTPS certificates are created for you, as long as your domain already points to the server.

### 4. Create your account

Open `https://social.example.com/signup` and sign up. You see a page that asks you to choose a plan. Your own server has no plans, so give your account unlimited access:

```bash
docker compose --env-file app/.env.production exec app \
  php artisan plan:gift you@example.com
```

Reload the page. Teammates you invite do not need this step.

### 5. Check that it works

Open `https://social.example.com/api/health`. It should show `{"status":"ok"}`.

Then [connect your first network](/docs/self-hosting-networks).

## Good to know

- **Anyone can open the sign-up page**, but without access from you they cannot do anything.
- **The documentation and marketing pages** run as a separate part, which is not public unless you set `LANDING_ADDRESS`.
- **Accounts that nobody uses are deleted** after 90 days and a warning by email. Accounts you gave access with `plan:gift` are never deleted.

## Use the API, CLI, and assistants

They work the same way with your own address:

| Tool                                                 | Address                                       |
| ---------------------------------------------------- | --------------------------------------------- |
| [API](/docs/api-quickstart)                          | `https://social.example.com/api`              |
| [SDK](/docs/sdk#use-your-own-server)                 | Set `baseUrl` to the API address              |
| [CLI](/docs/cli-getting-started#use-your-own-server) | Add `--base-url` when you sign in             |
| [AI assistants](/docs/mcp-connecting)                | `https://social.example.com/mcp/social-media` |
