import { platformNetworkName } from "@/shared/platforms/registry";
import type { Media } from "@/shared/types";

export type MediaLimits = {
  mimes: string[];
  /** The point past which a file is not accepted at all, by kind. */
  upload: { image: number; video: number };
  image: { max_bytes: number; max_pixels: number };
  video: { max_bytes: number; max_width: number; max_duration: number };
  /**
   * Per-network video ceilings, for the networks that take more than the
   * globals above. Mirrors config('media.publish_video').
   */
  video_overrides?: Record<string, Partial<MediaLimits["video"]>>;
  /**
   * Per-network image shape rules, for the networks that refuse on it. Mirrors
   * config('media.publish_image').
   *
   * Not an override of anything: there is no global aspect rule for these to
   * raise or lower, only the networks that have one at all.
   */
  image_shapes?: Record<string, { min_aspect: number; max_aspect: number }>;
};

/**
 * The video ceilings that apply to a post going to these networks: the
 * strictest of them, because one file is sent to all of them.
 *
 * A network that raises nothing keeps the globals, so an empty selection and a
 * selection of ordinary networks both give the globals back unchanged.
 */
export function videoLimitsAcross(
  limits: MediaLimits,
  socials: Iterable<string>,
): MediaLimits["video"] {
  // Each network first: its own ceiling where it raises one, the global
  // otherwise. Only then the strictest across them — folding the global in as
  // a running minimum instead would cap every override back down to it.
  const perSocial = [...socials].map((social) => {
    const override = limits.video_overrides?.[social];

    return {
      max_bytes: override?.max_bytes ?? limits.video.max_bytes,
      max_width: override?.max_width ?? limits.video.max_width,
      max_duration: override?.max_duration ?? limits.video.max_duration,
    };
  });

  if (perSocial.length === 0) {
    return limits.video;
  }

  return {
    max_bytes: Math.min(
      ...perSocial.map((v) => {
        return v.max_bytes;
      }),
    ),
    max_width: Math.min(
      ...perSocial.map((v) => {
        return v.max_width;
      }),
    ),
    max_duration: Math.min(
      ...perSocial.map((v) => {
        return v.max_duration;
      }),
    ),
  };
}

function megabytes(bytes: number): string {
  return `${(bytes / 1024 / 1024).toFixed(1).replace(/\.0$/, "")}MB`;
}

function megapixels(pixels: number): string {
  return `${(pixels / 1_000_000).toFixed(1).replace(/\.0$/, "")}MP`;
}

function seconds(value: number): string {
  return `${Math.round(value)}s`;
}

// Two decimals is what separates the bounds themselves (0.8 and 1.91) and so is
// the least that can state them; the trailing zero goes so 0.80 reads as 0.8.
function ratio(value: number): string {
  return value.toFixed(2).replace(/\.?0+$/, "");
}

function label(media: Media, isVideo: boolean): string {
  return media.name || (isVideo ? "This video" : "This image");
}

/**
 * Video is judged on width alone, and does not get resized its way out of it —
 * Threads documents a hard maximum of "1920 horizontal pixels" and we have no
 * transcoder.
 *
 * Height is deliberately unbounded. No network caps it, and a cap would be
 * wrong on the most ordinary file there is: a 1080×1920 vertical video is 1920
 * tall and perfectly publishable.
 */
function tooWide(media: Media, name: string, limits: { max_width: number }): string | null {
  if ((media.width ?? 0) <= limits.max_width) {
    return null;
  }

  return `${name} is ${media.width}px wide; the maximum is ${limits.max_width}px. Export it narrower and upload it again.`;
}

/**
 * Why this network will not take the shape of this image, or null.
 *
 * Judged one network at a time rather than across the selection, unlike every
 * other rule here: the file Instagram refuses on its shape publishes perfectly
 * to LinkedIn and the rest, so there is nothing to intersect. What the caller
 * does with that — refuse, or warn and let the post go out without Instagram —
 * depends on how much of the selection agrees, which only it can see.
 *
 * The same judgement runs server-side in `MediaLimits::shapeViolation`, off the
 * same shared bounds. Images only, for the reason stated there.
 */
export function shapeIssue(media: Media, limits: MediaLimits, social: string): string | null {
  const bounds = limits.image_shapes?.[social];

  if (!bounds || media.type === "video") {
    return null;
  }

  const { width, height } = media;

  // Unmeasured or unreadable, which `mediaIssue` is what judges.
  if (width == null || height == null || width <= 0 || height <= 0) {
    return null;
  }

  const aspect = width / height;

  if (aspect >= bounds.min_aspect && aspect <= bounds.max_aspect) {
    return null;
  }

  return `${label(media, false)} is ${width}×${height}px (${ratio(aspect)}:1), which ${platformNetworkName(social)} does not accept: it takes between ${ratio(bounds.min_aspect)}:1 and ${ratio(bounds.max_aspect)}:1. Crop it and upload it again.`;
}

/**
 * Why this attachment cannot be published, or null when it can.
 *
 * The same judgement runs server-side in `MediaLimits` off the same numbers —
 * this copy exists so the composer can say it the moment something is attached,
 * rather than at save. The limits themselves are shared from the backend, so
 * only the comparison is duplicated, never the values.
 */
