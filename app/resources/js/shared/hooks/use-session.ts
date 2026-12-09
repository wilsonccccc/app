import { usePage } from "@inertiajs/react";

export function useSession() {
  const { props } = usePage();

  return { user: props.auth.user, spaces: props.auth.spaces };
}
