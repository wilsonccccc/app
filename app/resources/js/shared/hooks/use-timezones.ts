import { getTimeZones } from "@vvo/tzdb";
import { useMemo } from "react";

const zones = getTimeZones();

const options = [
  { value: "UTC", label: "(UTC+00:00) UTC" },
  ...zones.map((tz) => {
    return {
      value: tz.name,
      label: `(UTC${tz.currentTimeFormat.split(" ")[0]}) ${tz.name}`,
    };
  }),
];

export function useTimezones() {
  const detected = Intl.DateTimeFormat().resolvedOptions().timeZone;

  const resolved = useMemo(() => {
    const match = zones.find((tz) => {
      return tz.name === detected || tz.group.includes(detected);
    });

    return match?.name ?? "UTC";
  }, [detected]);

  return { timezones: options, detected: resolved };
}
