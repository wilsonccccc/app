import { BackofficePage, WebhookEventsCard, WebhookPlatformCard } from "@/features/backoffice";
import type { BackofficeWebhookEvent, BackofficeWebhookPlatform } from "@/features/backoffice";
import { BackofficeLayout } from "@/layouts/backoffice-layout";

interface Props {
  platforms: BackofficeWebhookPlatform[];
  events: BackofficeWebhookEvent[];
}

function Webhooks({ platforms, events }: Props) {
  return (
    <BackofficePage
      title="Webhook health"
      description="Inbound comment webhook telemetry per platform."
      width="4xl"
    >
      {/* The header names the page; this is the one number on it that means
          nothing without saying what it is measured against. */}
      <p className="text-sm text-muted-foreground">
        &ldquo;Missed by webhook&rdquo; counts comments the hourly reconciliation poll found that no
        webhook ever delivered — the definitive sign the subscription is dead even while the inbox
        looks alive.
      </p>

      <div className="grid gap-4 sm:grid-cols-3">
        {platforms.map((platform) => {
          return <WebhookPlatformCard key={platform.platform} platform={platform} />;
        })}
      </div>

      <WebhookEventsCard events={events} />
    </BackofficePage>
  );
}

Webhooks.layout = (page: React.ReactNode) => {
  return <BackofficeLayout title="Webhook Health">{page}</BackofficeLayout>;
};

export default Webhooks;
