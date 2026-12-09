import { ConsentManager } from "@zilfu/telemetry/react";
import { useEffect } from "react";
import { useLocation } from "react-router";
import { telemetry } from "~/lib/telemetry";

export function SiteTelemetry() {
  const location = useLocation();

  useEffect(() => {
    telemetry.pageview(window.location.href);
  }, [location.pathname, location.search]);

  return <ConsentManager telemetry={telemetry} privacyUrl="/privacy" />;
}
