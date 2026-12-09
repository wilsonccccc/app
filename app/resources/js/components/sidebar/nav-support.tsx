import { LifeBuoyIcon } from "lucide-react";
import { SidebarMenuButton, SidebarMenuItem, useSidebar } from "@/components/ui/sidebar";
import { cn } from "@/shared/lib/utils";
import { isSupportChatEnabled, openSupportChat } from "@/support";

/**
 * The way in to the support chat, replacing Crisp's floating launcher.
 *
 * The bubble had no free corner to sit in (see support.ts), so the entry point
 * moved to where people already look for the things that aren't pages: pinned
 * in the footer, reachable from everywhere, in the way of nothing.
 *
 * A plain row, matched to the roadmap link below it: both are ways to reach us
 * rather than places to go, and neither has to shout — they only have to be
 * findable at the moment someone goes looking. A row, not a menu: the pair
 * shares one SidebarMenu in the footer so the gap between them is the nav's
 * own, not the wider one the footer puts between its separate blocks.
 */
export function NavSupport({ layout = "default" }: { layout?: "default" | "panel" }) {
  const { isMobile, setOpenMobile } = useSidebar();

  if (!isSupportChatEnabled()) {
    return null;
  }

  return (
    <SidebarMenuItem>
      <SidebarMenuButton
        tooltip="Help & Support"
        className={cn(
          "cursor-pointer transition-[width,height,padding,color,background-color] duration-150",
          layout === "panel"
            ? "h-8 gap-2 rounded-lg px-2 text-sidebar-foreground/60"
            : "h-9 rounded-xl px-3",
        )}
        onClick={() => {
          // The chatbox renders above everything; on mobile the sidebar is a
          // sheet that would otherwise stay open behind it.
          if (isMobile) {
            setOpenMobile(false);
          }

          void openSupportChat();
        }}
      >
        {/* Match the primary navigation's icon column in each layout. */}
        <span
          className={cn(
            "flex shrink-0 items-center justify-center",
            layout === "panel" ? "size-4" : "size-7",
          )}
        >
          <LifeBuoyIcon />
        </span>
        <span>Help &amp; Support</span>
      </SidebarMenuButton>
    </SidebarMenuItem>
  );
}
