import { describe, expect, it } from "vitest";
import {
  buildShareChartSvg,
  shareAvatarUrl,
  shareChartFileName,
  type ShareChartImageInput,
} from "./share-image";

const image: ShareChartImageInput = {
  accountName: "Atlas & Co",
  accountHandle: "@atlas",
  avatarUrl: null,
  platformName: "Threads",
  metricLabel: "Views",
  metricValue: "3.6K",
  trend: { text: "198%", direction: "up", arrow: true },
  from: "2026-07-01",
  to: "2026-07-31",
  color: "#71717A",
  values: [0, 120, 3600, null, 400],
  variant: "area",
};

describe("analytics share image", () => {
  it("uses a same-origin avatar source for the share renderer", () => {
    expect(shareAvatarUrl({ id: 42, avatar: "https://cdn.example.com/avatar.jpg" })).toBe(
      "/analytics/accounts/42/avatar",
    );
    expect(shareAvatarUrl({ id: 42, avatar: null })).toBeNull();
  });

  it("builds a social-sized full-canvas chart from the report data", async () => {
    const svg = await buildShareChartSvg(image);

    expect(svg).toContain('width="1200" height="630"');
    expect(svg).toContain('viewBox="0 0 1200 630"');
    expect(svg).toContain("share-chart-fill");
    expect(svg).toContain("#71717A");
    expect(svg).not.toContain("NaN");
  });

  it("safely renders user-controlled labels and rejects an unsafe chart color", async () => {
    const svg = await buildShareChartSvg({
      ...image,
      accountName: '<script>alert("no")</script>',
      platformName: "Made > elsewhere",
      color: 'red" onload="alert(1)',
    });

    expect(svg).not.toContain("<script>");
    expect(svg).toContain("#71717a");
    expect(svg).not.toContain("onload=");
  });

  it("embeds an account avatar in the generated image", async () => {
    const avatarUrl =
      "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=";

    const svg = await buildShareChartSvg({ ...image, avatarUrl });

    expect(svg).toContain(avatarUrl);
  });

  it("creates a predictable, upload-friendly filename", () => {
    expect(shareChartFileName(image)).toBe("zilfu-views-2026-07-31.png");
  });

  it("keeps a valid full canvas when the selected range has no readings", async () => {
    const svg = await buildShareChartSvg({ ...image, metricValue: "0", values: [null, null] });

    expect(svg).toContain('width="1200" height="630"');
    expect(svg).not.toContain("NaN");
  });
});
