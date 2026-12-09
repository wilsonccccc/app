import { Link, usePage } from "@inertiajs/react";
import { TriangleAlertIcon } from "lucide-react";
import { useAccountAlert } from "@/shared/hooks/use-account-alert";
import { SETTINGS_PANEL_PROPS, settingsPanelSectionUrl } from "@/shared/lib/settings-panel-url";
import { cn } from "@/shared/lib/utils";

/**
 * What is wrong with this space's connections, and the way into fixing it.
 *
 * This used to be a bar across the top of the window. It sits in the sidebar
 * now because that is where the accounts are: on desktop it caps the roster
 * whose rows carry the same colours, and on mobile — where there is no roster —
 * it is the whole signal, so both shells render it rather than one.
 *
 * Renders nothing when every connection is healthy, or for a member who cannot
 * repair one; `useAccountAlert` owns both of those calls.
 */
export function AccountsAlert({ className }: { className?: string }) {
  const { url } = usePage();
  const alert = useAccountAlert();

  if (!alert) {
    return null;
  }

  return (
    <Link
      href={settingsPanelSectionUrl(url, "accounts")}
      only={SETTINGS_PANEL_PROPS}
      preserveScroll
      preserveState
      className={cn(
        "flex items-start gap-2 rounded-lg border px-2.5 py-2 text-[11px] leading-4 transition-colors",
        alert.tone === "error"
          ? "border-destructive/30 bg-destructive/10 text-destructive hover:bg-destructive/15"
          : "border-amber-500/30 bg-amber-500/10 text-amber-700 hover:bg-amber-500/15 dark:text-amber-400",
        className,
      )}
    >
      <TriangleAlertIcon className="mt-px size-3.5 shrink-0" />
      <span className="min-w-0">
        <span className="block font-medium">{alert.summary}.</span>
        <span className="block underline underline-offset-2 opacity-80">Fix now</span>
      </span>
    </Link>
  );
}
