import { Link, useForm } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Checkbox } from "@zilfu/ui/checkbox";
import { DateRangePicker } from "@zilfu/ui/date-range-picker";
import { Label } from "@zilfu/ui/label";
import { Select } from "@zilfu/ui/select";
import { cn } from "@/shared/lib/utils";
import type { Paginated } from "@/shared/types";
import type {
  BackofficePostSocialSummary,
  BackofficePublishedDay,
  BackofficePublishedPost,
} from "../types";
import { PublishedPostsChart } from "./published-posts-chart";
import { PublishedPostsTable } from "./published-posts-table";

export interface PostActivityProps {
  published_per_day: BackofficePublishedDay[];
  posts_by_social: BackofficePostSocialSummary[];
  published_posts: Paginated<BackofficePublishedPost>;
  filters: { from: string; to: string; statuses: number[]; account_id?: string | null };
  account_options?: { value: string; label: string }[];
  status_options: { value: number; label: string }[];
}

export function PostActivity({
  published_per_day,
  published_posts,
  filters,
  status_options,
  account_options,
  url,
  showTable = true,
}: PostActivityProps & {
  url: string;
  showTable?: boolean;
}) {
  const { from, to, total } = published_posts.meta;
  const form = useForm(filters);

  return (
    <div className="flex flex-col gap-4">
      <form
        className="overflow-hidden rounded-xl border bg-card shadow-xs"
        onSubmit={(event) => {
          event.preventDefault();
          form.get(url, { preserveScroll: true, preserveState: "errors" });
        }}
      >
        <div className="flex flex-col gap-4 p-4">
          <div className="flex flex-col gap-3 lg:flex-row lg:items-end">
            <div className="flex min-w-0 flex-1 flex-col gap-3 sm:flex-row sm:items-end">
              {account_options && (
                <div className="grid min-w-0 gap-1.5 text-sm font-medium">
                  Account
                  <Select
                    aria-label="Account"
                    value={form.data.account_id ?? ""}
                    onValueChange={(value) => {
                      form.setData("account_id", value);
                    }}
                    className="w-full min-w-48 sm:max-w-80"
                    searchPlaceholder="Search accounts…"
                    options={[
                      { value: "", label: "All accounts" },
                      ...account_options.map((account) => {
                        return { value: String(account.value), label: account.label };
                      }),
                    ]}
                  />
                </div>
              )}
              <div className="grid min-w-0 gap-1.5">
                <div className="flex items-center gap-2 text-sm font-medium">
                  Date range
                  <span className="text-xs font-normal text-muted-foreground">UTC</span>
                </div>
                <div className="flex min-w-0 items-center gap-2">
                  <DateRangePicker
                    from={form.data.from}
                    to={form.data.to}
                    timezone="UTC"
                    className="min-w-0 flex-1 sm:min-w-72"
                    onChange={(range) => {
                      form.setData("from", range.from);
                      form.setData("to", range.to);
                    }}
                  />
                </div>
              </div>
            </div>
            <div className="flex shrink-0 items-center gap-2 lg:ml-auto">
              <Button variant="ghost" asChild>
                <Link href={url}>Reset</Link>
              </Button>
              <Button type="submit" disabled={form.processing || form.data.statuses.length === 0}>
                Apply filters
              </Button>
            </div>
          </div>

          <fieldset className="border-t pt-4">
            <legend className="mb-2.5 text-sm font-medium">Post statuses</legend>
            <div className="flex flex-wrap gap-2">
              {status_options.map((status) => {
                const selected = form.data.statuses.includes(status.value);

                return (
                  <Label
                    key={status.value}
                    htmlFor={`post-status-${status.value}`}
                    className={cn(
                      "h-8 cursor-pointer rounded-md border bg-background px-2.5 font-normal shadow-xs transition-colors hover:bg-muted/60",
                      selected && "border-primary/30 bg-primary/5 dark:bg-primary/10",
                    )}
                  >
                    <Checkbox
                      id={`post-status-${status.value}`}
                      checked={selected}
                      onCheckedChange={(checked) => {
                        const statuses =
                          checked === true
                            ? [...form.data.statuses, status.value]
                            : form.data.statuses.filter((value) => {
                                return value !== status.value;
                              });

                        form.setData("statuses", statuses);
                      }}
                    />
                    {status.label}
                  </Label>
                );
              })}
            </div>
          </fieldset>

          {form.data.statuses.length === 0 && (
            <p className="text-sm text-destructive">Select at least one post status.</p>
          )}
          {Object.entries(form.errors).map(([key, error]) => {
            return (
              <p key={key} role="alert" className="text-sm text-destructive">
                {error}
              </p>
            );
          })}
        </div>
      </form>
      <p className="text-sm text-muted-foreground">
        {filters.from} – {filters.to} (UTC). Published posts use their publish date; other posts use
        their scheduled date, or creation date when unscheduled. Thread replies and imported posts
        are excluded.
      </p>
      <PublishedPostsChart days={published_per_day} statuses={filters.statuses} />
      {showTable && (
        <div className="flex flex-col gap-4">
          <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <h2 className="text-sm font-medium">Matching posts</h2>
            <p className="text-xs text-muted-foreground tabular-nums">
              {from !== null && to !== null
                ? `${from.toLocaleString()}–${to.toLocaleString()} of ${total.toLocaleString()}, newest first`
                : "No matching posts"}
            </p>
          </div>
          <PublishedPostsTable posts={published_posts.data} />
          {(published_posts.links.prev || published_posts.links.next) && (
            <div className="flex justify-between">
              {published_posts.links.prev ? (
                <Button variant="outline" size="sm" asChild>
                  <Link href={published_posts.links.prev}>Previous</Link>
                </Button>
              ) : (
                <span />
              )}
              {published_posts.links.next && (
                <Button variant="outline" size="sm" asChild>
                  <Link href={published_posts.links.next}>Next</Link>
                </Button>
              )}
            </div>
          )}
        </div>
      )}
    </div>
  );
}
