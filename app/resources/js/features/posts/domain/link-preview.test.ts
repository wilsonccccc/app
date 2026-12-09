import { describe, expect, it } from "vitest";
import { firstUrl, isPreviewable } from "./link-preview";

describe("firstUrl", () => {
  it("returns null when there is no url", () => {
    expect(firstUrl("just some thoughts")).toBeNull();
    expect(firstUrl("")).toBeNull();
  });

  it("takes the first url when the body has several", () => {
    expect(firstUrl("see https://one.example and https://two.example")).toBe("https://one.example");
  });

  it("finds a url anywhere in the body", () => {
    expect(firstUrl("thoughts below\n\nhttps://example.com/post")).toBe("https://example.com/post");
  });

  it("keeps query strings and fragments", () => {
    expect(firstUrl("https://example.com/p?utm_source=zilfu#top")).toBe(
      "https://example.com/p?utm_source=zilfu#top",
    );
  });

  it("drops punctuation that ends the sentence rather than the url", () => {
    expect(firstUrl("read this: https://example.com/post.")).toBe("https://example.com/post");
    expect(firstUrl("(https://example.com/post)")).toBe("https://example.com/post");
  });

  it("ignores bare domains and other schemes", () => {
    expect(firstUrl("example.com is nice")).toBeNull();
    expect(firstUrl("ftp://example.com/file")).toBeNull();
  });
});

describe("isPreviewable", () => {
  it("accepts a hostname that could resolve", () => {
    expect(isPreviewable("https://vercel.com/blog")).toBe(true);
    expect(isPreviewable("http://sub.example.co.uk/a?b=c")).toBe(true);
  });

  it("holds back the half-typed hostnames a url passes through", () => {
    expect(isPreviewable("https://ver")).toBe(false);
    expect(isPreviewable("https://vercel")).toBe(false);
    expect(isPreviewable("https://vercel.")).toBe(false);
    expect(isPreviewable("https://vercel.c")).toBe(false);
  });

  it("rejects other schemes and malformed urls", () => {
    expect(isPreviewable("ftp://example.com")).toBe(false);
    expect(isPreviewable("not a url")).toBe(false);
  });
});
