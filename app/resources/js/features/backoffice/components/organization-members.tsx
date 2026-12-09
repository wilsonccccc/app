import { Link } from "@inertiajs/react";
import { Badge } from "@zilfu/ui/badge";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { DATA_TABLE_HEADER_CLASS } from "@/components/data-table";
import { formatDate, relativeTime } from "@/shared/lib/dates";
import type { BackofficeInvitation, BackofficeOrganizationMember } from "../types";
import { DetailSection, SECTION_TABLE_CLASS } from "./detail-section";

/** The owner and members, then invitations nobody has accepted yet. */
export function OrganizationMembers({
  members,
  invitations,
}: {
  members: BackofficeOrganizationMember[];
  invitations: BackofficeInvitation[];
}) {
  return (
    <>
      <DetailSection title="Members">
        <Table className={SECTION_TABLE_CLASS}>
          <TableHeader className={DATA_TABLE_HEADER_CLASS}>
            <TableRow>
              <TableHead>Member</TableHead>
              <TableHead>Role</TableHead>
              <TableHead className="text-right">Posts</TableHead>
              <TableHead>Last activity</TableHead>
              <TableHead>Joined</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {members.map((member) => {
              return (
                <TableRow key={member.id}>
                  <TableCell>
                    <div className="flex min-w-0 flex-col">
                      <Link
                        href={`/backoffice/users/${member.id}`}
                        className="truncate text-sm font-medium hover:underline"
                      >
                        {member.name}
                      </Link>
                      <span className="truncate text-xs text-muted-foreground">{member.email}</span>
                    </div>
                  </TableCell>
                  <TableCell>
                    <div className="flex flex-wrap gap-1">
                      <Badge variant="outline" className="font-normal">
                        {member.role}
                      </Badge>
                      {member.suspended_at && (
                        <Badge
                          variant="destructive"
                          className="font-normal"
                          title="Suspended by a plan downgrade"
                        >
                          Suspended
                        </Badge>
                      )}
                    </div>
                  </TableCell>
                  <TableCell className="text-right text-sm text-muted-foreground tabular-nums">
                    {member.created_posts_count}
                  </TableCell>
                  <TableCell className="text-sm text-muted-foreground">
                    {member.last_activity_at
                      ? relativeTime(member.last_activity_at)
                      : "Not recorded"}
                  </TableCell>
                  <TableCell className="text-sm text-muted-foreground">
                    {formatDate(member.joined_at)}
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </DetailSection>

      {invitations.length > 0 && (
        <DetailSection title="Pending invitations">
          <Table className={SECTION_TABLE_CLASS}>
            <TableHeader className={DATA_TABLE_HEADER_CLASS}>
              <TableRow>
                <TableHead>Email</TableHead>
                <TableHead>Invited by</TableHead>
                <TableHead>Sent</TableHead>
                <TableHead>Expires</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {invitations.map((invitation) => {
                return (
                  <TableRow key={invitation.id}>
                    <TableCell className="text-sm font-medium">{invitation.email}</TableCell>
                    <TableCell className="text-sm text-muted-foreground">
                      {invitation.invited_by ?? "—"}
                    </TableCell>
                    <TableCell className="text-sm text-muted-foreground">
                      {formatDate(invitation.created_at)}
                    </TableCell>
                    <TableCell className="text-sm">
                      {invitation.expired ? (
                        <Badge variant="destructive" className="font-normal">
                          Expired
                        </Badge>
                      ) : (
                        <span className="text-muted-foreground">
                          {formatDate(invitation.expires_at)}
                        </span>
                      )}
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </DetailSection>
      )}
    </>
  );
}
