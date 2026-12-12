import { Link, router, usePage } from "@inertiajs/react";
import { Avatar, AvatarFallback } from "@zilfu/ui/avatar";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@zilfu/ui/dropdown-menu";
import {
  Building2,
  ChevronsUpDown,
  Compass,
  Cookie,
  CreditCard,
  LogOut,
  Monitor,
  Moon,
  ShieldIcon,
  Sun,
  Users,
  type LucideIcon,
} from "lucide-react";
import {
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from "@/components/ui/sidebar";
import { useAppearance } from "@/shared/hooks/use-appearance";
import type { Appearance } from "@/shared/hooks/use-appearance";
import { useInitials } from "@/shared/hooks/use-initials";
import { usePermissions } from "@/shared/hooks/use-permissions";
import { useProductTour } from "@/shared/hooks/use-product-tour";
import { useSession } from "@/shared/hooks/use-session";
import { cn } from "@/shared/lib/utils";
import { asksForConsent, telemetry } from "@/telemetry";

const THEMES: { value: Appearance; label: string; icon: LucideIcon }[] = [
  { value: "light", label: "Light", icon: Sun },
  { value: "dark", label: "Dark", icon: Moon },
  { value: "system", label: "System", icon: Monitor },
];

export function NavUser() {
  const { isMobile } = useSidebar();
  const { user } = useSession();
  const { isOwner, canManageTeam } = usePermissions();
  const { billing_enabled } = usePage().props;
  const initials = useInitials(user?.name ?? "");
  const [appearance, setAppearance] = useAppearance();
  const { start: startTour } = useProductTour();

  if (!user) {
    return null;
  }

  const eyebrow =
    "px-2 pt-2 pb-1 text-[10px] font-medium tracking-[0.12em] text-muted-foreground uppercase";

  return (
    <SidebarMenu>
      <SidebarMenuItem>
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            {/* A flat row like the workspace switcher at the top, so the
                sidebar opens and closes on the same shape. */}
            <SidebarMenuButton
              size="lg"
              className="h-12 cursor-pointer gap-2.5 rounded-lg px-1.5 transition-[width,height,padding,color,background-color] duration-150 data-[state=open]:bg-sidebar-accent"
            >
              {/* No rounded-lg: Avatar's ring is a hardcoded `after:rounded-full`,
                  so overriding the root radius leaves a square in a circle. */}
              <Avatar>
                <AvatarFallback>{initials}</AvatarFallback>
              </Avatar>
              <div className="grid flex-1 text-left leading-tight">
                <span className="truncate text-sm font-semibold">{user.name}</span>
                <span className="truncate text-xs text-muted-foreground">{user.email}</span>
              </div>
              <ChevronsUpDown className="ml-auto size-3.5! text-muted-foreground" />
            </SidebarMenuButton>
          </DropdownMenuTrigger>
          <DropdownMenuContent
            className="w-(--radix-dropdown-menu-trigger-width) min-w-64 rounded-xl p-1.5"
            side={isMobile ? "bottom" : "right"}
            align="end"
            sideOffset={4}
          >
            <DropdownMenuLabel className="p-0 font-normal">
              <div className="flex items-center gap-2.5 px-2 pt-1.5 pb-2 text-left">
                <Avatar>
                  <AvatarFallback>{initials}</AvatarFallback>
                </Avatar>
                <div className="grid flex-1 leading-tight">
                  <span className="truncate text-sm font-semibold text-foreground">
                    {user.name}
                  </span>
                  <span className="truncate text-xs text-muted-foreground">{user.email}</span>
                </div>
              </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            {/**
             * Theme inline rather than behind a submenu: three choices fit on
             * one row, and seeing which is on is the point. Menu items, not
             * plain buttons, so arrow keys reach them like every other row;
             * `preventDefault` keeps the menu open to compare.
             */}
            <div className="flex items-center justify-between gap-2 px-2 py-1.5">
              <span className="text-sm text-muted-foreground">Theme</span>
              <div
                role="group"
                aria-label="Theme"
                className="flex items-center gap-0.5 rounded-lg border bg-muted/30 p-0.5"
              >
                {THEMES.map((theme) => {
                  return (
                    <DropdownMenuItem
                      key={theme.value}
                      role="menuitemradio"
                      aria-checked={appearance === theme.value}
                      aria-label={theme.label}
                      title={theme.label}
                      onSelect={(event) => {
                        event.preventDefault();
                        setAppearance(theme.value);
                      }}
                      className={cn(
                        "size-7 justify-center rounded-md p-0",
                        appearance === theme.value
                          ? "bg-background text-foreground shadow-xs"
                          : "text-muted-foreground",
                      )}
                    >
                      <theme.icon className="size-3.5" />
                    </DropdownMenuItem>
                  );
                })}
              </div>
            </div>
            {(isOwner || canManageTeam) && (
              <>
                <DropdownMenuSeparator />
                {/* Workspace settings used to sit here, above Team, where it read
                    as one of the account's own preferences. It lives on the space
                    itself now — the gear on each row of the space switcher. */}
                <DropdownMenuLabel className={eyebrow}>Organization</DropdownMenuLabel>
                {canManageTeam && (
                  <DropdownMenuItem asChild>
                    <Link href="/settings/organization/team">
                      <Users />
                      Team
                    </Link>
                  </DropdownMenuItem>
                )}
                {isOwner && (
                  <DropdownMenuItem asChild>
                    <Link href="/settings/organization">
                      <Building2 />
                      Settings
                    </Link>
                  </DropdownMenuItem>
                )}
                {isOwner && billing_enabled && (
                  <DropdownMenuItem asChild>
                    <Link href="/settings/subscription">
                      <CreditCard />
                      Plan &amp; billing
                    </Link>
                  </DropdownMenuItem>
                )}
              </>
            )}
            {/* A group of its own: those are this account's settings, this is
                the whole product's. Gated on administrators. */}
            {user.is_admin && (
              <>
                <DropdownMenuSeparator />
                <DropdownMenuLabel className={eyebrow}>Admin</DropdownMenuLabel>
                <DropdownMenuItem asChild>
                  <Link href="/backoffice">
                    <ShieldIcon />
                    Backoffice
                  </Link>
                </DropdownMenuItem>
              </>
            )}
            {/* Feedback & Roadmap is gone from here: the sidebar footer already
                carries it, one row above this menu's trigger. */}
            <DropdownMenuSeparator />
            {/* The tour points at the desktop sidebar, which a phone does not show. */}
            {!isMobile && (
              <DropdownMenuItem
                className="text-muted-foreground"
                onClick={() => {
                  return startTour();
                }}
              >
                <Compass />
                Take the tour
              </DropdownMenuItem>
            )}
            {asksForConsent && (
              <DropdownMenuItem
                className="text-muted-foreground"
                onClick={() => {
                  return telemetry.openSettings();
                }}
              >
                <Cookie />
                Cookie settings
              </DropdownMenuItem>
            )}
            <DropdownMenuItem
              className="text-muted-foreground focus:bg-destructive/10 focus:text-destructive focus:**:text-destructive"
              onClick={() => {
                return router.post("/signout");
              }}
            >
              <LogOut />
              Log out
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      </SidebarMenuItem>
    </SidebarMenu>
  );
}
