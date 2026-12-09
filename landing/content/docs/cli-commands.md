---
title: CLI commands
description: Every Zilfu CLI command, with its options and an example.
section: CLI
order: 710
updated_at: 2026-12-04
---

Every value is passed as an option, such as `--space 1`. Run any command with `--help` to see its options.

## All commands

| Command                    | What it does                                    |
| -------------------------- | ----------------------------------------------- |
| `zilfu login`              | Sign in and save your key                       |
| `zilfu logout`             | Remove the saved key                            |
| `zilfu whoami`             | Show who is signed in                           |
| `zilfu health`             | Check that Zilfu is up. Needs no key            |
| `zilfu spaces list`        | List your workspaces                            |
| `zilfu accounts list`      | List the social accounts in a workspace         |
| `zilfu posts list`         | List posts                                      |
| `zilfu posts create`       | Create a draft, schedule a post, or publish now |
| `zilfu posts delete`       | Delete a post from Zilfu                        |
| `zilfu media upload`       | Upload a file to use in a post                  |
| `zilfu slots list`         | List posting times                              |
| `zilfu slots create`       | Add posting times                               |
| `zilfu slots delete`       | Remove a posting time                           |
| `zilfu analytics overview` | Compare the accounts in a workspace             |
| `zilfu analytics account`  | Full report for one account                     |
| `zilfu analytics posts`    | Numbers for each post of an account             |

To edit, approve, or retry a post, use the app or the [API](/docs/api-recipes).

### Options for every command

| Option             | Effect                                                                   |
| ------------------ | ------------------------------------------------------------------------ |
| `--json`           | Print JSON instead of a table. See [CLI in scripts](/docs/cli-scripting) |
| `--token <key>`    | Use this API key                                                         |
| `--base-url <url>` | Use this server                                                          |

Put options after the full command: `zilfu posts list --json`, not `zilfu --json posts list`. `login` and `logout` do not support `--json`.

Commands that work inside a workspace need `--space <id>` every time. Find the id with `zilfu spaces list`.

## zilfu spaces list

```bash
zilfu spaces list
```

```
id  name            timezone
--  --------------  -----------
1   Acme Marketing  Europe/Rome
2   Nova Labs       UTC
```

## zilfu accounts list

```bash
zilfu accounts list --space 1
```

```
id  social     display_name  handler   is_active
--  ---------  ------------  --------  ---------
12  instagram  Acme          acme      true
13  linkedin   Acme Inc.     acme-inc  true
14  threads    Acme          acme      false
```

