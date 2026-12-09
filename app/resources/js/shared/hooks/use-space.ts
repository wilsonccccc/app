import { router, usePage } from "@inertiajs/react";
import { useSession } from "./use-session";

const setSpace = (id: number, { reload = true } = {}): void => {
  document.cookie = `space_id=${id}; path=/; SameSite=Lax; max-age=31536000`;

  if (reload) {
    router.reload();
  }
};

export function useSpace() {
  const { spaces } = useSession();
  const current = usePage().props.current_space_id;

  const space =
    spaces.find((s) => {
      return s.id === current;
    }) ??
    spaces[0] ??
    null;

  return { space, spaces, setSpace };
}
