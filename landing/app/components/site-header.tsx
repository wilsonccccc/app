import { Button } from "@zilfu/ui/button";
import { cn } from "@zilfu/ui/utils";
import {
  CalendarDays,
  ChartNoAxesColumn,
  ChevronDown,
  ChevronRight,
  CircleCheck,
  Code,
  Inbox,
  LayoutGrid,
  Link as LinkIcon,
  Menu,
  MessageSquare,
  Send,
  Sparkles,
  Users,
} from "lucide-react";
import {
  FaFacebookF,
  FaGithub,
  FaInstagram,
  FaLinkedinIn,
  FaPinterestP,
  FaThreads,
  FaTiktok,
  FaXTwitter,
} from "react-icons/fa6";
import { Link, NavLink } from "react-router";
import { appUrl } from "~/data/docs";
import { repositoryUrl } from "~/lib/meta";

const features = [
  {
    title: "Scheduling",
    path: "/features/scheduling",
    icon: CalendarDays,
  },
  {
    title: "Analytics",
    path: "/features/analytics",
    icon: ChartNoAxesColumn,
  },
  {
    title: "Approvals",
    path: "/features/approvals",
    icon: CircleCheck,
  },
  {
    title: "Link in bio",
    path: "/features/link-in-bio",
    icon: LinkIcon,
  },
  {
    title: "First comment",
    path: "/features/first-comment",
    icon: MessageSquare,
  },
  {
    title: "Social inbox",
    path: "/features/inbox",
    icon: Inbox,
  },
  {
    title: "Client links",
    path: "/features/client-links",
    icon: Send,
  },
  {
    title: "Team & roles",
    path: "/features/team",
    icon: Users,
  },
  {
    title: "Multiple accounts",
    path: "/features/multiple-accounts",
    icon: LayoutGrid,
  },
  {
    title: "AI assistant",
    path: "/features/ai-assistant",
    icon: Sparkles,
  },
  {
    title: "Developer API",
    path: "/features/api",
    icon: Code,
  },
];

const channels = [
  { title: "Instagram", path: "/channels/instagram", icon: FaInstagram },
  { title: "TikTok", path: "/channels/tiktok", icon: FaTiktok },
  { title: "LinkedIn", path: "/channels/linkedin", icon: FaLinkedinIn },
  { title: "Facebook", path: "/channels/facebook", icon: FaFacebookF },
  { title: "Pinterest", path: "/channels/pinterest", icon: FaPinterestP },
  { title: "Threads", path: "/channels/threads", icon: FaThreads },
  { title: "X", path: "/channels/x", icon: FaXTwitter },
];

function closeMenu(event: React.MouseEvent<HTMLElement>) {
  event.currentTarget.closest("details")?.removeAttribute("open");
}

function SiteLink({
  path,
  className,
  children,
}: {
  path: string;
  className?: string;
  children: React.ReactNode;
}) {
  return (
    <Link to={path} onClick={closeMenu} className={className}>
      {children}
    </Link>
  );
}

function FeatureLink({ feature }: { feature: (typeof features)[number] }) {
  const Icon = feature.icon;

  return (
    <SiteLink
      path={feature.path}
      className="flex items-center gap-3 rounded-lg px-3 py-1.5 text-sm text-muted-foreground transition-colors hover:bg-muted/50 hover:text-foreground"
    >
      <Icon className="size-3.5" aria-hidden />
      {feature.title}
    </SiteLink>
  );
}

function ChannelLink({ channel }: { channel: (typeof channels)[number] }) {
  const Icon = channel.icon;

  return (
    <SiteLink
      path={channel.path}
      className="flex items-center gap-3 rounded-lg px-3 py-1.5 text-sm text-muted-foreground transition-colors hover:bg-muted/50 hover:text-foreground"
    >
      <Icon className="size-3.5" aria-hidden />
      {channel.title}
    </SiteLink>
  );
}

const navLink =
  "flex h-8 items-center rounded-md px-3 text-muted-foreground transition-colors hover:text-foreground aria-[current=page]:text-foreground";

