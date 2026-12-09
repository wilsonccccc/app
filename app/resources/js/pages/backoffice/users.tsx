import { Link, router, usePage } from "@inertiajs/react";
import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Checkbox } from "@zilfu/ui/checkbox";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@zilfu/ui/empty";
import { Input } from "@zilfu/ui/input";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import {
  ChevronRightIcon,
  ClockIcon,
  CreditCardIcon,
  PlugIcon,
  SearchIcon,
  Trash2Icon,
  UsersRoundIcon,
} from "lucide-react";
import { useState } from "react";
import {
  DATA_TABLE_CLASS,
  DATA_TABLE_HEADER_CLASS,
  EDGE_TO_EDGE,
  TablePagination,
} from "@/components/data-table";
import { PAGE_SHELL_FLUSH_SCROLLER, PageShell } from "@/components/page-shell";
import { SingleSelectFilter } from "@/components/single-select-filter";
import { SortableTableHead, UserRoleTabs, useDeleteUsers } from "@/features/backoffice";
import type {
  BackofficeUserFilters,
  BackofficeUserRole,
  BackofficeUserRow,
  BackofficeUserSortKey,
} from "@/features/backoffice";
import { BackofficeLayout } from "@/layouts/backoffice-layout";
import { formatCalendarDateTime } from "@/shared/lib/dates";
import { hasReachedLimit } from "@/shared/lib/quota";
import { cn } from "@/shared/lib/utils";
import type { Paginated } from "@/shared/types";

type Direction = "asc" | "desc";

interface Props {
  users: Paginated<BackofficeUserRow>;
  counts: Record<BackofficeUserRole, number>;
  filters: BackofficeUserFilters;
  sort: { key: BackofficeUserSortKey; direction: Direction };
  plans: { key: string; label: string }[];
}

const DEFAULT_SORT = { key: "joined", direction: "desc" } as const;

/** Completes the headline after the active tab's count: [one, many]. */
const HEADLINE: Record<BackofficeUserRole, [string, string]> = {
  all: ["user", "users"],
  solo: ["solo user", "solo users"],
  owner: ["organization owner", "organization owners"],
  member: ["organization member", "organization members"],
};

const ACCOUNT_OPTIONS = [
  { value: "all", label: "Any accounts" },
  { value: "with", label: "Has accounts" },
  { value: "without", label: "No accounts" },
];

const ACTIVITY_OPTIONS = [
  { value: "all", label: "Any activity" },
  // Server-side User::scopeInactive(): solo, unpaid, 90 days without use,
  // posting or a queue.
  { value: "inactive", label: "Inactive" },
];

/** `used / limit` against the plan, red once a capped pool is full. `∞` where uncapped. */
function Usage({ used, limit, capped }: { used: number; limit: number | null; capped: boolean }) {
  return (
    <TableCell
      className={cn(
        "text-right text-sm tabular-nums",
        capped && hasReachedLimit(used, limit)
          ? "font-medium text-destructive"
          : "text-muted-foreground",
      )}
    >
      {used} / {limit ?? "∞"}
    </TableCell>
  );
}

