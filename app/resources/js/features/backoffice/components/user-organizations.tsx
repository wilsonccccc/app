import { Link } from "@inertiajs/react";
import { Badge } from "@zilfu/ui/badge";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { DATA_TABLE_HEADER_CLASS } from "@/components/data-table";
import { formatDate } from "@/shared/lib/dates";
import type { BackofficeMembership, BackofficeOwnedOrganization } from "../types";
import { DetailSection, SECTION_TABLE_CLASS } from "./detail-section";

/** Every organization a user reaches: one row each, owned or joined. */
export function UserOrganizations({
  owned,
  memberships,
}: {
  owned: BackofficeOwnedOrganization[];
  memberships: BackofficeMembership[];
}) {
  return (
    <DetailSection
      title="Organizations"
      description="Membership covers every space in the organization."
      empty={
        owned.length === 0 &&
        memberships.length === 0 &&
        "Owns no organization and belongs to none."
      }
    >
      <Table className={SECTION_TABLE_CLASS}>
        <TableHeader className={DATA_TABLE_HEADER_CLASS}>
          <TableRow>
            <TableHead>Organization</TableHead>
            <TableHead>Role</TableHead>
            <TableHead>Owner</TableHead>
            <TableHead>Since</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {owned.map((organization) => {
            return (
              <TableRow key={`owned-${organization.id}`}>
                <TableCell>
                  <Link
                    href={`/backoffice/organizations/${organization.id}`}
                    className="text-sm font-medium hover:underline"
                  >
                    {organization.name}
                  </Link>
                  <p className="text-xs text-muted-foreground">
                    {organization.spaces_count}{" "}
                    {organization.spaces_count === 1 ? "space" : "spaces"} ·{" "}
                    {organization.members_count}{" "}
                    {organization.members_count === 1 ? "member" : "members"}
                  </p>
                </TableCell>
                <TableCell>
                  <Badge variant="secondary" className="font-normal">
                    Owner
                  </Badge>
                </TableCell>
                <TableCell className="text-sm text-muted-foreground">This user</TableCell>
                <TableCell className="text-sm text-muted-foreground">
                  {formatDate(organization.created_at)}
                </TableCell>
              </TableRow>
            );
          })}
          {memberships.map((membership) => {
            return (
              <TableRow key={`member-${membership.organization.id}`}>
                <TableCell>
                  <Link
                    href={`/backoffice/organizations/${membership.organization.id}`}
                    className="text-sm font-medium hover:underline"
                  >
                    {membership.organization.name}
                  </Link>
                </TableCell>
                <TableCell>
                  <div className="flex flex-wrap gap-1">
                    <Badge variant="outline" className="font-normal">
                      {membership.role}
                    </Badge>
                    {membership.suspended_at && (
                      <Badge
                        variant="destructive"
                        className="font-normal"
                        title="Suspended by the owner's plan"
                      >
                        Suspended
                      </Badge>
                    )}
                  </div>
                </TableCell>
                <TableCell className="text-sm">
                  {membership.owner ? (
                    <Link
                      href={`/backoffice/users/${membership.owner.id}`}
                      className="hover:underline"
                    >
                      {membership.owner.name}
                    </Link>
                  ) : (
                    "—"
                  )}
                </TableCell>
                <TableCell className="text-sm text-muted-foreground">
                  {formatDate(membership.joined_at)}
                </TableCell>
              </TableRow>
            );
          })}
        </TableBody>
      </Table>
    </DetailSection>
  );
}
