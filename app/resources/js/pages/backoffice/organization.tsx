import { Link } from "@inertiajs/react";
import { Avatar, AvatarFallback, AvatarImage } from "@zilfu/ui/avatar";
import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import {
  CreditCardIcon,
  FileTextIcon,
  LayoutDashboardIcon,
  PlugIcon,
  SquirrelIcon,
  UserIcon,
} from "lucide-react";
import {
  AccountsTable,
  ApiAccessPanel,
  AttentionList,
  BillingPanel,
  DetailSection,
  DetailShell,
  FactList,
  IntegrationsPanel,
  MediaStorageCard,
  organizationAttention,
  OrganizationMembers,
  OrganizationSpaces,
  PostActivity,
  PostsList,
  TabRail,
  UserStatCard,
  useDetailTab,
  useImpersonateUser,
} from "@/features/backoffice";
import type {
  BackofficeAccountRow,
  BackofficeApiAccess,
  BackofficeBilling,
  BackofficeIntegrations,
  BackofficeInvitation,
  BackofficeMediaStorage,
  BackofficeOrganizationDetail,
  BackofficeOrganizationMember,
  BackofficeOrganizationSpace,
  BackofficeOrganizationStats,
  BackofficeRecentPost,
  PostActivityProps,
} from "@/features/backoffice";
import { BackofficeLayout } from "@/layouts/backoffice-layout";
import { formatDate, relativeTime } from "@/shared/lib/dates";

interface Props extends PostActivityProps {
  /**
   * Not `organization`: the shell shares a prop of that name — the organization
   * the viewer's own space belongs to, which the sidebar switcher renders — and
   * a page prop of the same name shadows it for the whole page.
   */
  viewed_organization: BackofficeOrganizationDetail;
  billing: BackofficeBilling;
  stats: BackofficeOrganizationStats;
  spaces: BackofficeOrganizationSpace[];
  accounts: BackofficeAccountRow[];
  members: BackofficeOrganizationMember[];
  invitations: BackofficeInvitation[];
  failed_posts: BackofficeRecentPost[];
  api_access: BackofficeApiAccess;
  integrations: BackofficeIntegrations;
  media_storage: BackofficeMediaStorage;
}

const TABS = ["overview", "posts", "billing", "integrations"] as const;

type Tab = (typeof TABS)[number];

function Organization({
  viewed_organization: organization,
  billing,
  stats,
  spaces,
  accounts,
  members,
  invitations,
  failed_posts,
  api_access,
  integrations,
  media_storage,
  ...postActivity
}: Props) {
  const [tab, setTab] = useDetailTab(TABS, "overview");
  const { impersonate } = useImpersonateUser(organization.owner.id);
  const attention = organizationAttention({ billing, stats, accounts, members, invitations });

  const alerted = new Set(
    attention.map((item) => {
      return item.tab;
    }),
  );

  return (
    <DetailShell
      crumbs={[
        { href: "/backoffice/users", label: "Users" },
        { href: `/backoffice/users/${organization.owner.id}`, label: organization.owner.name },
      ]}
      avatar={
        <Avatar className="size-12 rounded-lg">
          {organization.logo_url && (
            <AvatarImage src={organization.logo_url} alt={organization.name} />
          )}
          <AvatarFallback className="rounded-lg">{organization.name.charAt(0)}</AvatarFallback>
        </Avatar>
      }
      title={organization.name}
      meta={
        <>
          <span>
            Owned by{" "}
            <Link
              href={`/backoffice/users/${organization.owner.id}`}
              className="text-foreground hover:underline"
            >
              {organization.owner.name}
            </Link>
          </span>
          <Badge variant={billing.is_gifted ? "secondary" : "outline"} className="font-normal">
            {billing.is_gifted ? "Gifted" : billing.plan_label}
          </Badge>
          <Badge variant="outline" className="font-normal">
            {stats.members} {stats.members === 1 ? "member" : "members"}
          </Badge>
        </>
      }
      actions={
        <>
          <Button variant="outline" size="sm" asChild>
            <Link href={`/backoffice/users/${organization.owner.id}`}>
              <UserIcon />
              Owner
            </Link>
          </Button>
          <Button variant="outline" size="sm" onClick={impersonate}>
            <SquirrelIcon />
            Impersonate owner
          </Button>
        </>
      }
      tabs={
        <TabRail<Tab>
          label="Organization sections"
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
            { value: "integrations", label: "Integrations", icon: PlugIcon },
          ]}
        />
      }
      aside={
        <FactList
          title="Organization"
          facts={[
            {
              label: "Owner",
              value: (
                <Link
                  href={`/backoffice/users/${organization.owner.id}`}
                  className="hover:underline"
                >
                  {organization.owner.name}
                </Link>
              ),
            },
            { label: "Owner email", value: organization.owner.email },
            {
              label: "Owner last active",
              value: organization.owner.last_activity_at
                ? relativeTime(organization.owner.last_activity_at)
                : "Not recorded",
            },
            { label: "Timezone", value: organization.timezone },
            { label: "Created", value: formatDate(organization.created_at) },
            {
              label: "Size",
              value: `${stats.spaces} ${stats.spaces === 1 ? "space" : "spaces"}, ${accounts.length} ${accounts.length === 1 ? "account" : "accounts"}`,
            },
            {
              label: "Organization ID",
              value: <span className="tabular-nums">{organization.id}</span>,
            },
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

          <OrganizationSpaces spaces={spaces} />

          <DetailSection
            title="Social accounts"
            description="Every account across the spaces. Disconnected and parked accounts still hold a plan slot."
            empty={accounts.length === 0 && "No social accounts connected."}
          >
            <AccountsTable accounts={accounts} />
          </DetailSection>

          <OrganizationMembers members={members} invitations={invitations} />
        </>
      )}

      {tab === "posts" && (
        <>
          <DetailSection
            title="Recent failures"
            description="The 10 most recent posts that failed to publish, with the platform's error."
            empty={failed_posts.length === 0 && "No failed posts."}
          >
            <PostsList posts={failed_posts} showAuthor />
          </DetailSection>

          <DetailSection
            title="Post activity"
            description="Posts across this organization's spaces."
          >
            <PostActivity
              {...postActivity}
              url={`/backoffice/organizations/${organization.id}?tab=posts`}
              showTable={false}
            />
          </DetailSection>
        </>
      )}

      {tab === "billing" && <BillingPanel billing={billing} />}

      {tab === "integrations" && (
        <>
          <ApiAccessPanel access={api_access} showUser />
          <IntegrationsPanel integrations={integrations} />
          <MediaStorageCard storage={media_storage} />
        </>
      )}
    </DetailShell>
  );
}

Organization.layout = (page: React.ReactNode) => {
  return <BackofficeLayout title="Organization">{page}</BackofficeLayout>;
};

export default Organization;