function Users({ users, counts, filters, sort, plans }: Props) {
  const [query, setQuery] = useState(filters.search);
  const [checked, setChecked] = useState<Set<number>>(new Set());
  const { removeMany } = useDeleteUsers();
  const viewerId = usePage().props.auth.user?.id;

  const role = (filters.role || "all") as BackofficeUserRole;
  const total = counts[role];
  const rows = users.data;

  // Yourself and payers are skipped server-side, so they are never offered.
  const selectable = rows.filter((user) => {
    return !user.subscribed && user.id !== viewerId;
  });

  const allChecked =
    selectable.length > 0 &&
    selectable.every((user) => {
      return checked.has(user.id);
    });

  /** Every change but paging starts back at page 1; defaults stay out of the URL. */
  function visit(changes: Partial<BackofficeUserFilters & { sort: typeof sort; page: number }>) {
    const next = { ...filters, search: query, sort, page: 1, ...changes };

    const isDefaultSort =
      next.sort.key === DEFAULT_SORT.key && next.sort.direction === DEFAULT_SORT.direction;

    setChecked(new Set());
    router.get(
      "/backoffice/users",
      {
        ...(next.search.trim() ? { search: next.search.trim() } : {}),
        ...(next.role ? { role: next.role } : {}),
        ...(next.activity ? { activity: next.activity } : {}),
        ...(next.plan ? { plan: next.plan } : {}),
        ...(next.accounts ? { accounts: next.accounts } : {}),
        ...(isDefaultSort ? {} : { sort: next.sort.key, direction: next.sort.direction }),
        ...(next.page > 1 ? { page: next.page } : {}),
      },
      { preserveState: true },
    );
  }

  function sortBy(key: BackofficeUserSortKey) {
    // Names read A→Z first; dates and counts lead with the largest.
    const direction: Direction =
      key === sort.key
        ? sort.direction === "asc"
          ? "desc"
          : "asc"
        : key === "name"
          ? "asc"
          : "desc";

    visit({ sort: { key, direction } });
  }

  function head(key: BackofficeUserSortKey, label: string, className?: string) {
    return (
      <SortableTableHead
        className={className}
        direction={sort.key === key ? sort.direction : null}
        onSort={() => {
          return sortBy(key);
        }}
      >
        {label}
      </SortableTableHead>
    );
  }

  function toggle(id: number) {
    setChecked((prev) => {
      const next = new Set(prev);

      if (next.has(id)) {
        next.delete(id);
      } else {
        next.add(id);
      }

      return next;
    });
  }

  function toggleAll() {
    setChecked(
      allChecked
        ? new Set()
        : new Set(
            selectable.map((user) => {
              return user.id;
            }),
          ),
    );
  }

  return (
    <PageShell variant="card">
      <header className="flex shrink-0 flex-col gap-4 px-6 pt-5 pb-4">
        <div className="flex min-w-0 flex-col gap-1">
          {/* Below md the layout's bar already names the page. */}
          <h1 className="hidden text-xs font-medium tracking-[0.12em] text-muted-foreground uppercase md:block">
            Users
          </h1>
          <p className="text-2xl font-semibold tracking-tight">
            <span className="tabular-nums">{total}</span>{" "}
            <span className="text-muted-foreground">{HEADLINE[role][total === 1 ? 0 : 1]}</span>
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <UserRoleTabs
            value={role}
            counts={counts}
            onChange={(next) => {
              return visit({ role: next === "all" ? "" : next });
            }}
          />
          <div className="flex flex-wrap items-center gap-2 sm:ml-auto">
            {checked.size > 0 ? (
              <>
                <span className="px-2 text-xs font-medium tabular-nums">
                  {checked.size} selected
                </span>
                <Button
                  variant="outline"
                  size="sm"
                  className="h-8 text-xs text-destructive hover:text-destructive"
                  onClick={() => {
                    void removeMany([...checked], {
                      onSuccess: () => {
                        return setChecked(new Set());
                      },
                    });
                  }}
                >
                  <Trash2Icon className="size-3.5" /> Delete
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  className="h-8 text-xs"
                  onClick={() => {
                    return setChecked(new Set());
                  }}
                >
                  Clear
                </Button>
              </>
            ) : (
              <>
                <form
                  role="search"
                  onSubmit={(event) => {
                    event.preventDefault();
                    visit({ search: query });
                  }}
                  className="relative"
                >
                  <SearchIcon className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                  <Input
                    type="search"
                    value={query}
                    onChange={(event) => {
                      return setQuery(event.target.value);
                    }}
                    placeholder="Name, email, org…"
                    aria-label="Search users"
                    className="h-8 w-56 pl-8 text-sm"
                  />
                </form>
                <SingleSelectFilter
                  options={[
                    { value: "all", label: "All plans" },
                    ...plans.map((option) => {
                      return { value: option.key, label: option.label };
                    }),
                  ]}
                  value={filters.plan || "all"}
                  onChange={(value) => {
                    return visit({ plan: value === "all" ? "" : value });
                  }}
                  icon={CreditCardIcon}
                  label="Filter by plan"
                />
                <SingleSelectFilter
                  options={ACCOUNT_OPTIONS}
                  value={filters.accounts || "all"}
                  onChange={(value) => {
                    return visit({ accounts: value === "all" ? "" : value });
                  }}
                  icon={PlugIcon}
                  label="Filter by connected accounts"
                />
                <SingleSelectFilter
                  options={ACTIVITY_OPTIONS}
                  value={filters.activity || "all"}
                  onChange={(value) => {
                    return visit({ activity: value === "all" ? "" : value });
                  }}
                  icon={ClockIcon}
                  label="Filter by activity"
                  className="-mr-2.5"
                />
              </>
            )}
          </div>
        </div>
      </header>

      <div className={cn(PAGE_SHELL_FLUSH_SCROLLER, EDGE_TO_EDGE, "flex flex-col pb-6")}>
        {rows.length === 0 ? (
          <Empty className="border bg-muted/50">
            <EmptyHeader>
              <EmptyMedia variant="icon">
                <UsersRoundIcon />
              </EmptyMedia>
              <EmptyTitle>No users match</EmptyTitle>
              <EmptyDescription>
                Try another tab, or loosen the search and filters.
              </EmptyDescription>
            </EmptyHeader>
          </Empty>
        ) : (
          <div className="min-w-0">
            <Table aria-label="Users" className={cn("min-w-[74rem]", DATA_TABLE_CLASS)}>
              <TableHeader className={DATA_TABLE_HEADER_CLASS}>
                <TableRow>
                  <TableHead className="w-11">
                    <Checkbox
                      checked={checked.size === 0 ? false : allChecked ? true : "indeterminate"}
                      onCheckedChange={toggleAll}
                      disabled={selectable.length === 0}
                      aria-label="Select all deletable users on this page"
                    />
                  </TableHead>
                  {head("name", "User")}
                  <TableHead className="w-28">Plan</TableHead>
                  {head("accounts", "Accounts", "w-28 text-right")}
                  <TableHead
                    className="w-32 text-right"
                    title="Posts counted against the plan this month"
                  >
                    This month
                  </TableHead>
                  {head("posts", "Posts", "w-20 text-right")}
                  {head("last_activity", "Last activity", "w-40")}
                  {head("joined", "Joined", "w-40")}
                  <TableHead className="w-12" />
                </TableRow>
              </TableHeader>
              <TableBody>
                {rows.map((user) => {
                  const locked = user.subscribed || user.id === viewerId;

                  return (
                    <TableRow
                      key={user.id}
                      data-state={checked.has(user.id) ? "selected" : undefined}
                    >
                      <TableCell>
                        <Checkbox
                          checked={checked.has(user.id)}
                          onCheckedChange={() => {
                            return toggle(user.id);
                          }}
                          disabled={locked}
                          title={
                            locked
                              ? user.id === viewerId
                                ? "You can't delete yourself"
                                : "Users on a paid plan can't be bulk deleted"
                              : undefined
                          }
                          aria-label={`Select ${user.name}`}
                        />
                      </TableCell>
                      <TableCell>
                        <div className="flex min-w-0 flex-col">
                          <Link
                            href={`/backoffice/users/${user.id}`}
                            className="truncate text-sm font-medium hover:underline"
                          >
                            {user.name}
                          </Link>
                          <span className="truncate text-xs text-muted-foreground">
                            {user.email}
                          </span>
                        </div>
                      </TableCell>
                      <TableCell>
                        <Badge
                          variant={user.is_gifted ? "secondary" : "outline"}
                          className="font-normal"
                        >
                          {user.is_gifted ? "Gifted" : user.plan_label}
                        </Badge>
                      </TableCell>
                      <Usage
                        used={user.accounts_count}
                        limit={user.max_connectable_accounts}
                        capped={!user.is_gifted}
                      />
                      <Usage
                        used={user.posts_used_this_month}
                        limit={user.monthly_post_limit}
                        capped={!user.is_gifted}
                      />
                      <TableCell className="text-right text-sm text-muted-foreground tabular-nums">
                        {user.created_posts_count}
                      </TableCell>
                      <TableCell className="text-sm text-muted-foreground">
                        {user.last_activity_at
                          ? formatCalendarDateTime(user.last_activity_at)
                          : "Not recorded"}
                      </TableCell>
                      <TableCell className="text-sm text-muted-foreground">
                        {formatCalendarDateTime(user.created_at)}
                      </TableCell>
                      <TableCell className="text-right">
                        <Button variant="ghost" size="icon-sm" asChild>
                          <Link
                            href={`/backoffice/users/${user.id}`}
                            aria-label={`View ${user.name}`}
                          >
                            <ChevronRightIcon />
                          </Link>
                        </Button>
                      </TableCell>
                    </TableRow>
                  );
                })}
              </TableBody>
            </Table>

            <TablePagination
              page={users.meta.current_page}
              lastPage={users.meta.last_page}
              onPage={(page) => {
                return visit({ page });
              }}
            />
          </div>
        )}
      </div>
    </PageShell>
  );
}

Users.layout = (page: React.ReactNode) => {
  return <BackofficeLayout title="Users">{page}</BackofficeLayout>;
};

export default Users;
