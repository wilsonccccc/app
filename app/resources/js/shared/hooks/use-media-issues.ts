import { usePage } from "@inertiajs/react";
import { useMemo } from "react";
import { mediaIssues } from "@/shared/lib/media-limits";
import type { Media } from "@/shared/types";

/** The limits the backend enforces, as shared with every page. */
export function useMediaLimits() {
  return usePage().props.media?.limits;
}

/**
 * Flag attachments the platforms will not take, against the limits the backend
 * shares. `firstIssue` is what the composer prints and what blocks its submit;
 * `issues` marks the individual tiles.
 *
 * `socials` are the networks the post is going to; the video ceilings are the
 * strictest of theirs, so a three-minute cut is fine on a YouTube-only post and
 * refused the moment X is added to it.
 */
export function useMediaIssues(media: Media[], socials: string[] = []) {
  const limits = useMediaLimits();
  const key = socials.join(",");

  return useMemo(
    () => {
      return mediaIssues(media, limits, key === "" ? [] : key.split(","));
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps -- `key` is the stable form of `socials`
    [media, limits, key],
  );
}
