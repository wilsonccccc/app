---
title: CLI in scripts
description: Use the Zilfu CLI in scripts and automated builds, with JSON output, exit codes, and paging.
section: CLI
order: 720
updated_at: 2026-12-04
---

The CLI works well in scripts. Give it a key, ask for JSON, and check the exit code.

## Sign in from a script

```bash
export ZILFU_TOKEN="$(cat /run/secrets/zilfu_token)"
```

Create a separate token for each script under **Additional tokens** in [Settings → REST APIs](/settings/api). You can then revoke one without breaking the others.

## Read the output as JSON

Add `--json` to any command. Do not read the tables from a script, because their columns can change.

```bash
zilfu spaces list --json | jq -r '.[] | select(.name == "Acme") | .id'
```

| Command                                                      | JSON output                                        |
| ------------------------------------------------------------ | -------------------------------------------------- |
| `spaces list`, `accounts list`, `slots list`, `slots create` | A list                                             |
| `posts create`                                               | A list with one post per account                   |
| `posts list`, `analytics posts`                              | An object. Rows are in `data`, paging is in `meta` |
| `analytics overview`                                         | A list with one entry per account                  |
| `analytics account`, `media upload`, `whoami`, `health`      | An object                                          |
| `posts delete`, `slots delete`                               | `{"deleted": true, "id": 502}`                     |

In JSON, `status` is a number. See [the list of post statuses](/docs/api-recipes#find-and-retry-failed-posts).

## Upload a file and schedule it

```bash
url=$(zilfu media upload --file ./photo.jpg --json | jq -r .url)

zilfu posts create --space 1 --account 12 \
  --text "Behind the scenes." --media "$url" \
  --at 2026-12-10T09:00:00Z --json
```

## Find accounts that need attention

```bash
# Needs reconnecting
zilfu accounts list --space 1 --json \
  | jq -r '.[] | select(.disconnected_at != null) | .handler'

# Posts that failed, with the reason
zilfu posts list --space 1 --status error --json \
  | jq -r '.data[] | "\(.id): \(.metadata.error)"'
```

## Read every page

The CLI returns one page at a time. Stop at `meta.last_page`:

```bash
page=1
while :; do
  body=$(zilfu posts list --space 1 --per-page 100 --page "$page" --json) || exit 1
  echo "$body" | jq -c '.data[]'
  [ "$page" -ge "$(echo "$body" | jq '.meta.last_page')" ] && break
  page=$((page + 1))
done
```

## Handle errors

| Exit code | Meaning                               |
| --------- | ------------------------------------- |
| `0`       | It worked, even if the list is empty  |
| `1`       | Something failed                      |
| `130`     | You stopped `zilfu login` with Ctrl-C |

Errors are plain text on stderr and start with the status from the API:

```
Error 401: Unauthenticated.
```

`Error 0` means Zilfu could not be reached. An error without a number means the CLI refused the command before sending it. See [API errors](/docs/api-errors) for each status.

## Before you automate posting

- **Do not repeat `posts create` after a timeout.** The posts may already exist, and you would publish twice. List the posts first.
- **Check the status in the response.** If the role behind the key cannot publish, the command succeeds but the post waits for [approval](/docs/approvals).
- **Pace large jobs.** You can create 30 posts requests per minute. See [Rate limits](/docs/rate-limits).
- **Deleting is immediate.** There is no confirmation and no undo.

`slots create` is safe to run again and again. It never adds the same time twice.

## Good to know

- The CLI does not retry and sets no time limit. Use `timeout 30 zilfu …` if a slow answer would block your job.
- `posts create` sends two requests, because it looks up your accounts first. Both count towards your limit.
- Some notes go to stderr even when a command works. Decide by the exit code.
- If a required option is missing, help text goes to stdout. Check the exit code before reading the JSON.
- `zilfu … | head -1` can exit with `1` although the command worked. Save the output to a file first.
