import { usePage } from "@inertiajs/react";
import { supportsConnect } from "./capabilities";
import { PLATFORMS, type Platform } from "./registry";

/**
 * The platforms this viewer is offered on a connect grid, in registry order.
 *
 * The gate lives on the server (`OAuthManager::connectableBy`) and rides every
 * response as `connect_socials`; this only filters the registry by it, so a
 * rollout is one config line with nothing to keep in step over here.
 */
export function useConnectableSocials(): Platform[] {
  const { auth, connect_socials } = usePage().props;
  const isAppOwner = Boolean(auth.user?.is_app_owner);

  return PLATFORMS.filter((platform) => {
    return supportsConnect(platform.id, connect_socials, { isAppOwner });
  });
}
