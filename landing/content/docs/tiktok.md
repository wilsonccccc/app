---
title: TikTok
description: Connect a TikTok account to Zilfu, publish videos and photo posts, and choose who can see them.
section: Networks
order: 340
updated_at: 2026-12-04
---

Zilfu publishes videos and photo posts to TikTok and collects analytics. Posts go live directly. They do not go to your TikTok drafts.

## Connect

Any TikTok account works.

1. Open [**Settings → Accounts**](/accounts) and choose **TikTok**.
2. Sign in and keep **every** permission on.

You connect one account at a time.

## What you can post

- **One video**, up to 140 seconds, 1920 px wide, and 512 MB. Text up to 2,200 characters.
- **One or several photos**. Text up to 4,000 characters, and a title up to 90. The first photo is the cover.

Text is always required. Text-only posts are not possible.

Do not mix videos and photos. If the first file is a video, only that video is published.

## Options for each post

| Option               | What it does                                                          | At first |
| -------------------- | --------------------------------------------------------------------- | -------- |
| **Photo title**      | A title for photo posts                                               | Empty    |
| **Privacy level**    | Who can see the post: Public, Friends, Followers, or Private          | Public   |
| **Allow comments**   | Lets people comment                                                   | **Off**  |
| **Allow duet**       | Lets people make a duet. Videos only                                  | **Off**  |
| **Allow stitch**     | Lets people use a part of your video. Videos only                     | **Off**  |
| **Disclose content** | Tells viewers that the post promotes your own brand or a paid partner | Off      |

> **Comments are off until you tick Allow comments.**

If you work with a paid partner, turn on **Disclose content** and choose **Branded content**. Such a post cannot be private.

### With the API or an AI assistant

Without a privacy level, the post is **private** and only you can see it. Ask for `PUBLIC_TO_EVERYONE` to publish for everyone. Comments, duets, and stitches are allowed unless you turn them off.

## Also available

[Analytics](/docs/analytics): views, likes, comments, and shares. TikTok does not give Zilfu follower numbers, and private posts have no numbers.

Follow-up comments, the inbox, and the import of earlier posts are not available. Zilfu also has no link to the live post.

## Common errors

| Message                                                    | What to do                                                                                    |
| ---------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| "TikTok does not allow branded content on a private post." | Choose another privacy level                                                                  |
| "TikTok has reached its daily limit …"                     | TikTok limits how many accounts can post through Zilfu in a day. Try later, or post in TikTok |
| "TikTok publishing timed out …"                            | Look in TikTok first. Retry only if the post is not there                                     |
| "This Tiktok post needs at least one image or video."      | Add media                                                                                     |

For other problems, see [Troubleshooting](/docs/troubleshooting).
