import { Head, Link } from "@inertiajs/react";
import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Card, CardContent, CardHeader } from "@zilfu/ui/card";
import {
  Building2Icon,
  CircleCheckIcon,
  LockKeyholeIcon,
  LogOutIcon,
  RefreshCwIcon,
} from "lucide-react";

interface Props {
  organizations: Array<{ id: number; name: string }>;
}

export default function AccessSuspended({ organizations }: Props) {
  const hasPausedOrganizations = organizations.length > 0;

  return (
    <>
      <Head title="Workspace access paused — Zilfu" />
      <main className="relative flex min-h-svh items-center justify-center overflow-hidden bg-background px-5 py-10 sm:px-8">
        <div
          aria-hidden="true"
          className="pointer-events-none absolute inset-x-0 top-0 h-72 bg-linear-to-b from-primary/8 to-transparent"
        />
        <div
          aria-hidden="true"
          className="pointer-events-none absolute top-[-10rem] left-1/2 size-96 -translate-x-1/2 rounded-full bg-primary/8 blur-3xl"
        />

        <section className="relative w-full max-w-xl">
          <div className="mb-7 flex items-center justify-center gap-2.5" aria-label="Zilfu">
            <img src="/apple-touch-icon.png" alt="" className="size-8 rounded-lg" />
            <span className="text-lg font-semibold tracking-tight">Zilfu</span>
          </div>

          <Card className="gap-0 rounded-2xl py-0 shadow-xl shadow-black/5 ring-foreground/10">
            <div className="h-1 bg-linear-to-r from-primary/35 via-primary to-primary/35" />

            <CardHeader className="gap-0 px-6 pt-7 pb-0 sm:px-8 sm:pt-8">
              <div className="mb-5 flex size-12 items-center justify-center justify-self-start rounded-xl bg-primary/10 ring-1 ring-primary/20">
                <LockKeyholeIcon className="size-5 text-primary" />
              </div>
              <p className="text-xs font-semibold tracking-[0.12em] text-primary uppercase">
                Access paused
              </p>
              <h1 className="mt-2 text-2xl leading-tight font-semibold tracking-tight sm:text-3xl">
                Your account is still active
              </h1>
              <p className="mt-3 max-w-lg text-sm leading-6 text-muted-foreground sm:text-base">
                {hasPausedOrganizations
                  ? "None of your workspaces are available right now because their organization owners’ paid access ended."
                  : "There are currently no workspaces available for this account."}
              </p>
            </CardHeader>

            <CardContent className="px-6 pt-6 pb-7 sm:px-8 sm:pb-8">
              {hasPausedOrganizations ? (
                <section aria-labelledby="paused-organizations-heading">
                  <div className="mb-2.5 flex items-center justify-between gap-3">
                    <h2
                      id="paused-organizations-heading"
                      className="text-sm font-medium text-foreground"
                    >
                      Paused {organizations.length === 1 ? "organization" : "organizations"}
                    </h2>
                    <span className="text-xs text-muted-foreground tabular-nums">
                      {organizations.length} affected
                    </span>
                  </div>
                  <ul className="overflow-hidden rounded-xl border bg-muted/20">
                    {organizations.map((organization, index) => {
                      return (
                        <li
                          key={organization.id}
                          className={`flex items-center gap-3 px-4 py-3.5 ${index > 0 ? "border-t" : ""}`}
                        >
                          <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-background ring-1 ring-foreground/10">
                            <Building2Icon className="size-4 text-muted-foreground" />
                          </span>
                          <span className="min-w-0 flex-1">
                            <span className="block truncate text-sm font-medium">
                              {organization.name}
                            </span>
                            <span className="block text-xs text-muted-foreground">
                              All workspace access is paused
                            </span>
                          </span>
                          <Badge variant="outline">Paused</Badge>
                        </li>
                      );
                    })}
                  </ul>
                </section>
              ) : null}

              {hasPausedOrganizations ? (
                <>
                  <div className="mt-5 flex gap-3 rounded-xl border border-emerald-600/20 bg-emerald-500/5 p-4 dark:border-emerald-400/20">
                    <CircleCheckIcon className="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                    <div>
                      <p className="text-sm font-medium">Your access is preserved</p>
                      <p className="mt-1 text-sm leading-5 text-muted-foreground">
                        Your role and permissions return automatically when an owner restores their
                        paid plan. You won’t need another invitation.
                      </p>
                    </div>
                  </div>

                  <p className="mt-5 text-sm leading-5 text-muted-foreground">
                    Ask the organization owner to resubscribe, then check your access again.
                  </p>
                </>
              ) : (
                <p className="mt-5 text-sm leading-5 text-muted-foreground">
                  Ask a workspace owner to invite you, or sign out if you meant to use another
                  account.
                </p>
              )}

              <div className="mt-5 flex flex-col gap-2 sm:flex-row">
                <Button asChild className="sm:flex-1">
                  <Link href="/posts">
                    <RefreshCwIcon />
                    Check access again
                  </Link>
                </Button>
                <Button asChild variant="outline" className="sm:flex-1">
                  <Link href="/signout" method="post" as="button">
                    <LogOutIcon />
                    Sign out
                  </Link>
                </Button>
              </div>
            </CardContent>
          </Card>
        </section>
      </main>
    </>
  );
}
