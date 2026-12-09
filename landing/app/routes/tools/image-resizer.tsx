import { Alert, AlertDescription } from "@zilfu/ui/alert";
import { Badge } from "@zilfu/ui/badge";
import { Button } from "@zilfu/ui/button";
import { Card, CardContent } from "@zilfu/ui/card";
import {
  Empty,
  EmptyContent,
  EmptyDescription,
  EmptyHeader,
  EmptyMedia,
  EmptyTitle,
} from "@zilfu/ui/empty";
import { FieldLegend, FieldSet } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { Label } from "@zilfu/ui/label";
import { ToggleGroup, ToggleGroupItem } from "@zilfu/ui/toggle-group";
import { cn } from "@zilfu/ui/utils";
import { Download, ImageUp, Lock } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { imageSizes } from "~/data/image-sizes";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Free Social Media Image Resizer — Instagram, X, LinkedIn & More | Zilfu";

const description =
  "Resize any image for Instagram (1080×1080, 1080×1350, stories), X, Facebook, LinkedIn, Pinterest, TikTok, and YouTube — crop with a draggable focal point or fit with a blurred background, export JPEG/PNG/WebP. Free, no signup, your image never leaves your browser.";

const url = `${siteOrigin}/tools/image-resizer`;

const image = openGraphImage("/tools/image-resizer");

const related = [
  {
    slug: "social-media-image-sizes",
    name: "Social Media Image Sizes",
    summary:
      "The 2026 cheat sheet: every post, story, profile, and cover dimension for all eight major platforms.",
  },
  {
    slug: "instagram-grid-maker",
    name: "Instagram Grid Maker",
    summary:
      "Split a photo into a 3×3, 3×2, or 3×1 puzzle grid or carousel slides, with a live profile preview and posting order built in.",
  },
  {
    slug: "instagram-font-generator",
    name: "Instagram Font Generator",
    summary:
      "Turn plain text into 𝐛𝐨𝐥𝐝, 𝘪𝘵𝘢𝘭𝘪𝘤, 𝓈𝒸𝓇𝒾𝓅𝓉, and 20+ fancy styles for bios, captions, and comments. Copy-paste ready.",
  },
];

export function meta() {
  return [
    { title: pageTitle },
    { name: "description", content: description },
    { name: "robots", content: "index,follow" },
    { tagName: "link", rel: "canonical", href: url },
    { property: "og:title", content: pageTitle },
    { property: "og:description", content: description },
    { property: "og:type", content: "website" },
    { property: "og:url", content: url },
    { property: "og:site_name", content: "Zilfu" },
    { property: "og:image", content: image },
    { name: "twitter:card", content: "summary_large_image" },
    { name: "twitter:title", content: pageTitle },
    { name: "twitter:description", content: description },
    { name: "twitter:image", content: image },
    {
      "script:ld+json": {
        "@context": "https://schema.org",
        "@type": "BreadcrumbList",
        itemListElement: [
          { "@type": "ListItem", position: 1, name: "Zilfu", item: `${siteOrigin}/` },
          { "@type": "ListItem", position: 2, name: "Free tools", item: `${siteOrigin}/tools` },
          { "@type": "ListItem", position: 3, name: "Image Resizer", item: url },
        ],
      },
    },
  ];
}

// Presets come from the same data the cheat sheet renders, so the two cannot drift.
const platforms = imageSizes
  .map((platform) => {
    return {
      id: platform.id,
      name: platform.name,
      presets: platform.formats
        .filter((format) => {
          return format.preset && format.width;
        })
        .map((format, index) => {
          return {
            key: `${platform.id}-${index}`,
            platform: platform.id,
            format: format.format,
            label: `${platform.name} ${format.format}`,
            width: format.width!,
            height: format.height!,
          };
        }),
    };
  })
  .filter((platform) => {
    return platform.presets.length > 0;
  });

const presets = platforms.flatMap((platform) => {
  return platform.presets;
});

type Preset = (typeof presets)[number];

type Source = {
  bitmap: CanvasImageSource;
  width: number;
  height: number;
  original: string;
  fileName: string;
  baseName: string;
};

const maxDimension = 4096;

const previewDimension = 640;

