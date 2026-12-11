---
title: Configuration
description: The settings you need to run Zilfu on your own server, including storage, email, and sign-in.
section: Self-hosting
order: 810
updated_at: 2026-12-12
---

All settings live in `.env`, in your Zilfu folder. After a change, start Zilfu again so it reads them:

```bash
docker compose up -d
```

## Required

| Setting                                     | What it is                                                        |
| ------------------------------------------- | ----------------------------------------------------------------- |
| `APP_KEY`                                   | Protects the connections to your social accounts. Never change it |
| `APP_URL`                                   | The public address, such as `https://social.example.com`          |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The database. It is created with these values on the first start  |
| The `AWS_` settings                         | [Storage](#storage)                                               |

## Public address

| Setting                   | Value                                                                    |
| ------------------------- | ------------------------------------------------------------------------ |
| `SITE_ADDRESS`            | Your domain, without `https://`                                          |
| `SESSION_SECURE_COOKIE`   | `true`                                                                   |
| `HTTP_BIND`, `HTTPS_BIND` | Optional. The ports Zilfu listens on: `80` and `443` unless you set them |

Without `SITE_ADDRESS`, Zilfu answers on plain HTTP at port 80. That is fine for a look around, but most networks only work with a public HTTPS address. To keep Zilfu on the server itself, set `HTTP_BIND=127.0.0.1:8080` and open `http://localhost:8080`.

## Storage

Zilfu needs a bucket for images and videos. Any S3-compatible service works.

| Setting                                      | Example                                                                    |
| -------------------------------------------- | -------------------------------------------------------------------------- |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | The keys from your storage provider                                        |
| `AWS_DEFAULT_REGION`                         | `eu-central-1`, or `auto` for R2                                           |
| `AWS_BUCKET`                                 | `zilfu-media`                                                              |
| `AWS_ENDPOINT`                               | `https://s3.eu-central-1.amazonaws.com`, or the address from your provider |
| `AWS_URL`                                    | `https://media.example.com`                                                |

Three things must be right:

1. **`AWS_URL` is public.** Networks download your images and videos from there.
2. **The bucket accepts uploads from your domain.** Browsers upload files directly, so add this CORS rule:

   ```json
   [
     {
       "AllowedOrigins": ["https://social.example.com"],
       "AllowedMethods": ["GET", "PUT"],
       "AllowedHeaders": ["Content-Type"]
     }
   ]
   ```

3. **Nothing else uses the bucket.** Zilfu cleans up files it no longer needs.

## Email

Email is used for invitations, approvals, and warnings about failed posts. Without it, Zilfu still publishes, but nobody gets a message.

```bash
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=your-user
MAIL_PASSWORD=your-password
MAIL_FROM_ADDRESS=zilfu@example.com
MAIL_FROM_NAME=Zilfu
```

## Optional

| Setting                                                           | What it adds                                                                                                                           |
| ----------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Sign in with Google. The redirect address is `{APP_URL}/auth/google/callback`. Without them the Google button shows, but does not work |
| `PASSPORT_PRIVATE_KEY`, `PASSPORT_PUBLIC_KEY`                     | Lets Claude connect by signing in. See [below](#let-claude-sign-in)                                                                    |
| `SENTRY_LARAVEL_DSN`, `SENTRY_BROWSER_DSN`                        | Sends errors to your Sentry project                                                                                                    |
| The `STRIPE_` settings                                            | Paid plans. You only need them if you sell access to others                                                                            |
| `MEDIA_VIDEO_MAX_BYTES`, `MEDIA_IMAGE_MAX_BYTES`                  | Other size limits for media                                                                                                            |
| `ZILFU_VERSION`                                                   | Runs one version, such as `1.21.0`, instead of the newest                                                                              |
| `ZILFU_IMAGE`                                                     | Runs another image, such as [your own build](/docs/self-hosting#run-changed-code)                                                      |

Leave the settings for PostHog, Crisp, and Resend segments empty. They belong to zilfu.app.

### Let Claude sign in

Assistants that use an API key work without any setup. The Claude connector signs in instead, and needs two keys:

```bash
openssl genrsa -out oauth-private.key 4096
openssl rsa -in oauth-private.key -pubout -out oauth-public.key
```

Copy the content of `oauth-private.key` and `oauth-public.key` into `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY`, in quotes. Then delete the two files. If you change the keys later, Claude has to connect again.

## Become an administrator

An administrator can open `/backoffice` to see users, give them access, and check incoming messages from networks. Look up your user number, then use it in the second command:

```bash
docker compose exec app php artisan tinker \
  --execute="echo App\Models\User::where('email', 'you@example.com')->value('id');"

docker compose exec app php artisan app:admin 1
```
