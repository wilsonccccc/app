import { describe, expect, it } from "vitest";
import type { Media } from "@/shared/types";
import {
  type MediaLimits,
  mediaIssue,
  mediaIssues,
  shapeIssue,
  uploadIssue,
  videoLimitsAcross,
} from "./media-limits";

const limits: MediaLimits = {
  mimes: ["image/jpeg", "image/png", "image/webp", "video/mp4", "video/quicktime"],
  upload: { image: 100 * 1024 * 1024, video: 2 * 1024 * 1024 * 1024 },
  image: { max_bytes: 32 * 1024 * 1024, max_pixels: 60_000_000 },
  video: {
    max_bytes: 512 * 1024 * 1024,
    max_width: 1920,
    max_duration: 140,
  },
};

function media(overrides: Partial<Media> = {}): Media {
  return {
    id: 1,
    type: "image",
    url: "https://cdn.test/photo.jpg",
    name: null,
    mime: "image/jpeg",
    width: 1080,
    height: 1080,
    size: 1024,
    alt: null,
    order: 0,
    ...overrides,
  };
}

describe("mediaIssue", () => {
  it("passes an attachment within every limit", () => {
    expect(mediaIssue(media(), limits)).toBeNull();
  });

  it("names the file it is complaining about", () => {
    const issue = mediaIssue(media({ name: "sunset.jpg", width: 9000, height: 8000 }), limits);

    expect(issue).toBe(
      "sunset.jpg is 9000×8000px (72MP), which is more than we can process; the maximum is 60MP. Resize it before uploading.",
    );
  });

  it("falls back to naming the kind of file when it has no name", () => {
    expect(mediaIssue(media({ width: 9000, height: 8000 }), limits)).toMatch(/^This image is/);
    expect(
      mediaIssue(media({ type: "video", mime: "video/mp4", width: 3840, height: 2160 }), limits),
    ).toMatch(/^This video is/);
  });

  /**
   * Every network scales an oversized image rather than refusing it — Meta says
   * so outright, and LinkedIn's own pixel ceiling is met by a resize on the way
   * out — so a big export is only a problem once it passes what we can decode
   * to do that resizing with.
   */
  it("passes an image far wider than any network displays", () => {
    expect(mediaIssue(media({ width: 4283, height: 6425 }), limits)).toBeNull();
  });

  /** The photo this used to refuse: 6048x8064 is what an iPhone shoots. */
  it("passes the picture an iPhone takes", () => {
    expect(mediaIssue(media({ width: 6048, height: 8064 }), limits)).toBeNull();
  });

  /**
   * An image between a network's limit and ours is not the user's problem — the
   * publisher resizes a copy for that network. Only our own processing ceiling
   * is worth mentioning, and it asks for a smaller upload, not a smaller export.
   */
  it("says nothing about an image a network would refuse but we can resize", () => {
    expect(mediaIssue(media({ size: 8 * 1024 * 1024 }), limits)).toBeNull();
  });

  it("reports a file heavier than we can process", () => {
    expect(mediaIssue(media({ size: 40 * 1024 * 1024 }), limits)).toBe(
      "This image is 40MB, which is more than we can process; the maximum is 32MB. Resize it before uploading.",
    );
  });

  it("holds images to their own weight limit, not the video one", () => {
    const size = 40 * 1024 * 1024;

    expect(mediaIssue(media({ size }), limits)).toContain("the maximum is 32MB");
    expect(mediaIssue(media({ type: "video", mime: "video/mp4", size }), limits)).toBeNull();
  });

  it("holds video to a width, which no network resizes for us", () => {
    const wide = media({ type: "video", mime: "video/mp4", width: 3840, height: 2160 });

    expect(mediaIssue(wide, limits)).toBe(
      "This video is 3840px wide; the maximum is 1920px. Export it narrower and upload it again.",
    );
  });

  /**
   * The ordinary vertical video: 1920 tall, and no network minds. A height cap
   * would have refused the single most common thing anyone uploads.
   */
  it("passes a vertical video taller than the width limit", () => {
    const vertical = media({ type: "video", mime: "video/mp4", width: 1080, height: 2340 });

    expect(mediaIssue(vertical, limits)).toBeNull();
  });

  /**
   * A stored zero is a row nobody measured at ingest, not a file we opened and
   * failed to read — a difference only the server can settle, and it does, by
   * measuring the row on save. Refusing it here would block the very request
   * that repairs it, leaving an old post uneditable down to its caption.
   */
  it("lets an image the server has yet to measure through", () => {
    expect(mediaIssue(media({ width: 0, height: 0 }), limits)).toBeNull();
    expect(mediaIssue(media({ width: 0, height: 1080 }), limits)).toBeNull();
  });

  /**
   * Containers vary far more than image headers do, so a video the server could
   * not measure is let through rather than blocked on a guess.
   */
  it("lets an unmeasured video through", () => {
    const unmeasured = media({ type: "video", mime: "video/mp4", width: 0, height: 0 });

    expect(mediaIssue(unmeasured, limits)).toBeNull();
  });

  it("reports a video running longer than the limit", () => {
    const long = media({ type: "video", mime: "video/mp4", duration: 214 });

    expect(mediaIssue(long, limits)).toBe(
      "This video runs 214s; the maximum is 140s. Trim it and upload it again.",
    );
  });

  it("reports a file type the platforms do not take", () => {
    expect(mediaIssue(media({ mime: "image/gif" }), limits)).toContain("image/gif");
  });

  /** Imported analytics media was never ours to measure, so it is never judged. */
  it("ignores an attachment that was never measured", () => {
    const imported = media({ width: null, height: null, size: null });

    expect(mediaIssue(imported, limits)).toBeNull();
  });
});

