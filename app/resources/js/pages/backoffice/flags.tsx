import { Link } from "@inertiajs/react";
import { Badge } from "@zilfu/ui/badge";
import { Switch } from "@zilfu/ui/switch";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { DATA_TABLE_CLASS, DATA_TABLE_HEADER_CLASS, EDGE_TO_EDGE } from "@/components/data-table";
import { PAGE_SHELL_FLUSH_SCROLLER, PageShell } from "@/components/page-shell";
import { useSetFlag } from "@/features/backoffice";
import type { BackofficeFlag } from "@/features/backoffice";
import { BackofficeLayout } from "@/layouts/backoffice-layout";
import { cn } from "@/shared/lib/utils";

interface Props {
  flags: BackofficeFlag[];
}

function Flags({ flags }: Props) {
  const { setFlag } = useSetFlag();

  return (
    <PageShell variant="card">
      <header className="flex shrink-0 flex-col gap-4 px-6 pt-5 pb-4">
        <div className="flex min-w-0 flex-col gap-1">
          {/* Below md the layout's bar already names the page. */}
          <h1 className="hidden text-xs font-medium tracking-[0.12em] text-muted-foreground uppercase md:block">
            Feature flags
          </h1>
          <p className="text-2xl font-semibold tracking-tight">
            <span className="tabular-nums">{flags.length}</span>{" "}
            <span className="text-muted-foreground">
              {flags.length === 1 ? "feature being tried out" : "features being tried out"}
            </span>
          </p>
        </div>
        {/* The one thing the switches cannot say for themselves. */}
        <p className="max-w-3xl text-sm text-muted-foreground">
          A switch turns a feature on for everyone at once. Turning it off again leaves the feature
          with the users it was turned on for by name. To do that for one user, open them under{" "}
          <Link href="/backoffice/users" className="underline underline-offset-2">
            Users
          </Link>
          .
        </p>
      </header>

      <div className={cn(PAGE_SHELL_FLUSH_SCROLLER, EDGE_TO_EDGE, "flex flex-col pb-6")}>
        <div className="min-w-0">
          <Table aria-label="Feature flags" className={cn("min-w-[44rem]", DATA_TABLE_CLASS)}>
            <TableHeader className={DATA_TABLE_HEADER_CLASS}>
              <TableRow>
                <TableHead>Feature</TableHead>
                <TableHead className="w-40">Status</TableHead>
                <TableHead className="w-32 text-right" title="Users it was turned on for by name">
                  Users by name
                </TableHead>
                <TableHead className="w-32 text-right">Everyone</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {flags.map((flag) => {
                return (
                  <TableRow key={flag.name}>
                    <TableCell className="whitespace-normal">
                      <div className="flex min-w-0 flex-col gap-0.5 py-1">
                        <span className="text-sm font-medium">{flag.label}</span>
                        <span className="text-xs text-muted-foreground">{flag.description}</span>
                      </div>
                    </TableCell>
                    <TableCell>
                      {flag.everyone ? (
                        <Badge variant="secondary" className="font-normal">
                          On for everyone
                        </Badge>
                      ) : flag.people > 0 ? (
                        <Badge variant="outline" className="font-normal">
                          On for some
                        </Badge>
                      ) : (
                        <Badge variant="outline" className="font-normal text-muted-foreground">
                          Off
                        </Badge>
                      )}
                    </TableCell>
                    <TableCell className="text-right text-sm text-muted-foreground tabular-nums">
                      {flag.people}
                    </TableCell>
                    <TableCell className="text-right">
                      <Switch
                        checked={flag.everyone}
                        onCheckedChange={(checked) => {
                          return setFlag(flag.name, checked);
                        }}
                        aria-label={`${flag.label} for everyone`}
                      />
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </div>
      </div>
    </PageShell>
  );
}

Flags.layout = (page: React.ReactNode) => {
  return <BackofficeLayout title="Feature Flags">{page}</BackofficeLayout>;
};

export default Flags;
