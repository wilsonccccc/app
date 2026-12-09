import { ArrowUpDownIcon } from "lucide-react";
import { SingleSelectFilter } from "@/components/single-select-filter";
import type { SortOption, StatusTab } from "../types";

/**
 * "Newest/oldest" is deliberately vague about which date it means: the server
 * sorts the Published tab on published_at and every other tab on scheduled_at,
 * so one wording stays true throughout. The created/updated pair is the escape
 * hatch for "what did we touch last", which neither date answers.
 */
function sortOptions(tab: StatusTab): { value: SortOption; label: string }[] {
  // Sent is the one tab read backwards. Everywhere else the list is work still
  // ahead, and someone checking it wants what publishes next — "oldest first"
  // is a poor name for that, and it is also the default on those tabs.
  const upcoming = tab !== "sent";

  return [
    { value: "newest", label: upcoming ? "Furthest out" : "Newest first" },
    { value: "oldest", label: upcoming ? "Next up first" : "Oldest first" },
    { value: "created", label: "Recently created" },
    { value: "updated", label: "Recently updated" },
  ];
}

export function PostsSortFilter({
  value,
  tab,
  onChange,
}: {
  value: SortOption;
  tab: StatusTab;
  onChange: (sort: SortOption) => void;
}) {
  return (
    <SingleSelectFilter
      options={sortOptions(tab)}
      value={value}
      onChange={onChange}
      icon={ArrowUpDownIcon}
      label="Sort posts"
    />
  );
}
