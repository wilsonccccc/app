import { Avatar, AvatarFallback } from "@zilfu/ui/avatar";
import { Button } from "@zilfu/ui/button";
import { ChartColumnIcon } from "lucide-react";
import {
  BackofficePage,
  BackToOrganization,
  SpaceDetailsCard,
  SpaceAccounts,
  useFetchSpaceAnalytics,
  UserStatCard,
} from "@/features/backoffice";
import type { BackofficeSpace } from "@/features/backoffice";
import { BackofficeLayout } from "@/layouts/backoffice-layout";
import type { Account } from "@/shared/types";

interface Props {
  accounts: Account[];
  space: BackofficeSpace;
}

function Space({ space, accounts }: Props) {
  const { fetchAnalytics: onFetchAnalytics } = useFetchSpaceAnalytics(space.id);

  return (
    <BackofficePage
      title="Space"
      actions={
        <Button variant="outline" size="sm" onClick={onFetchAnalytics}>
          <ChartColumnIcon />
          Fetch analytics
        </Button>
      }
    >
      <BackToOrganization organization={space.organization} />

      {/* Which space this is, under the band that says what kind of page it is
          — the header takes a string, and the avatar is half the identity. */}
      <div className="flex items-center gap-3">
        <Avatar className="size-10">
          <AvatarFallback>{space.name.charAt(0)}</AvatarFallback>
        </Avatar>
        <div>
          <h2 className="text-lg font-medium">{space.name}</h2>
          {space.owner && (
            <p className="text-sm text-muted-foreground">
              Owned by {space.owner.name} ({space.owner.email})
            </p>
          )}
        </div>
      </div>

      <div className="grid grid-cols-2 gap-4 sm:grid-cols-5">
        <UserStatCard label="Members" value={space.members_count} />
        <UserStatCard label="Accounts" value={space.accounts_count} />
        <UserStatCard label="Slots" value={space.slots_count} />
        <UserStatCard label="Created posts" value={space.created_posts_count} />
        <UserStatCard label="Imported posts" value={space.imported_posts_count} />
      </div>

      <SpaceDetailsCard space={space} />

      <SpaceAccounts accounts={accounts} />
    </BackofficePage>
  );
}

Space.layout = (page: React.ReactNode) => {
  return <BackofficeLayout title="Space">{page}</BackofficeLayout>;
};

export default Space;
