import { Link, router, usePage } from "@inertiajs/react";
import { buttonVariants } from "@zilfu/ui/button";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@zilfu/ui/sheet";
import { AtSignIcon, BotIcon, ClockIcon, CodeIcon, WebhookIcon } from "lucide-react";
import type { LucideIcon } from "lucide-react";
import type { ReactNode } from "react";
import { usePermissions } from "@/shared/hooks/use-permissions";
import {
  closeSettingsPanelUrl,
  isSettingsPanelOpen,
  SETTINGS_PANEL_PROPS,
  settingsPanelSection,
  settingsPanelSectionUrl,
} from "@/shared/lib/settings-panel-url";
import type { SettingsSectionId } from "@/shared/lib/settings-panel-url";
import { cn } from "@/shared/lib/utils";

interface SettingsSection {
  id: SettingsSectionId;
  label: string;
  description: string;
  icon: LucideIcon;
}

const SETTINGS_GROUPS: Array<{ label: string; sections: SettingsSection[] }> = [
  {
    label: "General",
    sections: [
      {
        id: "accounts",
        icon: AtSignIcon,
        label: "Accounts",
        description: "Connect social accounts and repair the connections that break.",
      },
      {
        id: "posting-times",
        icon: ClockIcon,
        label: "Posting times",
        description: "Recurring weekly times your queue publishes into.",
      },
    ],
  },
  {
    label: "Developer",
    sections: [
      {
        id: "ai-agents",
        icon: BotIcon,
        label: "AI agents",
        description: "Connect MCP clients and the command line to your Zilfu workspace.",
      },
      {
        id: "api",
        icon: CodeIcon,
        label: "REST APIs",
        description: "Build on the REST API with your key, the SDK, and the reference.",
      },
      {
        id: "webhooks",
        icon: WebhookIcon,
        label: "Webhooks",
        description: "Send workspace events to your own applications and automations.",
      },
    ],
  },
];

type SectionContentId = SettingsSectionId;

