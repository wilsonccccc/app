import { useForm } from "@inertiajs/react";
import { useSpace } from "@/shared/hooks/use-space";
import type { BioPage } from "../types";

/** Edit the bio page's slug, title, and description via the settings form. */
export function useUpdateBioSettings(bioPage: BioPage) {
  const { space } = useSpace();

  const form = useForm({
    slug: bioPage.slug,
    title: bioPage.title ?? "",
    description: bioPage.description ?? "",
  });

  const submit = () => {
    form.put(`/spaces/${space?.id}/bio`, { preserveScroll: true });
  };

  return { form, submit };
}
