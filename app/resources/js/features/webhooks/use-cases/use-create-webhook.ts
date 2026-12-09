import { useForm } from "@inertiajs/react";

/** Create a webhook endpoint subscribed to a set of events. */
export function useCreateWebhook(spaceId: number) {
  const form = useForm({ url: "", events: [] as string[] });

  const toggleEvent = (event: string) => {
    const current = form.data.events;

    if (current.includes(event)) {
      form.setData(
        "events",
        current.filter((e) => {
          return e !== event;
        }),
      );
    } else {
      form.setData("events", [...current, event]);
    }
  };

  const submit = (opts?: { onSuccess?: () => void }) => {
    form.post(`/spaces/${spaceId}/webhooks`, {
      onSuccess: () => {
        form.reset("url", "events");
        opts?.onSuccess?.();
      },
    });
  };

  return { form, toggleEvent, submit };
}