export function SettingsSheet({
  sectionContent = {},
}: {
  sectionContent?: Partial<Record<SectionContentId, ReactNode>>;
}) {
  const { url } = usePage();
  const { canManageAccounts, canManageSettings } = usePermissions();
  const open = isSettingsPanelOpen(url);

  const visibleGroups = SETTINGS_GROUPS.map((group) => {
    return {
      label: group.label,
      sections: group.sections.filter((section) => {
        if (section.id === "accounts") {
          return canManageAccounts;
        }

        if (["posting-times", "webhooks"].includes(section.id)) {
          return canManageSettings;
        }

        return true;
      }),
    };
  }).filter((group) => {
    return group.sections.length > 0;
  });

  const visibleSections = visibleGroups.flatMap((group) => {
    return group.sections;
  });

  const requestedId = settingsPanelSection(url);

  const activeSection =
    visibleSections.find((section) => {
      return section.id === requestedId;
    }) ?? visibleSections[0]!;

  const activeId = activeSection.id;
  const content = sectionContent[activeId];

  return (
    <Sheet
      open={open}
      onOpenChange={(nextOpen) => {
        if (!nextOpen) {
          const target = closeSettingsPanelUrl(url);

          router.visit(target, {
            // Closing only has to drop the panel's props: the panel rides the
            // page it opened over, which was never unmounted.
            only: SETTINGS_PANEL_PROPS,
            preserveScroll: true,
            preserveState: true,
            replace: true,
          });
        }
      }}
    >
      {/* Clipped so the rail can run to the card's rounded corners without
          carrying a radius of its own. */}
      <SheetContent className="gap-0 overflow-hidden p-0 data-[side=right]:w-full data-[side=right]:sm:max-w-4xl">
        {/* The card's own header, spanning both columns: it names the panel,
            not the section, so it stays put while the rail changes what is
            beside it. The section names itself at the top of its content. */}
        <SheetHeader className="h-16 shrink-0 justify-center border-b border-sidebar-border px-6">
          <SheetTitle className="text-base">Settings</SheetTitle>
          <SheetDescription className="sr-only">Application settings</SheetDescription>
        </SheetHeader>

        {/* `grid-cols-[minmax(0,1fr)]` rather than a bare implicit column: an
            auto track is sized by its widest item's max-content, so one
            unbreakable child — a `whitespace-nowrap` button carrying a timezone
            label — grew the single mobile column past the sheet, which then
            clipped it against its own `overflow-hidden` with nothing to
            scroll. Capping the track's minimum at 0 hands the width back to
            the sheet and leaves the fitting to the content. */}
        <div className="grid min-h-0 flex-1 grid-cols-[minmax(0,1fr)] grid-rows-[auto_minmax(0,1fr)] md:grid-cols-[11rem_minmax(0,1fr)] md:grid-rows-1">
          {/* The inbox status tabs, stood on end: same ghost buttons, same icon
              treatment, and selection carried by colour alone rather than a
              fill. No tinted track — the rail keeps the card's own surface. */}
          <aside className="flex min-h-0 flex-col border-b border-sidebar-border md:border-r md:border-b-0">
            <nav
              aria-label="Settings sections"
              // The top inset matches the pane's own padding, so the first group
              // heading starts level with the section title beside it, and
              // matches the gap between groups further down.
              //
              // 13px across, because the rows inside add the ghost button's 1px
              // border and 10px padding on top of it — landing their icons on
              // the card header's own 24px, so the rail reads as one column
              // with "Settings" above it. The row fill still bleeds left of
              // that, the way every other nav row in the app does.
              // Wrapping, not scrolling: six sections do not fit across a
              // phone, and a rail that scrolls sideways hides the developer
              // half of the panel behind a gesture nothing advertises. Two
              // rows cost less than a section nobody finds. `md:flex-nowrap`
              // is not decoration — the rail becomes a height-constrained
              // column there, where a left-over `flex-wrap` would break it
              // into columns of its own.
              className="flex flex-wrap gap-1 overflow-x-auto px-[13px] py-2 md:min-h-0 md:flex-col md:flex-nowrap md:gap-0 md:overflow-x-visible md:overflow-y-auto md:pt-6"
            >
              {visibleGroups.map((group, groupIndex) => {
                return (
                  <div key={group.label} className="contents md:block">
                    {/* Below md the rail is one wrapped row of pills, where a
                      heading between them would read as another pill. It still
                      names the list either way: `aria-labelledby` resolves
                      against a hidden element, so the grouping survives where
                      it cannot be drawn. */}
                    <p
                      id={`settings-group-${groupIndex}`}
                      className={cn(
                        // Flush with the rows' left edge — the 11px is the ghost
                        // button's 1px border plus its 10px padding, so the
                        // heading starts where the row icons do.
                        "hidden pr-2.5 pb-1 pl-[11px] text-[10px] font-semibold tracking-wider text-muted-foreground uppercase md:block",
                        groupIndex > 0 && "pt-6",
                      )}
                    >
                      {group.label}
                    </p>
                    <ul
                      aria-labelledby={`settings-group-${groupIndex}`}
                      className="contents md:flex md:flex-col md:gap-0.5"
                    >
                      {group.sections.map((section) => {
                        const Icon = section.icon;
                        const isActive = section.id === activeId;

                        return (
                          <li key={section.id} className="shrink-0">
                            <Link
                              href={settingsPanelSectionUrl(url, section.id)}
                              only={SETTINGS_PANEL_PROPS}
                              preserveScroll
                              preserveState
                              aria-current={isActive ? "page" : undefined}
                              className={cn(
                                buttonVariants({ variant: "ghost", size: "sm" }),
                                "group w-full justify-start gap-2 rounded-md font-normal",
                                isActive ? "text-primary" : "text-foreground",
                              )}
                            >
                              <Icon
                                className={cn(
                                  "size-3.5",
                                  !isActive && "text-muted-foreground group-hover:text-foreground",
                                )}
                              />
                              {section.label}
                            </Link>
                          </li>
                        );
                      })}
                    </ul>
                  </div>
                );
              })}
            </nav>
          </aside>

          <section
            aria-labelledby="settings-section-title"
            className="min-h-0 min-w-0 overflow-y-auto p-6"
          >
            <div className="flex w-full flex-col gap-6">
              <div>
                <h2 id="settings-section-title" className="text-base font-semibold text-balance">
                  {activeSection.label}
                </h2>
                <p className="mt-1 text-sm text-muted-foreground">{activeSection.description}</p>
              </div>

              {content ?? (
                <p className="text-sm text-muted-foreground">
                  These settings are unavailable for the current workspace.
                </p>
              )}
            </div>
          </section>
        </div>
      </SheetContent>
    </Sheet>
  );
}
