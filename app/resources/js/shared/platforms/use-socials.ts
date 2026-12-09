import { PLATFORMS } from "./registry";

/** Component-facing accessor for the canonical platform registry. */
export function useSocials() {
  return { socials: PLATFORMS };
}
