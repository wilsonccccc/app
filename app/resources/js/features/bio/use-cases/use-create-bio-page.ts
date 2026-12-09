import { useForm } from "@inertiajs/react";
import { useSpace } from "@/shared/hooks/use-space";

/** Create the space's bio page with initial details and theme. */
export function useCreateBioPage(initialTheme: string) {
  const { space } = useSpace();

  const form = useForm({
    slug: "",
    title: "",
    description: "",
    theme: initialTheme,
  });

  const submit = () => {
    form.post(`/spaces/${space?.id}/bio`);
  };

  return { form, submit };
}
