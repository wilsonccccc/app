---
title: Self-hosting
description: Run Zilfu on your own server with Docker, from the download to your first sign-in.
section: Self-hosting
order: 800
updated_at: 2026-12-12
---

Zilfu is open source under the [AGPL-3.0 license](https://github.com/zilfu/app/blob/main/LICENSE), so you can run it on your own server for free. If you change the code and offer it to others as a service, you must share your changes.

This guide is for people who are comfortable with a terminal and Docker. If you would rather not run a server, use [zilfu.app](https://zilfu.app).

## Before you start

You need:

- **A Linux server** with Docker and Docker Compose 2.23 or newer, and a domain name that points to it.
- **An S3-compatible storage bucket**, such as Amazon S3 or Cloudflare R2. Images and videos are stored there, and the files must be publicly readable.
- **Your own developer app for each network.** Networks do not let you use ours. Some of them review your app before it can publish, which can take days or weeks. See [Connect networks](/docs/self-hosting-networks).

Zilfu comes as a ready-made image, so you do not need to build anything.

## Install

### 1. Download Zilfu

```bash
mkdir zilfu && cd zilfu
curl -fsSLO https://raw.githubusercontent.com/zilfu/app/main/docker-compose.yml
curl -fsSL https://raw.githubusercontent.com/zilfu/app/main/app/.env.example -o .env
```

This folder is now your Zilfu folder. `docker-compose.yml` runs Zilfu, and `.env` holds your settings.

### 2. Fill in your settings

Create a key:

```bash
openssl rand -base64 32
```

Open `.env` and set these values. Put the key after `base64:`, replace the example domain with your own, and **add** the lines that are not there yet:

```bash
APP_KEY=base64:the-key-you-just-created
APP_URL=https://social.example.com

DB_DATABASE=zilfu
DB_USERNAME=zilfu
DB_PASSWORD=a-long-random-password

LOG_LEVEL=info

# Add these lines
SITE_ADDRESS=social.example.com
SESSION_SECURE_COOKIE=true
```

Then fill in storage and email. [Configuration](/docs/self-hosting-configuration) explains them.

> Keep `APP_KEY` safe and never change it. Without it, Zilfu cannot read the connections to your social accounts.

### 3. Start

```bash
docker compose up -d
```

The first start downloads Zilfu and creates the database. HTTPS certificates are created for you, as long as your domain already points to the server.

### 4. Create your account

Open `https://social.example.com/signup` and sign up. You see a page that asks you to choose a plan. Your own server has no plans, so give your account unlimited access:

```bash
docker compose exec app php artisan plan:gift you@example.com
```

Reload the page. Teammates you invite do not need this step.

### 5. Check that it works

Open `https://social.example.com/api/health`. It should show `{"status":"ok"}`.

Then [connect your first network](/docs/self-hosting-networks).

## Good to know

- **Anyone can open the sign-up page**, but without access from you they cannot do anything.
- **The marketing pages and this documentation** are not part of your server. They stay on zilfu.app.
- **Accounts that nobody uses are deleted** after 90 days and a warning by email. Accounts you gave access with `plan:gift` are never deleted.

## Run changed code

If you change Zilfu's code, build your own image from it. You need Docker, Node.js 24.10 or a newer 24 version, pnpm 10, PHP 8.4, and Composer 2.

```bash
git clone https://github.com/zilfu/app.git zilfu
cd zilfu
pnpm install --frozen-lockfile
(cd app && composer install)
cp app/.env.example .env
```

This copy of the code is your Zilfu folder. Fill in `.env` as in [step 2](#2-fill-in-your-settings), and add two lines so it runs your build instead of ours:

```bash
ZILFU_IMAGE=zilfu/app
ZILFU_VERSION=local
```

Then build and start. Build again after each change:

```bash
pnpm build:images
docker compose up -d
```

## Use the API, CLI, and assistants

They work the same way with your own address:

| Tool                                                 | Address                                       |
| ---------------------------------------------------- | --------------------------------------------- |
| [API](/docs/api-quickstart)                          | `https://social.example.com/api`              |
| [SDK](/docs/sdk#use-your-own-server)                 | Set `baseUrl` to the API address              |
| [CLI](/docs/cli-getting-started#use-your-own-server) | Add `--base-url` when you sign in             |
| [AI assistants](/docs/mcp-connecting)                | `https://social.example.com/mcp/social-media` |
