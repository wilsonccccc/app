import { Link, usePage } from "@inertiajs/react";
import { SettingsIcon } from "lucide-react";
import { SidebarMenuButton, SidebarMenuItem, useSidebar } from "@/components/ui/sidebar";
import { usePermissions } from "@/shared/hooks/use-permissions";
import {
  isSettingsPanelOpen,
  SETTINGS_PANEL_PROPS,
  settingsPanelSectionUrl,
} from "@/shared/lib/settings-panel-url";
import { cn } from "@/shared/lib/utils";

export function NavSettings({ layout = "default" }: { layout?: "default" | "panel" }) {
  const { url } = usePage();
  const { isMobile, setOpenMobile } = useSidebar();
  const { canManageAccounts, canManageSettings } = usePermissions();
  const isOpen = isSettingsPanelOpen(url);

  return (
    <SidebarMenuItem>
      <SidebarMenuButton
        asChild
        isActive={isOpen}
        tooltip="Settings"
        className={cn(
          "transition-[width,height,padding,color,background-color] duration-150",
          layout === "panel"
            ? "h-8 gap-2 rounded-lg px-2 text-sidebar-foreground/60 data-active:text-sidebar-foreground"
            : "h-9 rounded-xl px-3 data-active:shadow-sm",
        )}
      >
        <Link
          href={settingsPanelSectionUrl(
            url,
            canManageAccounts ? "accounts" : canManageSettings ? "posting-times" : "ai-agents",
          )}
          only={SETTINGS_PANEL_PROPS}
          preserveScroll
          preserveState
          data-tour="settings"
          onClick={() => {
            return isMobile && setOpenMobile(false);
          }}
        >
          <span
            className={cn(
              "flex size-7 shrink-0 items-center justify-center rounded-lg transition-colors",
              layout !== "panel" &&
                "group-data-[active=true]/menu-button:bg-sidebar-primary group-data-[active=true]/menu-button:text-sidebar-primary-foreground",
              layout === "panel" && "size-4",
            )}
          >
            <SettingsIcon />
          </span>
          <span>Settings</span>
        </Link>
      </SidebarMenuButton>
    </SidebarMenuItem>
  );
}