describe("mediaIssues", () => {
  it("keys every issue by URL and surfaces the first one", () => {
    const ok = media({ url: "https://cdn.test/ok.jpg" });

    const bad = media({
      url: "https://cdn.test/bad.jpg",
      name: "bad.jpg",
      width: 9000,
      height: 8000,
    });

    const { issues, firstIssue } = mediaIssues([ok, bad], limits);

    expect(Object.keys(issues)).toEqual(["https://cdn.test/bad.jpg"]);
    expect(firstIssue).toContain("bad.jpg");
  });

  /** The strip renders before the page props arrive on a full reload. */
  it("flags nothing when the limits are not known yet", () => {
    const { issues, firstIssue } = mediaIssues([media({ width: 9000, height: 9000 })], undefined);

    expect(issues).toEqual({});
    expect(firstIssue).toBeNull();
  });
});

function file(name: string, type: string, size: number): File {
  return { name, type, size } as File;
}

describe("uploadIssue", () => {
  it("accepts a file within the ceiling", () => {
    expect(uploadIssue(file("photo.jpg", "image/jpeg", 12 * 1024 * 1024), limits)).toBeNull();
  });

  /**
   * Far above the publishing limits on purpose: an 12MB photo still uploads and
   * still gets flagged in the composer. This only turns away the absurd.
   */
  it("refuses a file past the ceiling, naming it", () => {
    const huge = file("scan.jpg", "image/jpeg", 300 * 1024 * 1024);

    expect(uploadIssue(huge, limits)).toBe(
      "scan.jpg is 300MB, which is more than we accept; the maximum upload is 100MB.",
    );
  });

  it("holds video to its own, larger ceiling", () => {
    const size = 500 * 1024 * 1024;

    expect(uploadIssue(file("clip.mp4", "video/mp4", size), limits)).toBeNull();
    expect(uploadIssue(file("scan.jpg", "image/jpeg", size), limits)).toContain(
      "more than we accept",
    );
  });

  it("refuses a file type the platforms do not take", () => {
    expect(uploadIssue(file("anim.gif", "image/gif", 1000), limits)).toContain("image/gif");
  });

  /** The picker renders before the page props arrive on a full reload. */
  it("waves everything through when the limits are not known yet", () => {
    expect(uploadIssue(file("scan.jpg", "image/jpeg", 900 * 1024 * 1024), undefined)).toBeNull();
  });
});