`is_active` is `false` when the account is [paused](/docs/accounts#pause-an-account). To find accounts that need reconnecting, add `--json` and look at `disconnected_at`.

## zilfu posts list

```bash
zilfu posts list --space 1 --status scheduled
```

| Option              | Effect                                                                                              |
| ------------------- | --------------------------------------------------------------------------------------------------- |
| `--status <status>` | `scheduled`, `published`, `error`, `draft`, `processing`, or `pending_approval`. Repeat for several |
| `--account <id>`    | Only this account. Repeat for several                                                               |
| `--from <date>`     | Scheduled or published on or after this date                                                        |
| `--to <date>`       | Scheduled or published on or before this date                                                       |
| `--per-page <n>`    | Posts per page, up to 200. Default 15                                                               |
| `--page <n>`        | Page to show. Default 1                                                                             |

Times are in UTC.

## zilfu posts create

Creates one post per account.

```bash
zilfu posts create --space 1 --account 12 --account 13 \
  --text "Ship day." --at 2026-12-10T09:00:00Z
```

```
id   account_id  status     scheduled_at
---  ----------  ---------  ---------------------------
502  12          scheduled  2026-12-10T09:00:00.000000Z
503  13          scheduled  2026-12-10T09:00:00.000000Z
```

> Without `--draft` or `--at`, the post publishes immediately.

| Option                       | Effect                                                                         |
| ---------------------------- | ------------------------------------------------------------------------------ |
| `--account <id>`             | Account to post to. Required. Repeat for several                               |
| `--text <text>`              | The text for every account                                                     |
| `--account-text <id>=<text>` | Different text for one account. Repeat for several                             |
| `--at <time>`                | When to publish, such as `2026-12-10T09:00:00Z`                                |
| `--draft`                    | Save as a draft                                                                |
| `--media <url>`              | Attach a file you [uploaded](#zilfu-media-upload). Repeat for several          |
| `--comment <text>`           | Add a [follow-up comment](/docs/first-comments)                                |
| `--comment-delay <minutes>`  | When the comment appears after the post, 1 to 10080. Required with `--comment` |
| `--reply <text>`             | Add a reply to make a thread. Repeat in order. For Threads and X               |
| `--reply-media <n>=<url>`    | Attach a file to reply number `n`                                              |

If your [role](/docs/team#roles) cannot publish, the post goes to [approval](/docs/approvals) instead. Its status is `pending_approval`.

### Network options

| Network   | Options                                                                                                                    |
| --------- | -------------------------------------------------------------------------------------------------------------------------- |
| Pinterest | `--board-id` (required), `--title`, `--link`, `--cover-image-url`                                                          |
| TikTok    | `--privacy-level` (required), `--allow-comments`, `--allow-duet`, `--allow-stitch`, `--branded-content`, `--brand-organic` |
| Threads   | `--topic-tag`                                                                                                              |

`--privacy-level` is one of `PUBLIC_TO_EVERYONE`, `MUTUAL_FOLLOW_FRIENDS`, `FOLLOWER_OF_CREATOR`, or `SELF_ONLY`, which means only you can see the post.

To turn a TikTok option off, add `no-`: `--no-allow-comments`.

## zilfu posts delete

```bash
zilfu posts delete --space 1 --post 502
```

There is no confirmation and no undo. A post that is already live stays on the network.

## zilfu media upload

```bash
zilfu media upload --file ./launch.mp4
```

Prints a `url`. Pass it to `posts create --media`. Files can be `jpg`, `jpeg`, `png`, `webp`, `mp4`, or `mov`.

Add `--space <id>` to also keep the file in that workspace's [media library](/docs/media).

## zilfu slots list

A slot is a weekly [posting time](/docs/scheduling#set-up-posting-times). All three `slots` commands need the owner or manager role.

```bash
zilfu slots list --space 1
```

```
id  day  time
--  ---  -----
31  Mon  09:00
33  Fri  17:30
```

## zilfu slots create

```bash
zilfu slots create --space 1 --days mon,wed,fri --time 09:00
```

The time is in your organization's timezone. If a day already has this time, nothing changes.

## zilfu slots delete

```bash
zilfu slots delete --space 1 --slot 33
```

Posts already scheduled keep their time.

## zilfu analytics overview

One row per account, with the number of posts and interactions.

```bash
zilfu analytics overview --space 1 --from 2026-11-01 --to 2026-11-30
```

Without dates, all `analytics` commands cover the last 7 days. A `-` means there is no number to show. It does not mean zero. See [Analytics](/docs/analytics#when-a-number-is-missing).

## zilfu analytics account

```bash
zilfu analytics account --space 1 --account 12
```

## zilfu analytics posts

```bash
zilfu analytics posts --space 1 --account 12 --sort interactions
```

| Option              | Effect                                                                                             |
| ------------------- | -------------------------------------------------------------------------------------------------- |
| `--sort <key>`      | `published_at`, `interactions`, or a metric such as `likes`. Valid keys are listed under the table |
| `--dir <asc\|desc>` | Sort direction. Default `desc`                                                                     |
| `--per-page <n>`    | Posts per page, 10 to 100. Default 20                                                              |
| `--page <n>`        | Page to show. Default 1                                                                            |

## Good to know

- `--at` also accepts a Unix timestamp in **milliseconds**. Times in the past are refused.
- The CLI checks text length, required media, and boards before it sends a post. It cannot check everything, so a network can still refuse a post later.
- `--per-page` and other numbers outside the allowed range are refused, not adjusted.
- The tables leave out many fields. `--json` has all of them.
