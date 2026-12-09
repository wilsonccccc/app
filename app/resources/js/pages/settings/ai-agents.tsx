import { AiAgentsContent } from "@/features/settings";
import type { AiAgentsContentProps } from "@/features/settings";
import { AppLayout } from "@/layouts/app-layout";

function AiAgents(props: AiAgentsContentProps) {
  return <AiAgentsContent {...props} />;
}

AiAgents.layout = (page: React.ReactNode) => {
  return <AppLayout title="AI agents">{page}</AppLayout>;
};

export default AiAgents;
