import { router, useForm } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Checkbox } from "@zilfu/ui/checkbox";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@zilfu/ui/dropdown-menu";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@zilfu/ui/empty";
import { Field, FieldError, FieldLabel } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { Select } from "@zilfu/ui/select";
import { Separator } from "@zilfu/ui/separator";
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from "@zilfu/ui/sheet";
import {
  CheckIcon,
  CopyIcon,
  ExternalLinkIcon,
  LinkIcon,
  MoreHorizontalIcon,
  RefreshCwIcon,
  Share2Icon,
  Trash2Icon,
} from "lucide-react";
import { useState } from "react";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";
import type { Account } from "@/shared/types";
import type { SharedReport } from "../types";

interface Props {
  reports: SharedReport[];
  accounts: Account[];
  accountId: number | null;
  from: string;
  to: string;
  spaceName: string;
}

const rangeLabel = (report: SharedReport) => {
  return report.range_mode === "rolling"
    ? `Last ${report.rolling_days} days`
    : `${report.starts_on} → ${report.ends_on}`;
};

/**
 * Sharing lives beside Export CSV because it is the same act — handing these
 * numbers to someone outside the app — and belongs next to its sibling rather
 * than behind a nav item of its own.
 */
export function ShareReportSheet({ reports, accounts, accountId, from, to, spaceName }: Props) {
  const { confirm } = useConfirmation();
  const [open, setOpen] = useState(false);
  const [copied, setCopied] = useState<number | null>(null);

  const form = useForm<{
    title: string;
    account_ids: number[];
    range_mode: "rolling" | "fixed";
    rolling_days: number;
    starts_on: string;
    ends_on: string;
  }>({
    title: `${spaceName} — social performance`,
    /* The account being looked at is the one most likely meant. */
    account_ids: accountId === null ? [] : [accountId],
    range_mode: "rolling",
    rolling_days: 30,
    starts_on: from,
    ends_on: to,
  });

  /**
   * Every mutation redirects back to this page, and a full re-render re-fires
   * the page's other deferred props — so rotating a link made the report and
   * the posts table below blank out and reload for no reason. Reloading only
   * this panel's own prop keeps the numbers behind the sheet untouched.
   */
  const reloadPanelOnly = {
    only: ["shared_reports", "flash"],
    preserveScroll: true,
    preserveState: true,
  };

  const onCreate = useFormSubmission(() => {
    form.post("/reports", {
      ...reloadPanelOnly,
      onSuccess: () => {
        return form.setData("title", `${spaceName} — social performance`);
      },
    });
  });

  const onCopy = async (report: SharedReport) => {
    await navigator.clipboard.writeText(report.url);
    setCopied(report.id);
    setTimeout(() => {
      return setCopied(null);
    }, 2000);
  };

  const onDelete = async (report: SharedReport) => {
    if (
      await confirm({
        message: "Delete this report link?",
        description: "Anyone holding the link will get a 404.",
        confirmLabel: "Delete",
        destructive: true,
      })
    ) {
      router.delete(`/reports/${report.id}`, reloadPanelOnly);
    }
  };

  const onRotate = async (report: SharedReport) => {
    if (
      await confirm({
        message: "Generate a new link?",
        description: "The current link stops working immediately.",
        confirmLabel: "Rotate",
      })
    ) {
      router.post(`/reports/${report.id}/rotate`, {}, reloadPanelOnly);
    }
  };

  const toggleAccount = (id: number, checked: boolean) => {
    form.setData(
      "account_ids",
      checked
        ? [...form.data.account_ids, id]
        : form.data.account_ids.filter((a) => {
            return a !== id;
          }),
    );
  };

  return (
    <Sheet open={open} onOpenChange={setOpen}>
      <SheetTrigger asChild>
        <Button variant="outline" size="sm">
          <Share2Icon className="size-3.5" />
          Share report
        </Button>
      </SheetTrigger>
      <SheetContent className="flex w-full flex-col gap-0 overflow-y-auto sm:max-w-md">
        <SheetHeader className="border-b">
          <SheetTitle>Share a report</SheetTitle>
          <SheetDescription>
            A link your client opens without an account, showing these numbers under your brand.
          </SheetDescription>
        </SheetHeader>

        <form onSubmit={onCreate} className="flex flex-col gap-4 px-4 py-4">
          <Field>
            <FieldLabel htmlFor="share-title">Title</FieldLabel>
            <Input
              id="share-title"
              type="text"
              value={form.data.title}
              onChange={(e) => {
                return form.setData("title", e.target.value);
              }}
            />
            {form.errors.title && <FieldError>{form.errors.title}</FieldError>}
          </Field>

          <Field>
            <FieldLabel>Accounts</FieldLabel>
            <div className="flex flex-col gap-2">
              {accounts.map((account) => {
                return (
                  <label key={account.id} className="flex items-center gap-2 text-sm">
                    <Checkbox
                      checked={form.data.account_ids.includes(account.id)}
                      onCheckedChange={(checked) => {
                        return toggleAccount(account.id, checked === true);
                      }}
                    />
                    <span className="truncate">{account.display_name}</span>
                    <span className="text-xs text-muted-foreground capitalize">
                      {account.social}
                    </span>
                  </label>
                );
              })}
            </div>
            <p className="text-xs text-muted-foreground">
              None ticked includes every account in this workspace.
            </p>
          </Field>

          <Field>
            <FieldLabel htmlFor="share-range">Date range</FieldLabel>
            <Select
              id="share-range"
              value={form.data.range_mode}
              onValueChange={(value) => {
                return form.setData("range_mode", value as "rolling" | "fixed");
              }}
              className="w-full"
              options={[
                { value: "rolling", label: "Rolling — always the most recent days" },
                { value: "fixed", label: "Fixed — these exact dates, forever" },
              ]}
            />
          </Field>

          {form.data.range_mode === "rolling" ? (
            <Field>
              <FieldLabel htmlFor="share-days">Days</FieldLabel>
              <Input
                id="share-days"
                type="number"
                min={1}
                max={365}
                className="w-28"
                value={form.data.rolling_days}
                onChange={(e) => {
                  return form.setData("rolling_days", Number(e.target.value));
                }}
              />
              {form.errors.rolling_days && <FieldError>{form.errors.rolling_days}</FieldError>}
            </Field>
          ) : (
            <div className="flex gap-3">
              <Field className="flex-1">
                <FieldLabel htmlFor="share-from">From</FieldLabel>
                <Input
                  id="share-from"
                  type="date"
                  value={form.data.starts_on}
                  onChange={(e) => {
                    return form.setData("starts_on", e.target.value);
                  }}
                />
                {form.errors.starts_on && <FieldError>{form.errors.starts_on}</FieldError>}
              </Field>
              <Field className="flex-1">
                <FieldLabel htmlFor="share-to">To</FieldLabel>
                <Input
                  id="share-to"
                  type="date"
                  value={form.data.ends_on}
                  onChange={(e) => {
                    return form.setData("ends_on", e.target.value);
                  }}
                />
                {form.errors.ends_on && <FieldError>{form.errors.ends_on}</FieldError>}
              </Field>
            </div>
          )}

          <Button type="submit" disabled={form.processing}>
            Create link
          </Button>
        </form>

        <Separator />

        <div className="flex flex-col px-4 py-4">
          <p className="mb-3 text-xs font-medium text-muted-foreground uppercase">Shared links</p>
          {reports.length === 0 ? (
            <Empty className="rounded-lg border border-dashed py-6">
              <EmptyHeader>
                <EmptyMedia variant="icon">
                  <LinkIcon />
                </EmptyMedia>
                <EmptyTitle>No links yet</EmptyTitle>
                <EmptyDescription>
                  Links you create appear here, with how many times each has been opened.
                </EmptyDescription>
              </EmptyHeader>
            </Empty>
          ) : (
            reports.map((report) => {
              return (
                <div
                  key={report.id}
                  className="flex items-center gap-2 border-b py-2.5 last:border-0"
                >
                  <div className="min-w-0 flex-1">
                    <span className="truncate text-sm font-medium">
                      {report.title ?? "Untitled report"}
                    </span>
                    <p className="truncate text-xs text-muted-foreground">
                      {rangeLabel(report)} ·{" "}
                      {report.account_ids === null
                        ? "All accounts"
                        : `${report.account_ids.length} account${report.account_ids.length === 1 ? "" : "s"}`}{" "}
                      · {report.view_count} view{report.view_count === 1 ? "" : "s"}
                    </p>
                  </div>
                  {/* The link is the point of the row, so copying it is the one
                    action that stays visible; the destructive pair sits behind
                    the menu. */}
                  <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    className="size-8 shrink-0"
                    aria-label={copied === report.id ? "Link copied" : "Copy link"}
                    onClick={() => {
                      return onCopy(report);
                    }}
                  >
                    {copied === report.id ? (
                      <CheckIcon className="size-4 text-emerald-600" />
                    ) : (
                      <CopyIcon className="size-4" />
                    )}
                  </Button>
                  <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                      <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        className="size-8 shrink-0"
                        aria-label="More actions"
                      >
                        <MoreHorizontalIcon className="size-4" />
                      </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                      <DropdownMenuItem asChild>
                        <a href={report.url} target="_blank" rel="noopener noreferrer">
                          <ExternalLinkIcon />
                          Open
                        </a>
                      </DropdownMenuItem>
                      <DropdownMenuItem
                        onSelect={() => {
                          return onRotate(report);
                        }}
                      >
                        <RefreshCwIcon />
                        Rotate link
                      </DropdownMenuItem>
                      <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => {
                          return onDelete(report);
                        }}
                      >
                        <Trash2Icon />
                        Delete
                      </DropdownMenuItem>
                    </DropdownMenuContent>
                  </DropdownMenu>
                </div>
              );
            })
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
}
