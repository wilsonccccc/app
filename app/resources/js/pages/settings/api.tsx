import { ApiContent } from "@/features/settings";
import type { ApiContentProps } from "@/features/settings";
import { AppLayout } from "@/layouts/app-layout";

function Api(props: ApiContentProps) {
  return <ApiContent {...props} />;
}

Api.layout = (page: React.ReactNode) => {
  return <AppLayout title="REST APIs">{page}</AppLayout>;
};

export default Api;
