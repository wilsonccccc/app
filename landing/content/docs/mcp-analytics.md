---
title: Read analytics
description: How an assistant should read Zilfu analytics, rank posts, and handle missing numbers.
section: AI agents
order: 540
updated_at: 2026-12-04
---

Zilfu reports on one account at a time. There is no total across networks, because networks count different things: Threads reports views and Instagram reports reach. An assistant can compare accounts, but should not add them up.

## Start with the summary

Call `list-account-analytics-tool` with a `space_id`. It returns one row for each account, with a state that says whether its numbers can be trusted:

| State             | Meaning                                                |
| ----------------- | ------------------------------------------------------ |
| `ok`              | Numbers are up to date                                 |
| `partial`         | Some numbers are missing for these dates               |
| `paused`          | Collection has stopped                                 |
| `disconnected`    | The account needs to be reconnected                    |
| `unsupported`     | This network or account type has no analytics in Zilfu |
| `never_collected` | Nothing has been collected yet                         |

## Look at one account

Use the `account_id` from the summary:

- `get-account-analytics-tool` describes **the account**: totals, comparison with the previous period, rates, daily figures, and audience.
- `list-account-posts-tool` describes **its posts**: one row per post, with every number that network reports.

Both accept `from` and `to` as dates, such as `2026-11-01`. Without them you get the last seven days, in the organization's timezone.

## Find the best posts

Ask `list-account-posts-tool` to sort. This returns the ten posts with the most likes in November:

```json
{
  "space_id": 42,
  "account_id": 310,
  "from": "2026-11-01",
  "to": "2026-11-30",
  "sort": "likes",
  "dir": "desc",
  "per_page": 10
}
```

| Input      | Values                                                        | Default        |
| ---------- | ------------------------------------------------------------- | -------------- |
| `sort`     | `published_at`, `interactions`, or any number the account has | `published_at` |
| `dir`      | `desc` or `asc`                                               | `desc`         |
| `per_page` | 10 to 100                                                     | 20             |
| `page`     | 1 or higher                                                   | 1              |

The reply lists the keys you can sort by in `sort.options`. If one is marked `sortable: false`, there are no values to rank yet.

## Read the numbers correctly

- **`null` means not collected.** It never means zero.
- **Names differ by network.** Each number comes with its own label and definition. Use them instead of guessing from the name.
- **Check `status` before you draw a conclusion.** It says why a number is missing.
