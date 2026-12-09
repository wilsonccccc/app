import { type Platform, platformNetwork } from "@/shared/platforms/registry";
import { useSocials } from "@/shared/platforms/use-socials";

/** The whole platform record — prefer this when you need more than one field. */
export function useSocial(social?: string): Platform | undefined {
  const { socials } = useSocials();

  return social
    ? socials.find((s) => {
        return s.id === social;
      })
    : undefined;
}

export function useSocialIcon(social?: string) {
  return useSocial(social)?.icon;
}

/**
 * The network as it reads in a sentence. The inbox talks *about* the network
 * ("anyone on Facebook can see it"), never about the connect-flow product
 * ("Facebook Page"), so it must not use `platform.name`.
 */
export function useSocialNetwork(social?: string): string | undefined {
  const platform = useSocial(social);

  return platform ? platformNetwork(platform) : undefined;
}
