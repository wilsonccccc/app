---
title: Pinterest
description: Connect a Pinterest account to Zilfu and publish image and video Pins to your boards.
section: Networks
order: 360
updated_at: 2026-12-04
---

Zilfu publishes image and video Pins to your boards and collects analytics.

## Before you connect

You need at least one board. Create it on Pinterest, because Zilfu cannot create boards.

## Connect

1. Open [**Settings → Accounts**](/accounts) and choose **Pinterest**.
2. Sign in and allow every permission.

You connect one account at a time.

## What you can post

- **One image.** If you add several, only the first is used.
- **One video with a cover image.** Add the video first, then an image. The video can be up to 140 seconds, 1920 px wide, and 512 MB.

Text is required, up to 500 characters. It becomes the description of the Pin.

## Options for each Pin

| Option        | What it does                                                       |
| ------------- | ------------------------------------------------------------------ |
| **Board**     | Where the Pin goes. Required. Your first board is selected for you |
| **Pin title** | A title of up to 100 characters                                    |
| **Link**      | The page that opens from the Pin. Start with `https://`            |

## Also available

[Analytics](/docs/analytics): impressions, saves, Pin clicks, outbound clicks, followers, and monthly views. Pinterest counts Pin numbers over the last 90 days, so they can go down.

Follow-up comments, the inbox, and the import of earlier posts are not available.

## Common errors

| Message                                                | What to do                                             |
| ------------------------------------------------------ | ------------------------------------------------------ |
| "No boards found. Create a board on Pinterest first."  | Create a board, then open the post again               |
| "A Pinterest post needs a board ID."                   | Choose a board. With the API, send `metadata.board_id` |
| "Pinterest video pins require a cover image."          | Add an image after the video                           |
| "The link must be a full URL, starting with https://." | Write the complete address                             |

For other problems, see [Troubleshooting](/docs/troubleshooting).