export function mediaIssue(media: Media, limits: MediaLimits): string | null {
  const isVideo = media.type === "video";
  const name = label(media, isVideo);

  if (media.mime && !limits.mimes.includes(media.mime)) {
    return `${name} is a ${media.mime} file, which the platforms do not accept. Use JPEG, PNG, WebP or MP4.`;
  }

  const bounds = isVideo ? limits.video : limits.image;

  // An image over the limit is over *ours*, not a network's — the publisher
  // resizes anything below this to whatever the network takes. So the ask is to
  // shrink it before uploading, not to meet some platform's spec.
  if (media.size != null && media.size > bounds.max_bytes) {
    return isVideo
      ? `${name} is ${megabytes(media.size)}; the maximum is ${megabytes(bounds.max_bytes)}. Compress it and upload it again.`
      : `${name} is ${megabytes(media.size)}, which is more than we can process; the maximum is ${megabytes(bounds.max_bytes)}. Resize it before uploading.`;
  }

  if (!isVideo) {
    // Unmeasured, and the client cannot tell which kind: imported analytics
    // media nobody ever held, or a row filed before ingest measured it, which
    // carries a zero rather than a null. Only the server can open the file to
    // tell them apart, and it does — re-measuring a zero on save and refusing
    // with a 422 if the file really is not an image. Blocking here would stop
    // the request that repairs the row, and the post with it.
    if (media.width == null || media.height == null || media.width <= 0 || media.height <= 0) {
      return null;
    }

    // Judged on total pixels, and against what we can process rather than what
    // a network accepts — an image the networks find too big is resized for
    // them on the way out. Pixel count is what puts that resize out of reach.
    const pixels = media.width * media.height;

    if (pixels <= limits.image.max_pixels) {
      return null;
    }

    return `${name} is ${media.width}×${media.height}px (${megapixels(pixels)}), which is more than we can process; the maximum is ${megapixels(limits.image.max_pixels)}. Resize it before uploading.`;
  }

  const duration = media.duration;

  if (duration != null && duration > limits.video.max_duration) {
    return `${name} runs ${seconds(duration)}; the maximum is ${seconds(limits.video.max_duration)}. Trim it and upload it again.`;
  }

  // Containers vary far more than image headers do, so a video the server
  // could not measure is let through rather than blocked on a guess.
  if ((media.width ?? 0) <= 0 || (media.height ?? 0) <= 0) {
    return null;
  }

  return tooWide(media, name, limits.video);
}

/**
 * Why a file will not be accepted at all, said before anything is uploaded.
 *
 * The sign endpoint refuses the same file for the same reason, so this exists
 * only to skip the round trip and name the file while doing it. Both read the
 * one definition the backend shares, so neither can drift.
 */
export function uploadIssue(file: File, limits: MediaLimits | undefined): string | null {
  if (!limits) {
    return null;
  }

  if (file.type && !limits.mimes.includes(file.type)) {
    return `${file.name} is a ${file.type} file. Use JPEG, PNG, WebP or MP4.`;
  }

  const ceiling = file.type.startsWith("video/") ? limits.upload.video : limits.upload.image;

  if (file.size <= ceiling) {
    return null;
  }

  return `${file.name} is ${megabytes(file.size)}, which is more than we accept; the maximum upload is ${megabytes(ceiling)}.`;
}

/**
 * Map every attachment that cannot be published to the reason why, keyed by URL
 * — the same key the composer strip uses to identify a tile.
 */
export function mediaIssues(
  media: Media[],
  limits: MediaLimits | undefined,
  socials: Iterable<string> = [],
) {
  const issues: Record<string, string> = {};
  const warnings: Record<string, string> = {};

  if (limits) {
    const targets = [...socials];
    const effective = { ...limits, video: videoLimitsAcross(limits, targets) };

    for (const item of media) {
      const issue = mediaIssue(item, effective);

      if (issue) {
        issues[item.url] = issue;
        continue;
      }

      // Shape is the one rule only some of the targets apply, so it is counted
      // rather than intersected. Refused by every network the post is going to,
      // there is nowhere left for it to publish and it blocks the submit like
      // any other issue; refused by some, the post still goes out to the rest
      // and this is a warning about the one it will miss — the composer sends
      // one set of attachments for the whole fan-out, so blocking there would
      // hold every other network hostage to Instagram's taste in shapes.
      const refusals = targets
        .map((social) => {
          return shapeIssue(item, limits, social);
        })
        .filter((refusal): refusal is string => {
          return refusal !== null;
        });

      if (refusals.length === 0) {
        continue;
      }

      if (refusals.length === targets.length) {
        issues[item.url] = refusals[0];
      } else {
        warnings[item.url] = refusals[0];
      }
    }
  }

  const first = media.find((item) => {
    return issues[item.url];
  });

  const warned = media.find((item) => {
    return warnings[item.url];
  });

  return {
    issues,
    firstIssue: first ? issues[first.url] : null,
    warnings,
    firstWarning: warned ? warnings[warned.url] : null,
  };
}
