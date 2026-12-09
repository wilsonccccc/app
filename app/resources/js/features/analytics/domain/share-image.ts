export const SHARE_IMAGE_WIDTH = 1200;
export const SHARE_IMAGE_HEIGHT = 630;

export type ShareChartTrend = {
  text: string;
  direction: "up" | "down";
  arrow?: boolean;
};

export type ShareChartImageInput = {
  accountName: string;
  accountHandle: string | null;
  avatarUrl: string | null;
  platformName: string;
  metricLabel: string;
  metricValue: string;
  trend?: ShareChartTrend | null;
  from: string;
  to: string;
  color: string;
  values: Array<number | null>;
  variant: "area" | "line";
};

const avatarDataUrls = new Map<string, Promise<string | null>>();

export function shareAvatarUrl(account: { id: number; avatar: string | null }): string | null {
  return account.avatar ? `/analytics/accounts/${account.id}/avatar` : null;
}

function encodeBase64(buffer: ArrayBuffer): string {
  const bytes = new Uint8Array(buffer);
  let binary = "";

  for (let offset = 0; offset < bytes.length; offset += 0x8000) {
    binary += String.fromCharCode(...bytes.subarray(offset, offset + 0x8000));
  }

  return btoa(binary);
}

async function resolveAvatarDataUrl(url: string | null): Promise<string | null> {
  if (!url || url.startsWith("data:image/")) {
    return url;
  }

  const cached = avatarDataUrls.get(url);

  if (cached) {
    return cached;
  }

  const pending = fetch(url, { credentials: "same-origin" })
    .then(async (response) => {
      if (!response.ok) {
        return null;
      }

      const blob = await response.blob();

      if (!blob.type.startsWith("image/")) {
        return null;
      }

      return `data:${blob.type};base64,${encodeBase64(await blob.arrayBuffer())}`;
    })
    .catch(() => {
      return null;
    });

  avatarDataUrls.set(url, pending);

  return pending;
}

/**
 * Satori and the embedded font files stay outside the Analytics page bundle.
 * They load only when a reader opens a chart's share preview.
 */
export async function buildShareChartSvg(input: ShareChartImageInput): Promise<string> {
  const { renderShareChartSvg } = await import("./share-image-template");
  const avatarUrl = await resolveAvatarDataUrl(input.avatarUrl);

  try {
    return await renderShareChartSvg({ ...input, avatarUrl });
  } catch (error) {
    if (avatarUrl) {
      return renderShareChartSvg({ ...input, avatarUrl: null });
    }

    throw error;
  }
}

export function shareChartFileName(input: ShareChartImageInput): string {
  const metric = input.metricLabel
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-|-$/g, "");

  return `zilfu-${metric || "analytics"}-${input.to}.png`;
}

export async function renderShareChartPng(input: ShareChartImageInput): Promise<File> {
  const svg = await buildShareChartSvg(input);
  const source = URL.createObjectURL(new Blob([svg], { type: "image/svg+xml;charset=utf-8" }));

  try {
    const image = new Image();

    image.decoding = "async";
    image.src = source;
    await image.decode();

    const canvas = document.createElement("canvas");

    canvas.width = SHARE_IMAGE_WIDTH;
    canvas.height = SHARE_IMAGE_HEIGHT;

    const context = canvas.getContext("2d");

    if (!context) {
      throw new Error("This browser cannot render the share image.");
    }

    context.drawImage(image, 0, 0, SHARE_IMAGE_WIDTH, SHARE_IMAGE_HEIGHT);

    const blob = await new Promise<Blob>((resolve, reject) => {
      canvas.toBlob((result) => {
        return result
          ? resolve(result)
          : reject(new Error("This browser could not create the PNG."));
      }, "image/png");
    });

    return new File([blob], shareChartFileName(input), { type: "image/png" });
  } finally {
    URL.revokeObjectURL(source);
  }
}

export function downloadFile(file: File): void {
  const source = URL.createObjectURL(file);
  const link = document.createElement("a");

  link.href = source;
  link.download = file.name;
  link.click();
  URL.revokeObjectURL(source);
}
