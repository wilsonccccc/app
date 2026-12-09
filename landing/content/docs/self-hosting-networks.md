---
title: Connect networks
description: Create the developer apps that let your own Zilfu server publish to each social network.
section: Self-hosting
order: 820
updated_at: 2026-12-04
---

Each network asks you to register an app before your server may publish. You do this once for each network, and you only need the networks you use.

## How it works

For every network:

1. Create an app in the network's developer portal.
2. Add this redirect address, with your own domain. It is the same for all networks:

   ```
   https://social.example.com/oauth/callback
   ```

3. Request the permissions listed below.
4. Copy the app's id and secret into `app/.env.production`.
5. Start Zilfu again:

   ```bash
   docker compose --env-file app/.env.production --profile background up -d
   ```

For example, for Instagram:

```bash
INSTAGRAM_CLIENT_ID=your-app-id
INSTAGRAM_CLIENT_SECRET=your-app-secret
INSTAGRAM_REDIRECT_URI=https://social.example.com/oauth/callback
```

> Most networks start your app in a test mode, where only people you add as testers can connect. That is often enough if you only post to your own accounts. To let others connect, the network has to review your app.

## Settings and permissions

Except for Threads, Zilfu refuses a connection when one of these permissions is missing.

| Network   | Portal                                                   | Settings start with | Permissions                                                                                                                                                            |
| --------- | -------------------------------------------------------- | ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Instagram | [Meta for Developers](https://developers.facebook.com)   | `INSTAGRAM_`        | `instagram_business_basic`, `instagram_business_content_publish`, `instagram_business_manage_insights`, `instagram_business_manage_comments`                           |
| Facebook  | [Meta for Developers](https://developers.facebook.com)   | `FACEBOOK_`         | `pages_show_list`, `pages_manage_posts`, `pages_read_engagement`, `pages_read_user_content`, `pages_manage_engagement`, `pages_manage_metadata`, `business_management` |
| Threads   | [Meta for Developers](https://developers.facebook.com)   | `THREADS_`          | `threads_basic`, `threads_content_publish`, `threads_manage_insights`, `threads_manage_replies`, `threads_read_replies`                                                |
| TikTok    | [TikTok for Developers](https://developers.tiktok.com)   | `TIKTOK_`           | `user.info.basic`, `user.info.profile`, `video.publish`, `video.upload`, `video.list`                                                                                  |
| LinkedIn  | [LinkedIn Developers](https://developer.linkedin.com)    | `LINKEDIN_`         | `r_basicprofile`, `w_member_social`, `w_organization_social`, `rw_organization_admin`, `r_organization_social`, `r_member_postAnalytics`                               |
| Pinterest | [Pinterest Developers](https://developers.pinterest.com) | `PINTEREST_`        | `user_accounts:read`, `boards:read`, `boards:write`, `pins:read`, `pins:write`, and the `_secret` version of the last four                                             |
| YouTube   | [Google Cloud](https://console.cloud.google.com)         | `YOUTUBE_`          | `youtube.readonly`, `youtube.upload`                                                                                                                                   |

## Notes for each network

- **Instagram:** use the product called "Instagram API with Instagram Login".
- **TikTok:** the first setting is `TIKTOK_CLIENT_KEY`, not `TIKTOK_CLIENT_ID`. TikTok also asks you to verify the domain of your media files, the one in `AWS_URL`.
- **LinkedIn:** request the "Community Management API" product.
- **YouTube:** only [administrators](/docs/self-hosting-configuration#become-an-administrator) of your server can connect a channel. Google keeps uploads from new apps private until it has reviewed them.
- **X:** new X accounts cannot be connected.

## Get comments right away

Zilfu checks for new comments once an hour. Instagram, Facebook, and Threads can also send them at once.

1. Choose a random word for each network and set it, for example `INSTAGRAM_WEBHOOK_VERIFY_TOKEN=a-random-word`.
2. In the Meta portal, add a webhook with the address below and the same word.

| Network   | Address                                         | Field      |
| --------- | ----------------------------------------------- | ---------- |
| Instagram | `https://social.example.com/webhooks/instagram` | `comments` |
| Facebook  | `https://social.example.com/webhooks/facebook`  | `feed`     |
| Threads   | `https://social.example.com/webhooks/threads`   | `replies`  |

## A network does not connect

- **"Redirect URI" error on the network's page:** the address in the portal must match the one in your settings exactly, including `https://`.
- **"didn't grant every permission Zilfu needs":** the app is missing a permission from the table, or you unticked one.
- **It works for you but not for others:** the app is still in test mode.
