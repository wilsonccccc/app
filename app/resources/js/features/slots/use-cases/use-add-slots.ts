import { router } from "@inertiajs/react";
import { useState } from "react";

/** Create recurring weekly slots for the selected days at one time. */
export function useAddSlots(spaceId: number) {
  const [error, setError] = useState<string | null>(null);

  const add = (days: string[], time: string, opts?: { onSuccess?: () => void }) => {
    setError(null);
    router.post(
      `/spaces/${spaceId}/slots`,
      { days_of_week: days.map(Number), time },
      {
        preserveScroll: true,
        onSuccess: opts?.onSuccess,
        onError: (errs) => {
          return setError(Object.values(errs)[0] as string);
        },
      },
    );
  };

  return { add, error };
}
