import { Avatar, AvatarFallback } from "@zilfu/ui/avatar";
import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import {
  CreditCardIcon,
  FileTextIcon,
  GiftIcon,
  KeyRoundIcon,
  LayoutDashboardIcon,
  SquirrelIcon,
  TrashIcon,
} from "lucide-react";
import {
  AccountsTable,
  ApiAccessPanel,
  AttentionList,
  BillingPanel,
  DetailSection,
  DetailShell,
  FactList,
  PlanBadge,
  PostsList,
  TabRail,
  UserFlags,
  UserOrganizations,
  UserStatCard,
  useDeleteUser,
  useDetailTab,
  useImpersonateUser,
  userAttention,
  useToggleUserGift,
} from "@/features/backoffice";
import type {
  BackofficeAccountRow,
  BackofficeApiAccess,
  BackofficeBilling,
  BackofficeDeletionImpact,
  BackofficeMembership,
  BackofficeOwnedOrganization,
  BackofficePostTotals,
  BackofficeRecentPost,
  BackofficeUserDetail,
  BackofficeUserFlag,
} from "@/features/backoffice";
import { BackofficeLayout } from "@/layouts/backoffice-layout";
import { formatDate, relativeTime } from "@/shared/lib/dates";

interface Props {
  user: BackofficeUserDetail;
  billing: BackofficeBilling;
  flags: BackofficeUserFlag[];
  stats: BackofficePostTotals & { spaces: number; accounts: number };
  owned_organizations: BackofficeOwnedOrganization[];
  memberships: BackofficeMembership[];
  accounts: BackofficeAccountRow[];
  recent_posts: BackofficeRecentPost[];
  api_access: BackofficeApiAccess;
  deletion_impact: BackofficeDeletionImpact;
}

const TABS = ["overview", "posts", "billing", "api"] as const;

type Tab = (typeof TABS)[number];

function User({
  user,
  billing,
  flags,
  stats,
  owned_organizations,
  memberships,
  accounts,
  recent_posts,
  api_access,
  deletion_impact,
}: Props) {
  const [tab, setTab] = useDetailTab(TABS, "overview");
  const { impersonate } = useImpersonateUser(user.id);
  const { toggle: toggleGift } = useToggleUserGift({ ...user, is_gifted: billing.is_gifted });
  const { remove } = useDeleteUser(user, deletion_impact);

  const attention = userAttention({
    user,
    billing,
    stats,
    accounts,
    memberships,
    ownedOrganizations: owned_organizations.length,
  });

  const alerted = new Set(
    attention.map((item) => {
      return item.tab;
    }),
  );

  const ownsTeam = owned_organizations.some((organization) => {
    return organization.members_count > 0;
  });

  const role = ownsTeam ? "Organization owner" : memberships.length > 0 ? "Member" : "Solo";

  return (
    <DetailShell
      crumbs={[{ href: "/backoffice/users", label: "Users" }]}
      avatar={
        <Avatar className="size-12">
          <AvatarFallback>{user.name.charAt(0)}</AvatarFallback>
        </Avatar>
      }
      title={user.name}
      meta={
        <>
          <span className="truncate">{user.email}</span>
          <PlanBadge plan={billing} />
          <Badge variant="outline" className="font-normal">
            {role}
          </Badge>
          {user.is_admin && (
            <Badge variant="secondary" className="font-normal">
              Admin
            </Badge>
          )}
        </>
      }
      actions={
        <>
          <Button variant="outline" size="sm" onClick={impersonate}>
            <SquirrelIcon />
            Impersonate
          </Button>
          <Button variant="outline" size="sm" onClick={toggleGift}>
            <GiftIcon />
            {billing.is_gifted ? "Revoke gift" : "Gift plan"}
          </Button>
          <Button
            variant="outline"
            size="sm"
            className="text-destructive hover:text-destructive"
            onClick={() => {
              void remove();
            }}
          >
            <TrashIcon />
            Delete
          </Button>
        </>
      }
      tabs={
        <TabRail<Tab>
          label="User sections"
          value={tab}
          onChange={setTab}
          items={[
            {
              value: "overview",
              label: "Overview",
              icon: LayoutDashboardIcon,
              alert: alerted.has("overview"),
            },
            {
              value: "posts",
              label: "Posts",
              icon: FileTextIcon,
              count: stats.created,
              alert: alerted.has("posts"),
            },
            {
              value: "billing",
              label: "Billing",
              icon: CreditCardIcon,
              alert: alerted.has("billing"),
            },
            { value: "api", label: "API", icon: KeyRoundIcon },
          ]}
        />
      }
      aside={
        <FactList
          title="Profile"
          facts={[
            { label: "Joined", value: formatDate(user.created_at) },
            {
              label: "Last activity",
              value: user.last_activity_at ? relativeTime(user.last_activity_at) : "Not recorded",
            },
            {
              label: "Sign-in",
              value: user.auth_method === "google" ? "Google" : "Email and password",
            },
            {
              label: "Email verified",
              value: user.email_verified_at ? formatDate(user.email_verified_at) : "Not verified",
            },
            {
              label: "Onboarded",
              value: user.onboarded_at ? formatDate(user.onboarded_at) : "Not yet",
            },
            { label: "User ID", value: <span className="tabular-nums">{user.id}</span> },
          ]}
        />
      }
    >
      {tab === "overview" && (
        <>
          <AttentionList
            items={attention}
            onOpen={(next) => {
              return setTab(next as Tab);
            }}
          />

          <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <UserStatCard label="Published, last 30 days" value={stats.published_last_30_days} />
            <UserStatCard
              label="Failed, last 30 days"
              value={stats.failed_last_30_days}
              tone={stats.failed_last_30_days > 0 ? "destructive" : "default"}
            />
            <UserStatCard label="Scheduled" value={stats.scheduled} />
            <UserStatCard
              label="Last published"
              value={stats.last_published_at ? relativeTime(stats.last_published_at) : "Never"}
            />
          </div>

          <UserOrganizations owned={owned_organizations} memberships={memberships} />

          {(accounts.length > 0 || owned_organizations.length > 0) && (
            <DetailSection
              title="Social accounts"
              description="Accounts in spaces this user owns."
              empty={accounts.length === 0 && "Owns no social accounts."}
            >
              <AccountsTable accounts={accounts} />
            </DetailSection>
          )}

          <UserFlags userId={user.id} flags={flags} />
        </>
      )}

      {tab === "posts" && (
        <>
          <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
            <UserStatCard label="Created" value={stats.created} />
            <UserStatCard label="Imported" value={stats.imported} />
            <UserStatCard label="Scheduled" value={stats.scheduled} />
            <UserStatCard
              label="Failed, last 30 days"
              value={stats.failed_last_30_days}
              tone={stats.failed_last_30_days > 0 ? "destructive" : "default"}
            />
          </div>

          <DetailSection
            title="Recent posts"
            description="The 20 most recently changed posts this user wrote, in any organization. Imported posts are left out."
            empty={recent_posts.length === 0 && "Has written no posts."}
          >
            <PostsList posts={recent_posts} />
          </DetailSection>
        </>
      )}

      {tab === "billing" && (
        <>
          {owned_organizations.length === 0 && (
            <p className="text-sm text-muted-foreground">
              Owns no organization: members work under the owner&apos;s plan and never pay.
            </p>
          )}
          <BillingPanel billing={billing} />
        </>
      )}

      {tab === "api" && <ApiAccessPanel access={api_access} />}
    </DetailShell>
  );
}

User.layout = (page: React.ReactNode) => {
  return <BackofficeLayout title="User">{page}</BackofficeLayout>;
};

export default User;
