import { Button } from "@zilfu/ui/button";
import { Checkbox } from "@zilfu/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@zilfu/ui/dialog";
import { Field, FieldError, FieldGroup, FieldLabel } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { useCreateWebhook } from "../use-cases/use-create-webhook";

const WEBHOOK_EVENTS = [
  { value: "post.published", label: "Post Published" },
  { value: "post.failed", label: "Post Failed" },
  { value: "post.scheduled", label: "Post Scheduled" },
  { value: "comment.published", label: "Comment Published" },
  { value: "comment.failed", label: "Comment Failed" },
  { value: "comment.received", label: "Comment Received" },
  { value: "account.connected", label: "Account Connected" },
  { value: "account.disconnected", label: "Account Disconnected" },
] as const;

interface Props {
  spaceId: number;
  open: boolean;
  onOpenChange: (open: boolean) => void;
}

/** Dialog to register a webhook URL and pick the events it receives. */
export function CreateWebhookDialog({ spaceId, open, onOpenChange }: Props) {
  const { form, toggleEvent, submit } = useCreateWebhook(spaceId);

  const onCreate = (e: React.FormEvent) => {
    e.preventDefault();
    submit({
      onSuccess: () => {
        return onOpenChange(false);
      },
    });
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Create Webhook</DialogTitle>
          <DialogDescription>
            Configure a URL to receive POST requests when events occur.
          </DialogDescription>
        </DialogHeader>
        <form onSubmit={onCreate}>
          <FieldGroup>
            <Field>
              <FieldLabel htmlFor="webhook-url">Endpoint URL</FieldLabel>
              <Input
                id="webhook-url"
                type="url"
                placeholder="https://example.com/webhook"
                value={form.data.url}
                onChange={(e) => {
                  return form.setData("url", e.target.value);
                }}
              />
              {form.errors.url && <FieldError>{form.errors.url}</FieldError>}
            </Field>
            <Field>
              <FieldLabel>Events</FieldLabel>
              <div className="flex flex-col gap-2">
                {WEBHOOK_EVENTS.map((event) => {
                  return (
                    <label key={event.value} className="flex items-center gap-2 text-sm">
                      <Checkbox
                        checked={form.data.events.includes(event.value)}
                        onCheckedChange={() => {
                          return toggleEvent(event.value);
                        }}
                      />
                      {event.label}
                    </label>
                  );
                })}
              </div>
              {form.errors.events && <FieldError>{form.errors.events}</FieldError>}
            </Field>
          </FieldGroup>
          <DialogFooter className="mt-6">
            <Button type="submit" disabled={form.processing}>
              Create Webhook
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