async function decode(file: File): Promise<ImageBitmap | HTMLImageElement> {
  try {
    return await createImageBitmap(file, { imageOrientation: "from-image" });
  } catch {
    return await new Promise((resolve, reject) => {
      const img = new Image();

      img.addEventListener("load", () => {
        resolve(img);
      });
      img.addEventListener("error", reject);
      img.src = URL.createObjectURL(file);
    });
  }
}

function clamp(value: number, min: number, max: number) {
  return Math.min(Math.max(value, min), max);
}

function Resizer() {
  const fileInput = useRef<HTMLInputElement>(null);
  const sourceCanvas = useRef<HTMLCanvasElement>(null);
  const outputCanvas = useRef<HTMLCanvasElement>(null);
  const dragging = useRef(false);
  const [source, setSource] = useState<Source | null>(null);
  const [over, setOver] = useState(false);
  const [selected, setSelected] = useState(["instagram-0", "instagram-1", "instagram-2"]);
  const [activeKey, setActiveKey] = useState("instagram-0");
  const [focal, setFocal] = useState({ x: 0.5, y: 0.5 });
  const [mode, setMode] = useState<"crop" | "fit">("crop");
  const [fill, setFill] = useState<"blur" | "solid">("blur");
  const [color, setColor] = useState("#ffffff");
  const [format, setFormat] = useState<"jpeg" | "png" | "webp">("jpeg");
  const [quality, setQuality] = useState(90);

  const chosen = presets.filter((preset) => {
    return selected.includes(preset.key);
  });

  const active =
    chosen.find((preset) => {
      return preset.key === activeKey;
    }) ?? chosen[0];

  const load = async (file: File | undefined) => {
    if (!file || !file.type.startsWith("image/")) {
      return;
    }

    const decoded = await decode(file);
    const width = "naturalWidth" in decoded ? decoded.naturalWidth : decoded.width;
    const height = "naturalHeight" in decoded ? decoded.naturalHeight : decoded.height;
    const scale = Math.min(1, maxDimension / Math.max(width, height));
    let bitmap: CanvasImageSource = decoded;

    if (scale < 1) {
      const capped = document.createElement("canvas");

      capped.width = Math.round(width * scale);
      capped.height = Math.round(height * scale);
      capped.getContext("2d")!.drawImage(decoded, 0, 0, capped.width, capped.height);
      bitmap = capped;
    }

    const workWidth = scale < 1 ? Math.round(width * scale) : width;
    const workHeight = scale < 1 ? Math.round(height * scale) : height;

    setSource({
      bitmap,
      width: workWidth,
      height: workHeight,
      original:
        `${width} × ${height} px` + (scale < 1 ? ` (working at ${workWidth} × ${workHeight})` : ""),
      fileName: file.name || "image",
      baseName:
        (file.name || "image")
          .replace(/\.[^.]+$/, "")
          .replace(/[^\w-]+/g, "-")
          .toLowerCase() || "image",
    });
    setFocal({ x: 0.5, y: 0.5 });
  };

  const draw = (canvas: HTMLCanvasElement, preset: Preset) => {
    if (!source) {
      return;
    }

    const { bitmap, width, height } = source;

    canvas.width = preset.width;
    canvas.height = preset.height;
    const context = canvas.getContext("2d")!;

    context.imageSmoothingQuality = "high";

    if (mode === "crop") {
      const scale = Math.max(preset.width / width, preset.height / height);
      const cropWidth = preset.width / scale;
      const cropHeight = preset.height / scale;
      const x = clamp(focal.x * width - cropWidth / 2, 0, width - cropWidth);
      const y = clamp(focal.y * height - cropHeight / 2, 0, height - cropHeight);

      context.drawImage(bitmap, x, y, cropWidth, cropHeight, 0, 0, preset.width, preset.height);

      return;
    }

    if (format === "jpeg") {
      context.fillStyle = "#ffffff";
      context.fillRect(0, 0, preset.width, preset.height);
    }

    if (fill === "solid") {
      context.fillStyle = color;
      context.fillRect(0, 0, preset.width, preset.height);
    } else {
      const cover = Math.max(preset.width / width, preset.height / height) * 1.08;

      context.filter = `blur(${Math.round(Math.max(preset.width, preset.height) / 36)}px)`;
      context.drawImage(
        bitmap,
        (preset.width - width * cover) / 2,
        (preset.height - height * cover) / 2,
        width * cover,
        height * cover,
      );
      context.filter = "none";
    }

    const fit = Math.min(preset.width / width, preset.height / height);

    context.drawImage(
      bitmap,
      (preset.width - width * fit) / 2,
      (preset.height - height * fit) / 2,
      width * fit,
      height * fit,
    );
  };

  const download = (preset: Preset) => {
    const canvas = document.createElement("canvas");

    draw(canvas, preset);

    canvas.toBlob(
      (blob) => {
        if (!blob) {
          return;
        }

        const link = document.createElement("a");

        link.href = URL.createObjectURL(blob);
        link.download = `${source!.baseName}-${preset.platform}-${preset.width}x${preset.height}.${format === "jpeg" ? "jpg" : format}`;
        link.click();
        setTimeout(() => {
          URL.revokeObjectURL(link.href);
        }, 10000);
      },
      `image/${format}`,
      format === "png" ? undefined : quality / 100,
    );
  };

  useEffect(() => {
    const canvas = sourceCanvas.current;

    if (!source || !canvas) {
      return;
    }

    const scale = Math.min(1, previewDimension / Math.max(source.width, source.height));

    canvas.width = Math.round(source.width * scale);
    canvas.height = Math.round(source.height * scale);
    canvas.getContext("2d")!.drawImage(source.bitmap, 0, 0, canvas.width, canvas.height);
  }, [source]);

  useEffect(() => {
    const canvas = outputCanvas.current;

    if (!canvas) {
      return;
    }

    if (active) {
      draw(canvas, active);
    } else {
      canvas.width = 0;
      canvas.height = 0;
    }
  });

  const moveFocal = (event: React.PointerEvent) => {
    const rect = sourceCanvas.current!.getBoundingClientRect();

    setFocal({
      x: clamp((event.clientX - rect.left) / rect.width, 0, 1),
      y: clamp((event.clientY - rect.top) / rect.height, 0, 1),
    });
  };

  const fileField = (
    <Input
      ref={fileInput}
      type="file"
      accept="image/*"
      hidden
      onChange={(event) => {
        void load(event.target.files?.[0]);
        event.target.value = "";
      }}
    />
  );

  if (!source) {
    return (
      <Card>
        <CardContent>
          <Empty
            role="button"
            tabIndex={0}
            aria-label="Upload an image to resize"
            className={cn(
              "cursor-pointer border-2 transition-colors hover:border-primary/60 hover:bg-muted/30",
              over && "border-primary bg-primary/5",
            )}
            onClick={() => {
              fileInput.current?.click();
            }}
            onKeyDown={(event) => {
              if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                fileInput.current?.click();
              }
            }}
            onDragOver={(event) => {
              event.preventDefault();
              setOver(true);
            }}
            onDragLeave={() => {
              setOver(false);
            }}
            onDrop={(event) => {
              event.preventDefault();
              setOver(false);
              void load(event.dataTransfer.files[0]);
            }}
          >
            <EmptyHeader>
              <EmptyMedia variant="icon">
                <ImageUp />
              </EmptyMedia>
              <EmptyTitle>Drop an image here</EmptyTitle>
              <EmptyDescription>or click to browse — JPG, PNG, or WebP</EmptyDescription>
            </EmptyHeader>
            <EmptyContent>
              <span className="inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                <Lock className="size-3.5" aria-hidden /> Your image never leaves your browser
              </span>
            </EmptyContent>
          </Empty>
          {fileField}
        </CardContent>
      </Card>
    );
  }

  return (
    <Card>
      <CardContent className="text-left">
        {fileField}
        <div className="mb-6 flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
          <span>
            <strong className="font-medium wrap-anywhere text-foreground">{source.fileName}</strong>{" "}
            · {source.original}
          </span>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => {
              fileInput.current?.click();
            }}
          >
            Change image
          </Button>
        </div>

        <FieldSet>
          <FieldLegend variant="label">Target sizes — pick as many as you need</FieldLegend>
          {platforms.map((platform) => {
            return (
              <FieldSet key={platform.id} className="gap-0">
                <FieldLegend variant="label" className="text-muted-foreground">
                  {platform.name}
                </FieldLegend>
                <ToggleGroup
                  type="multiple"
                  variant="outline"
                  spacing={2}
                  className="flex-wrap"
                  value={selected.filter((key) => {
                    return key.startsWith(`${platform.id}-`);
                  })}
                  onValueChange={(keys) => {
                    const added = keys.find((key) => {
                      return !selected.includes(key);
                    });

                    setSelected([
                      ...selected.filter((key) => {
                        return !key.startsWith(`${platform.id}-`);
                      }),
                      ...keys,
                    ]);

                    if (added) {
                      setActiveKey(added);
                    }
                  }}
                >
                  {platform.presets.map((preset) => {
                    return (
                      <ToggleGroupItem key={preset.key} value={preset.key}>
                        {preset.format} · {preset.width}×{preset.height}
                      </ToggleGroupItem>
                    );
                  })}
                </ToggleGroup>
              </FieldSet>
            );
          })}
        </FieldSet>

        <div className="mt-6 flex flex-wrap gap-x-7 gap-y-4">
          <FieldSet className="gap-0">
            <FieldLegend variant="label">Mode</FieldLegend>
            <ToggleGroup
              type="single"
              variant="outline"
              spacing={2}
              className="flex-wrap"
              value={mode}
              onValueChange={(value) => {
                if (value) {
                  setMode(value as "crop" | "fit");
                }
              }}
            >
              <ToggleGroupItem value="crop">Crop to fill</ToggleGroupItem>
              <ToggleGroupItem value="fit">Fit with background</ToggleGroupItem>
            </ToggleGroup>
          </FieldSet>
          {mode === "fit" && (
            <FieldSet className="gap-0">
              <FieldLegend variant="label">Background</FieldLegend>
              <div className="flex flex-wrap items-center gap-2">
                <ToggleGroup
                  type="single"
                  variant="outline"
                  spacing={2}
                  value={fill}
                  onValueChange={(value) => {
                    if (value) {
                      setFill(value as "blur" | "solid");
                    }
                  }}
                >
                  <ToggleGroupItem value="blur">Blurred image</ToggleGroupItem>
                  <ToggleGroupItem value="solid">Solid color</ToggleGroupItem>
                </ToggleGroup>
                <Input
                  type="color"
                  aria-label="Background color"
                  className="size-9 cursor-pointer p-0.5"
                  value={color}
                  onChange={(event) => {
                    setColor(event.target.value);
                    setFill("solid");
                  }}
                />
              </div>
            </FieldSet>
          )}
          <FieldSet className="gap-0">
            <FieldLegend variant="label">Download format</FieldLegend>
            <div className="flex flex-wrap items-center gap-4">
              <ToggleGroup
                type="single"
                variant="outline"
                spacing={2}
                value={format}
                onValueChange={(value) => {
                  if (value) {
                    setFormat(value as "jpeg" | "png" | "webp");
                  }
                }}
              >
                <ToggleGroupItem value="jpeg">JPEG</ToggleGroupItem>
                <ToggleGroupItem value="png">PNG</ToggleGroupItem>
                <ToggleGroupItem value="webp">WebP</ToggleGroupItem>
              </ToggleGroup>
              {format !== "png" && (
                <Label className="font-normal text-muted-foreground">
                  Quality
                  <input
                    type="range"
                    min="50"
                    max="100"
                    className="w-32 accent-primary"
                    value={quality}
                    onChange={(event) => {
                      setQuality(Number(event.target.value));
                    }}
                  />
                  <span className="w-7 tabular-nums">{quality}</span>
                </Label>
              )}
            </div>
          </FieldSet>
        </div>

        <div className="mt-6 grid gap-5 md:grid-cols-2">
          <div>
            <Label className="mb-2">Original</Label>
            <div className="flex justify-center overflow-hidden rounded-lg border bg-background/40">
              <div
                className="relative text-[0px]"
                onPointerDown={(event) => {
                  if (mode !== "crop") {
                    return;
                  }

                  dragging.current = true;
                  event.currentTarget.setPointerCapture(event.pointerId);
                  moveFocal(event);
                }}
                onPointerMove={(event) => {
                  if (dragging.current) {
                    moveFocal(event);
                  }
                }}
                onPointerUp={() => {
                  dragging.current = false;
                }}
                onPointerCancel={() => {
                  dragging.current = false;
                }}
              >
                <canvas ref={sourceCanvas} className="max-h-105 max-w-full" />
                {mode === "crop" && (
                  <div
                    aria-hidden
                    className="absolute size-6 -translate-1/2 cursor-grab touch-none rounded-full border-3 border-white bg-primary shadow-[0_1px_8px_rgba(0,0,0,0.45)]"
                    style={{ left: `${focal.x * 100}%`, top: `${focal.y * 100}%` }}
                  />
                )}
              </div>
            </div>
            <p className="mt-2 text-xs text-muted-foreground">
              {mode === "crop"
                ? "Drag the dot to set the focal point — every crop keeps it in frame."
                : "Fit mode keeps the whole image and fills the rest with the background."}
            </p>
          </div>
          <div>
            <Label className="mb-2">Preview</Label>
            {active && chosen.length > 1 && (
              <ToggleGroup
                type="single"
                variant="outline"
                size="sm"
                spacing={2}
                className="mb-2 flex-wrap"
                aria-label="Preview size"
                value={active.key}
                onValueChange={(value) => {
                  if (value) {
                    setActiveKey(value);
                  }
                }}
              >
                {chosen.map((preset) => {
                  return (
                    <ToggleGroupItem key={preset.key} value={preset.key}>
                      {preset.width}×{preset.height}
                    </ToggleGroupItem>
                  );
                })}
              </ToggleGroup>
            )}
            <div className="flex justify-center overflow-hidden rounded-lg border bg-background/40">
              <canvas ref={outputCanvas} className="max-h-105 max-w-full" />
            </div>
            {active && (
              <p className="mt-2 text-xs text-muted-foreground">
                {active.label} — {active.width} × {active.height} px
              </p>
            )}
          </div>
        </div>

        {chosen.length === 0 && (
          <Alert className="mt-5">
            <AlertDescription>
              Pick at least one target size above to get a preview and downloads.
            </AlertDescription>
          </Alert>
        )}
        <div className="mt-6 flex flex-wrap gap-3">
          <Button
            type="button"
            disabled={!active}
            onClick={() => {
              download(active!);
            }}
          >
            <Download aria-hidden />
            Download this size
          </Button>
          <Button
            type="button"
            variant="outline"
            disabled={!chosen.length}
            onClick={async () => {
              for (const preset of chosen) {
                download(preset);
                // Browsers drop rapid-fire downloads; space them out.
                await new Promise((resolve) => {
                  return setTimeout(resolve, 450);
                });
              }
            }}
          >
            Download all{chosen.length > 1 && ` (${chosen.length})`}
          </Button>
        </div>
      </CardContent>
    </Card>
  );
}

