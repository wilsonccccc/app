import { Building2Icon, UserIcon, UsersIcon, UsersRoundIcon } from "lucide-react";
import type { BackofficeUserRole } from "../types";
import { TabRail, type TabRailItem } from "./tab-rail";

const ROLE_TABS: Omit<TabRailItem<BackofficeUserRole>, "count">[] = [
  { value: "all", label: "All", icon: UsersRoundIcon },
  { value: "solo", label: "Solo", icon: UserIcon },
  { value: "owner", label: "Owners", icon: Building2Icon },
  { value: "member", label: "Members", icon: UsersIcon },
];

/** The /posts status rail, over organization roles. */
export function UserRoleTabs({
  value,
  counts,
  onChange,
}: {
  value: BackofficeUserRole;
  counts: Record<BackofficeUserRole, number>;
  onChange: (role: BackofficeUserRole) => void;
}) {
  return (
    <TabRail
      label="Organization role"
      value={value}
      onChange={onChange}
      items={ROLE_TABS.map((tab) => {
        return { value: tab.value, label: tab.label, icon: tab.icon, count: counts[tab.value] };
      })}
    />
  );
}
