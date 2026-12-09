import { Link } from "@inertiajs/react";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { DATA_TABLE_HEADER_CLASS } from "@/components/data-table";
import { formatDate, relativeTime } from "@/shared/lib/dates";
import type { BackofficeApiAccess } from "../types";
import { DetailSection, SECTION_TABLE_CLASS } from "./detail-section";

function Person({ user }: { user: { id: number; name: string | null } }) {
  return (
    <Link href={`/backoffice/users/${user.id}`} className="hover:underline">
      {user.name ?? `User #${user.id}`}
    </Link>
  );
}

/**
 * API keys and MCP/OAuth connections. Every user is issued a primary key at
 * signup, so a key existing means nothing; its last use is the signal.
 */
export function ApiAccessPanel({
  access,
  showUser = false,
}: {
  access: BackofficeApiAccess;
  showUser?: boolean;
}) {
  const used = access.keys.filter((key) => {
    return key.last_used_at !== null;
  }).length;

  return (
    <>
      <DetailSection
        title="API keys"
        description={`${used} of ${access.keys.length} ever used. Every account gets a primary key at signup.`}
        empty={access.keys.length === 0 && "No API keys."}
      >
        <Table className={SECTION_TABLE_CLASS}>
          <TableHeader className={DATA_TABLE_HEADER_CLASS}>
            <TableRow>
              <TableHead>Name</TableHead>
              {showUser && <TableHead>User</TableHead>}
              <TableHead>Last used</TableHead>
              <TableHead>Created</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {access.keys.map((key) => {
              return (
                <TableRow key={key.id}>
                  <TableCell className="text-sm font-medium">{key.name}</TableCell>
                  {showUser && (
                    <TableCell className="text-sm">
                      <Person user={key.user} />
                    </TableCell>
                  )}
                  <TableCell className="text-sm text-muted-foreground">
                    {key.last_used_at ? relativeTime(key.last_used_at) : "Never"}
                  </TableCell>
                  <TableCell className="text-sm text-muted-foreground">
                    {formatDate(key.created_at)}
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </DetailSection>

      <DetailSection
        title="MCP and OAuth apps"
        description="Clients holding a live token, by when they were last issued one."
        empty={access.connections.length === 0 && "No connected apps."}
      >
        <Table className={SECTION_TABLE_CLASS}>
          <TableHeader className={DATA_TABLE_HEADER_CLASS}>
            <TableRow>
              <TableHead>App</TableHead>
              {showUser && <TableHead>User</TableHead>}
              <TableHead>Last token issued</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {access.connections.map((connection) => {
              return (
                <TableRow key={`${connection.client}-${connection.user.id}`}>
                  <TableCell className="text-sm font-medium">{connection.client}</TableCell>
                  {showUser && (
                    <TableCell className="text-sm">
                      <Person user={connection.user} />
                    </TableCell>
                  )}
                  <TableCell className="text-sm text-muted-foreground">
                    {connection.last_issued_at ? relativeTime(connection.last_issued_at) : "—"}
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </DetailSection>
    </>
  );
}
