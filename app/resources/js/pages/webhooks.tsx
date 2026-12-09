import { WebhooksContent } from "@/features/webhooks";
import type { WebhooksContentProps } from "@/features/webhooks";
import { AppLayout } from "@/layouts/app-layout";

function Webhooks(props: WebhooksContentProps) {
  return <WebhooksContent {...props} />;
}

Webhooks.layout = (page: React.ReactNode) => {
  return <AppLayout title="Webhooks">{page}</AppLayout>;
};

export default Webhooks;
