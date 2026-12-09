import { usePage } from "@inertiajs/react";
import { useEffect, useRef } from "react";
import { toast } from "sonner";

/**
 * A finished connect, announced wherever the reader ended up.
 *
 * Success is the one OAuth outcome with nothing left to do, so it does not
 * need a surface to land on — it says so and gets out of the way, which lets
 * the connect flow return people to the page they started from instead of
 * dumping them in a settings panel. Failure keeps its place in the Accounts
 * panel: those messages name a step to retry, and a bar that dismisses itself
 * is the wrong place for an instruction.
 *
 * Mounted in AppLayout because the flash rides whatever page the callback
 * redirects to, which is deliberately not a fixed one.
 */
export function OAuthToast() {
  const { flash } = usePage().props;
  const message = flash.oauth_success;
  // Inertia keeps the same props object across a `preserveState` visit, so
  // without this a filter change on the page underneath would re-announce a
  // connect that already happened.
  const announced = useRef<string | null>(null);

  useEffect(() => {
    if (!message) {
      announced.current = null;

      return;
    }

    const { title, description } =
      typeof message === "string" ? { title: message, description: null } : message;

    if (announced.current === title) {
      return;
    }

    announced.current = title;
    toast.success(title, { description: description ?? undefined });
  }, [message]);

  return null;
}
