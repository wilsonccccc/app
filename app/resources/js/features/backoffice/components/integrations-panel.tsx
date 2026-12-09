import { Badge } from "@zilfu/ui/badge";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { DATA_TABLE_HEADER_CLASS } from "@/components/data-table";
import type { BackofficeIntegrations } from "../types";
import { DetailSection, SECTION_TABLE_CLASS } from "./detail-section";

function Enabled({ on, onLabel, offLabel }: { on: boolean; onLabel: string; offLabel: string }) {
  return (
    <Badge variant={on ? "secondary" : "outline"} className="font-normal">
      {on ? onLabel : offLabel}
    </Badge>
  );
}

/** Webhooks, bio pages and shared report links configured in the spaces. */
export function IntegrationsPanel({ integrations }: { integrations: BackofficeIntegrations }) {
  return (
    <>
      <DetailSection title="Webhooks" empty={integrations.webhooks.length === 0 && "No webhooks."}>
        <Table className={SECTION_TABLE_CLASS}>
          <TableHeader className={DATA_TABLE_HEADER_CLASS}>
            <TableRow>
              <TableHead>Endpoint</TableHead>
              <TableHead>Space</TableHead>
              <TableHead className="text-right">Events</TableHead>
              <TableHead className="text-right">State</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {integrations.webhooks.map((webhook) => {
              return (
                <TableRow key={webhook.id}>
                  <TableCell className="text-sm font-medium">{webhook.host}</TableCell>
                  <TableCell className="text-sm text-muted-foreground">
                    {webhook.space ?? "—"}
                  </TableCell>
                  <TableCell className="text-right text-sm tabular-nums">
                    {webhook.events}
                  </TableCell>
                  <TableCell className="text-right">
                    <Enabled on={webhook.is_active} onLabel="Active" offLabel="Paused" />
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </DetailSection>

      <DetailSection
        title="Bio pages"
        empty={integrations.bio_pages.length === 0 && "No bio pages."}
      >
        <Table className={SECTION_TABLE_CLASS}>
          <TableHeader className={DATA_TABLE_HEADER_CLASS}>
            <TableRow>
              <TableHead>Page</TableHead>
              <TableHead>Space</TableHead>
              <TableHead className="text-right">State</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {integrations.bio_pages.map((page) => {
              return (
                <TableRow key={page.id}>
                  <TableCell className="text-sm font-medium">
                    <a
                      href={page.url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="hover:underline"
                    >
                      /u/{page.slug}
                    </a>
                  </TableCell>
                  <TableCell className="text-sm text-muted-foreground">
                    {page.space ?? "—"}
                  </TableCell>
                  <TableCell className="text-right">
                    <Enabled on={page.is_enabled} onLabel="Published" offLabel="Off" />
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </DetailSection>

      <DetailSection
        title="Shared reports"
        description="Public analytics links sent to clients."
        empty={integrations.shared_reports.count === 0 && "No shared reports."}
      >
        <p className="text-sm">
          <span className="font-medium tabular-nums">{integrations.shared_reports.count}</span>{" "}
          {integrations.shared_reports.count === 1 ? "report" : "reports"},{" "}
          <span className="font-medium tabular-nums">{integrations.shared_reports.views}</span>{" "}
          total views
        </p>
      </DetailSection>
    </>
  );
}
