import { usePage } from "@inertiajs/react";
import { PLATFORMS, type Platform } from "./registry";

/**
 * The platforms this viewer is offered on a connect grid, in registry order.
 *
 * The gate lives on the server (`OAuthManager::isEnabled`: a platform is on
 * when its OAuth keys are set) and rides every response as `connect_socials`;
 * this only filters the registry by it, so enabling or disabling a platform is
 * an environment change with nothing to keep in step over here.
 */
export function useConnectableSocials(): Platform[] {
  const { connect_socials } = usePage().props;

  return PLATFORMS.filter((platform) => {
    return connect_socials.includes(platform.id);
  });
}
