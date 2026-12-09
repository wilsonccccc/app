import { router } from "@inertiajs/react";
import { useRef, useState } from "react";
import { toast } from "sonner";
import { $fetch } from "@/shared/lib/api";

function refresh() {
  router.reload({ only: ["settings_panel"] });
}

/** Copy to the clipboard, reporting whether the browser allowed it. */
export async function copyLink(url: string): Promise<boolean> {
  // Absent outside a secure context (plain http on a LAN or staging IP).
  if (!navigator.clipboard?.writeText) {
    return false;
  }

  return navigator.clipboard.writeText(url).then(
    () => {
      return true;
    },
    () => {
      return false;
    },
  );
}

/**
 * Mint and revoke the client connect link for one space. A new link shows up
 * inline in the panel once the props reload.
 */
export function useConnectLinks(spaceId: number) {
  const [pending, setPending] = useState(false);
  // State lags a double click by a render; a ref does not. Each mint revokes
  // the last, so a second one in flight would leave the first copy dead.
  const inFlight = useRef(false);

  const mint = async () => {
    if (inFlight.current) {
      return;
    }

    inFlight.current = true;
    setPending(true);

    try {
      await $fetch(`/spaces/${spaceId}/connect-links`, { method: "POST" });
      refresh();
    } catch {
      toast.error("Couldn't create a link", { description: "Reload the page and try again." });
    } finally {
      inFlight.current = false;
      setPending(false);
    }
  };

  const revoke = async (id: number) => {
    setPending(true);

    try {
      await $fetch(`/spaces/${spaceId}/connect-links/${id}`, { method: "DELETE" });
      toast.success("Link revoked", { description: "It no longer works for anyone." });
      refresh();
    } catch {
      toast.error("Couldn't revoke the link");
    } finally {
      setPending(false);
    }
  };

  return { pending, mint, revoke };
}
