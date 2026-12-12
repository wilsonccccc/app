import { Link, usePage } from "@inertiajs/react";
import { Alert, AlertDescription, AlertTitle } from "@zilfu/ui/alert";
import { Button } from "@zilfu/ui/button";
import {
  AlertTriangleIcon,
  ClockIcon,
  PauseCircleIcon,
  PlugZapIcon,
  SlashIcon,
} from "lucide-react";
import type { ComponentType } from "react";
import { SETTINGS_PANEL_PROPS, settingsPanelSectionUrl } from "@/shared/lib/settings-panel-url";
import { reasonLabel } from "../domain/format";
import type { ReportCollection } from "../types";

type Variant = "default" | "destructive" | "info";

/**
 * Why the numbers look the way they do.
 *
 * An analytics page that is empty for five different reasons and says so for
 * none of them reads as broken in all five cases. `report.collection` names the
 * cause and the next step; this states them.
 *
 * The state alone is not enough to write the sentence with. Two of these states
 * describe how collection is configured rather than what came back, so the copy
 * reads the rest of the payload before promising anything about the figures
 * underneath it: `last_collected_at` says whether there is any history at all,
 * and `reason` says whether something specific is blocking the first one.
 */
function copy(collection: ReportCollection): {
  icon: ComponentType<{ className?: string }>;
  variant: Variant;
  title: string;
  body: string;
} | null {
  const reason = reasonLabel(collection.reason);
  const collected = collection.last_collected_at !== null;

  switch (collection.state) {
    case "ok":
      return null;

    case "disconnected":
      return {
        icon: PlugZapIcon,
        variant: "destructive",
        title: "This account needs reconnecting",
        body: "Everything collected before the connection lapsed is still shown, but nothing new is coming in.",
      };

    /**
     * `reason` names what most of the missing metrics are held up by, while
     * `remedy` answers the different question of what the reader can do — and
     * on a Facebook Page carrying both of Meta's failure modes at once they
     * legitimately disagree. Saying only the first would put a Reconnect button
     * under a sentence that says nothing can be done about it.
     */
    case "partial":
      return {
        icon: AlertTriangleIcon,
        variant: "destructive",
        title: "Some metrics are missing",
        body: [
          reason ??
            "Part of this account's metrics could not be collected, so they are shown as unavailable rather than as zero.",
          collection.remedy === "reconnect" && collection.reason !== "permission_missing"
            ? "Others are held up by something reconnecting the account fixes."
            : null,
        ]
          .filter(Boolean)
          .join(" "),
      };

    /**
     * A pause only freezes what was already there. A network is paused when
     * its OAuth keys are unset on the server, so an account on it that never
     * had a chance to collect keeps a null stamp until they are set again —
     * and the frozen figures this used to promise it were a row of em-dashes
     * reading "Nothing has been collected yet" directly underneath.
     */
    case "paused":
      return {
        icon: PauseCircleIcon,
        variant: "info",
        title: "Collection is paused for this network",
        body: collected
          ? "Nothing new is coming in. Everything below is what was collected before the pause — real figures, frozen at that point rather than blanked or shown as if they were current."
          : "Nothing new is coming in, and nothing was collected before the pause either — so there is nothing frozen underneath, and every metric reads as unavailable rather than as zero.",
      };

    /**
     * A recorded reason outranks the cadence. An account can have collected
     * nothing precisely because every metric it declares is blocked, and
     * telling it the first numbers land after the next sync is a promise the
     * next sync cannot keep — it fails the same way every four hours.
     */
    case "never_collected": {
      const blocked = reason !== null && collection.reason !== "not_collected_yet";

      return {
        icon: blocked ? AlertTriangleIcon : ClockIcon,
        variant: blocked ? "destructive" : "info",
        title: "Nothing has been collected yet",
        body: blocked
          ? `${reason} Until that is fixed, every sync fails the same way and no figures land.`
          : `Analytics are fetched every ${collection.cadence_hours} hours for posts published in the last ${collection.polling_window_days} days — the first numbers land after the next sync.`,
      };
    }

    case "unsupported":
      return {
        icon: SlashIcon,
        variant: "default",
        title: "Zilfu does not collect analytics for this network",
        body: "Posts still publish normally; there is simply no insights API behind them to read.",
      };
  }
}

export function CollectionBanner({ collection }: { collection: ReportCollection }) {
  const { url } = usePage();
  const content = copy(collection);

  if (content === null) {
    return null;
  }

  const { icon: Icon, variant, title, body } = content;

  return (
    <Alert variant={variant}>
      <Icon />
      <AlertTitle>{title}</AlertTitle>
      <AlertDescription>
        <span>{body}</span>
      </AlertDescription>
      {collection.remedy === "reconnect" && (
        <Button variant="outline" size="sm" className="mt-3 w-fit" asChild>
          <Link
            href={settingsPanelSectionUrl(url, "accounts")}
            only={SETTINGS_PANEL_PROPS}
            preserveScroll
            preserveState
          >
            Reconnect account
          </Link>
        </Button>
      )}
    </Alert>
  );
}