export default function Page() {
  return (
    <>
      <main id="main-content" className="mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
        <section className="pt-16 text-center sm:pt-24">
          <p className="text-sm text-muted-foreground">
            Free tool · No signup · Nothing is uploaded
          </p>
          <h1 className="mx-auto mt-5 max-w-3xl text-5xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">
            Social media <span className="text-muted-foreground">image resizer</span>
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-lg leading-8 text-pretty text-muted-foreground">
            Resize one image for every network — crop with a draggable focal point or fit with a
            blurred background, then download every size you need in one go. It all happens in your
            browser.
          </p>
          <div className="mx-auto mt-12 max-w-4xl sm:mt-16">
            <Resizer />
          </div>
        </section>

        <section className="py-24 sm:py-32" aria-labelledby="more-tools">
          <h2 id="more-tools" className="mb-6 text-xl font-semibold tracking-tight">
            More free tools
          </h2>
          <div className="grid gap-5 md:grid-cols-3">
            {related.map((tool) => {
              return (
                <Link
                  key={tool.slug}
                  to={`/tools/${tool.slug}`}
                  className="group flex h-full flex-col gap-4 rounded-xl border p-6 transition-colors hover:bg-muted/50"
                >
                  <Badge variant="secondary">Free tool</Badge>
                  <h3 className="text-xl leading-7 font-semibold tracking-tight text-pretty group-hover:text-primary">
                    {tool.name}
                  </h3>
                  <p className="text-sm leading-6 text-muted-foreground">{tool.summary}</p>
                </Link>
              );
            })}
          </div>
        </section>
      </main>
      <FinalCta />
    </>
  );
}