export function SiteHeader() {
  return (
    <header className="sticky top-0 z-50 border-b bg-background/75 backdrop-blur-lg">
      <div className="mx-auto flex h-16 w-full max-w-7xl items-center gap-4 px-4 sm:px-6 lg:px-8">
        <Link className="mr-3 shrink-0 text-lg font-semibold tracking-tight text-foreground" to="/">
          Zilfu
        </Link>

        <nav className="hidden items-center text-sm md:flex" aria-label="Main navigation">
          {/* Opens on hover and on keyboard focus; touch screens get the
              mobile menu instead. The `pt-3` is the bridge the pointer crosses
              between trigger and panel without the panel closing. */}
          <div className="group relative">
            <button
              type="button"
              className="flex h-8 items-center gap-1 rounded-md px-3 text-muted-foreground transition-colors group-focus-within:text-foreground group-hover:text-foreground"
              aria-haspopup="true"
            >
              Platform
              <ChevronDown
                className="size-3.5 transition-transform group-focus-within:rotate-180 group-hover:rotate-180 motion-reduce:transition-none"
                aria-hidden
              />
            </button>
            <div className="invisible absolute top-full -left-3 pt-3 opacity-0 transition-[opacity,visibility] group-focus-within:visible group-focus-within:opacity-100 group-hover:visible group-hover:opacity-100">
              <div className="grid w-136 grid-cols-[1fr_11rem] overflow-hidden rounded-2xl border bg-background shadow-2xl shadow-black/40">
                <div className="flex flex-col p-3">
                  <p className="px-3 pt-2.5 pb-2 text-xs text-muted-foreground">Features</p>
                  <div className="grid grid-cols-2">
                    {features.map((feature) => {
                      return <FeatureLink key={feature.path} feature={feature} />;
                    })}
                  </div>
                  <a
                    href="/pricing"
                    className="mx-3 mt-auto flex items-center justify-between pt-3 pb-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
                  >
                    <span className="font-medium text-foreground">Plans for every team.</span>
                    <span className="flex items-center gap-1">
                      See pricing
                      <ChevronRight className="size-4" aria-hidden />
                    </span>
                  </a>
                </div>
                <div className="border-l bg-muted/15 p-3">
                  <p className="px-3 pt-2.5 pb-2 text-xs text-muted-foreground">Channels</p>
                  {channels.map((channel) => {
                    return <ChannelLink key={channel.path} channel={channel} />;
                  })}
                </div>
              </div>
            </div>
          </div>
          <NavLink to="/agents" className={navLink}>
            AI Agents CLI
          </NavLink>
          <a href="/pricing" className={navLink}>
            Pricing
          </a>
          <NavLink to="/docs" className={navLink}>
            Docs
          </NavLink>
        </nav>

        <div className="ml-auto flex items-center gap-2">
          <a
            href={repositoryUrl}
            target="_blank"
            rel="noopener"
            title="Zilfu on GitHub"
            className="hidden size-9 place-items-center rounded-full text-muted-foreground transition-colors hover:text-foreground sm:grid"
          >
            <FaGithub className="size-4.5" aria-hidden />
            <span className="sr-only">Zilfu on GitHub</span>
          </a>
          <a
            href={appUrl("/signin")}
            className="hidden h-9 items-center px-3 text-sm text-muted-foreground transition-colors hover:text-foreground sm:flex"
          >
            Sign in
          </a>
          <Button asChild variant="white">
            <a href={appUrl("/signup")}>Get started</a>
          </Button>

          {/* `absolute` against the sticky header, not `fixed`: the header's
              backdrop blur makes it the containing block for fixed children. */}
          <details className="group md:hidden">
            <summary
              className="grid size-9 cursor-pointer list-none place-items-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground [&::-webkit-details-marker]:hidden"
              aria-label="Menu"
            >
              <Menu className="size-4" aria-hidden />
            </summary>
            <nav
              className="absolute inset-x-0 top-full h-[calc(100svh-4rem)] overflow-y-auto border-t bg-background px-2 py-4"
              aria-label="Mobile navigation"
            >
              <p className="px-3 pb-2 text-xs text-muted-foreground">Features</p>
              <div className="grid grid-cols-2 gap-0.5">
                {features.map((feature) => {
                  return <FeatureLink key={feature.path} feature={feature} />;
                })}
              </div>
              <p className="mt-6 px-3 pb-2 text-xs text-muted-foreground">Channels</p>
              <div className="grid grid-cols-2 gap-0.5">
                {channels.map((channel) => {
                  return <ChannelLink key={channel.path} channel={channel} />;
                })}
              </div>
              <div className="mt-6 grid gap-0.5 border-t px-1 pt-4 text-lg font-medium">
                <NavLink
                  to="/agents"
                  onClick={closeMenu}
                  className="rounded-lg px-2 py-2 hover:bg-muted/50"
                >
                  AI Agents CLI
                </NavLink>
                <a href="/pricing" className="rounded-lg px-2 py-2 hover:bg-muted/50">
                  Pricing
                </a>
                <NavLink
                  to="/docs"
                  onClick={closeMenu}
                  className="rounded-lg px-2 py-2 hover:bg-muted/50"
                >
                  Docs
                </NavLink>
                <a
                  href={repositoryUrl}
                  target="_blank"
                  rel="noopener"
                  className="flex items-center gap-2 rounded-lg px-2 py-2 hover:bg-muted/50"
                >
                  GitHub
                  <FaGithub className="size-4 text-muted-foreground" aria-hidden />
                </a>
                <a
                  href={appUrl("/signin")}
                  className={cn("rounded-lg px-2 py-2 text-muted-foreground hover:bg-muted/50")}
                >
                  Sign in
                </a>
              </div>
            </nav>
          </details>
        </div>
      </div>
    </header>
  );
}