describe("videoLimitsAcross", () => {
  const withOverride: MediaLimits = {
    ...limits,
    video_overrides: { youtube: { max_duration: 180 } },
  };

  it("gives back the globals when nothing is selected", () => {
    expect(videoLimitsAcross(withOverride, [])).toEqual(limits.video);
  });

  it("gives back the globals for a network that raises nothing", () => {
    expect(videoLimitsAcross(withOverride, ["x"])).toEqual(limits.video);
  });

  it("raises the ceiling for a network that documents a longer one", () => {
    expect(videoLimitsAcross(withOverride, ["youtube"]).max_duration).toBe(180);
  });

  it("takes the strictest of a mixed selection, since one file goes to all of them", () => {
    expect(videoLimitsAcross(withOverride, ["youtube", "x"]).max_duration).toBe(140);
  });

  it("leaves the limits nobody raised alone", () => {
    expect(videoLimitsAcross(withOverride, ["youtube"]).max_width).toBe(1920);
  });

  it("clears a three-minute cut for a youtube-only post and refuses it once X joins", () => {
    const short = media({
      type: "video",
      mime: "video/mp4",
      name: "short.mp4",
      width: 1080,
      height: 1920,
      duration: 170,
    });

    expect(mediaIssues([short], withOverride, ["youtube"]).firstIssue).toBeNull();
    expect(mediaIssues([short], withOverride, ["youtube", "x"]).firstIssue).toContain("170s");
  });
});

describe("shapeIssue", () => {
  const shaped: MediaLimits = {
    ...limits,
    image_shapes: { instagram: { min_aspect: 0.8, max_aspect: 1.91 } },
  };

  const portrait = media({ name: "portrait.jpg", width: 1080, height: 1620 });

  it("refuses an image taller than the network takes", () => {
    expect(shapeIssue(portrait, shaped, "instagram")).toBe(
      "portrait.jpg is 1080×1620px (0.67:1), which Instagram does not accept: it takes between 0.8:1 and 1.91:1. Crop it and upload it again.",
    );
  });

  it("refuses an image wider than the network takes", () => {
    expect(shapeIssue(media({ width: 3000, height: 1000 }), shaped, "instagram")).toContain("3:1");
  });

  it("passes an image sitting exactly on a bound", () => {
    expect(shapeIssue(media({ width: 1080, height: 1350 }), shaped, "instagram")).toBeNull();
    expect(shapeIssue(media({ width: 1910, height: 1000 }), shaped, "instagram")).toBeNull();
  });

  it("leaves the shape alone for a network that states no bounds", () => {
    expect(shapeIssue(portrait, shaped, "linkedin")).toBeNull();
  });

  /** A 9:16 reel is 0.5625, and the most ordinary thing Instagram takes. */
  it("leaves a vertical video alone", () => {
    const reel = media({ type: "video", mime: "video/mp4", width: 1080, height: 1920 });

    expect(shapeIssue(reel, shaped, "instagram")).toBeNull();
  });

  it("leaves an unmeasured image alone", () => {
    expect(shapeIssue(media({ width: null, height: null }), shaped, "instagram")).toBeNull();
    expect(shapeIssue(media({ width: 0, height: 0 }), shaped, "instagram")).toBeNull();
  });

  it("blocks the submit when every selected network refuses the shape", () => {
    const { firstIssue, firstWarning } = mediaIssues([portrait], shaped, ["instagram"]);

    expect(firstIssue).toContain("does not accept");
    expect(firstWarning).toBeNull();
  });

  /**
   * The composer sends one set of attachments for the whole fan-out, so a
   * refusal here would hold LinkedIn's copy hostage to Instagram's taste in
   * shapes. It warns instead, and the Instagram post fails on its own later.
   */
  it("only warns when the shape suits some of the selection", () => {
    const { firstIssue, firstWarning, warnings } = mediaIssues([portrait], shaped, [
      "instagram",
      "linkedin",
    ]);

    expect(firstIssue).toBeNull();
    expect(firstWarning).toContain("Instagram");
    expect(warnings[portrait.url]).toBeDefined();
  });

  it("says nothing about a shape when no network is selected yet", () => {
    const { firstIssue, firstWarning } = mediaIssues([portrait], shaped, []);

    expect(firstIssue).toBeNull();
    expect(firstWarning).toBeNull();
  });

  /** A refusal outranks a shape warning: one attachment, one thing said about it. */
  it("keeps a real refusal over a shape warning", () => {
    const huge = media({ name: "huge.jpg", width: 9000, height: 9000, size: 40 * 1024 * 1024 });
    const { firstIssue, firstWarning } = mediaIssues([huge], shaped, ["instagram", "linkedin"]);

    expect(firstIssue).toContain("huge.jpg");
    expect(firstWarning).toBeNull();
  });
});
