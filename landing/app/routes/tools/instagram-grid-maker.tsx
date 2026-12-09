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
import { Toggle } from "@zilfu/ui/toggle";
import { ToggleGroup, ToggleGroupItem } from "@zilfu/ui/toggle-group";
import { cn } from "@zilfu/ui/utils";
import { Download, Grid3x3, Lock } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { Link } from "react-router";
import { FinalCta } from "~/components/final-cta";
import { openGraphImage, siteOrigin } from "~/lib/meta";

const pageTitle = "Free Instagram Grid Maker — Split Photos Into 3×3, 3×2 & Carousel Tiles | Zilfu";

const description =
  "Split one photo into perfectly sized Instagram grid tiles (3×3, 3×2, 3×1) or seamless carousel slides — live profile preview, 3:4 grid-safe overlay, tiles numbered in posting order. Free, no signup, your photo never leaves your browser.";

const url = `${siteOrigin}/tools/instagram-grid-maker`;

const image = openGraphImage("/tools/instagram-grid-maker");

const related = [
  {
    slug: "image-resizer",
    name: "Image Resizer",
    summary:
      "Resize one image for every network — crop with a focal point or fit with a blurred background. Nothing gets uploaded.",
  },
  {
    slug: "social-media-image-sizes",
    name: "Social Media Image Sizes",
    summary:
      "The 2026 cheat sheet: every post, story, profile, and cover dimension for all eight major platforms.",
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
          { "@type": "ListItem", position: 3, name: "Instagram Grid Maker", item: url },
        ],
      },
    },
  ];
}

const layouts = [
  { id: "grid-3x3", label: "Grid 3×3", columns: 3, rows: 3, type: "grid" },
  { id: "grid-3x2", label: "Grid 3×2", columns: 3, rows: 2, type: "grid" },
  { id: "grid-3x1", label: "Grid 3×1", columns: 3, rows: 1, type: "grid" },
  { id: "carousel-3", label: "Carousel ×3", columns: 3, rows: 1, type: "carousel" },
  { id: "carousel-2", label: "Carousel ×2", columns: 2, rows: 1, type: "carousel" },
] as const;

const tiles = [
  { id: "square", label: "Square · 1080×1080", width: 1080, height: 1080 },
  { id: "portrait", label: "Portrait · 1080×1350", width: 1080, height: 1350 },
] as const;

// The profile grid has previewed posts at 3:4 since early 2025.
const gridPreviewRatio = 3 / 4;

const maxDimension = 4096;

type Source = {
  bitmap: CanvasImageSource;
  width: number;
  height: number;
  fileName: string;
  baseName: string;
  original: string;
};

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

function ordinal(n: number) {
  const tens = n % 100;

  if (n % 10 === 1 && tens !== 11) {
    return `${n}st`;
  }

  if (n % 10 === 2 && tens !== 12) {
    return `${n}nd`;
  }

  if (n % 10 === 3 && tens !== 13) {
    return `${n}rd`;
  }

  return `${n}th`;
}

function GridMaker() {
  const fileInput = useRef<HTMLInputElement>(null);
  const previews = useRef<(HTMLCanvasElement | null)[]>([]);
  const [source, setSource] = useState<Source | null>(null);
  const [over, setOver] = useState(false);
  const [layoutId, setLayoutId] = useState<(typeof layouts)[number]["id"]>("grid-3x3");
  const [tileId, setTileId] = useState<(typeof tiles)[number]["id"]>("square");
  const [overlay, setOverlay] = useState(false);

  const layout = layouts.find((item) => {
    return item.id === layoutId;
  })!;

  const tile = tiles.find((item) => {
    return item.id === tileId;
  })!;

  const { columns, rows, type } = layout;
  const total = columns * rows;
  const isGrid = type === "grid";

  // Instagram shows the newest post top-left, so a grid posts bottom-right first.
  const postNumber = (index: number) => {
    return isGrid ? total - index : index + 1;
  };

  const tileLabel = (index: number) => {
    return isGrid ? `post ${ordinal(postNumber(index))}` : `slide ${index + 1}`;
  };

  const order = Array.from({ length: total }, (_, index) => {
    return index;
  }).toSorted((a, b) => {
    return postNumber(a) - postNumber(b);
  });

  const shade = Math.max(0, ((1 - gridPreviewRatio / (tile.width / tile.height)) / 2) * 100);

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

    setSource({
      bitmap,
      width: Math.round(width * scale),
      height: Math.round(height * scale),
      fileName: file.name || "image",
      baseName:
        (file.name || "image")
          .replace(/\.[^.]+$/, "")
          .replace(/[^\w-]+/g, "-")
          .toLowerCase() || "image",
      original: `${width} × ${height} px`,
    });
  };

  // Center-crops the photo to the layout's overall ratio, then cuts tile `index`.
  const drawTile = (canvas: HTMLCanvasElement, index: number, width: number, height: number) => {
    if (!source) {
      return;
    }

    const targetRatio = (columns * tile.width) / (rows * tile.height);
    let crop = { x: 0, y: 0, width: source.width, height: source.height };

    if (source.width / source.height > targetRatio) {
      const cropWidth = source.height * targetRatio;

      crop = { x: (source.width - cropWidth) / 2, y: 0, width: cropWidth, height: source.height };
    } else {
      const cropHeight = source.width / targetRatio;

      crop = { x: 0, y: (source.height - cropHeight) / 2, width: source.width, height: cropHeight };
    }

    const tileWidth = crop.width / columns;
    const tileHeight = crop.height / rows;

    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext("2d")!;

    context.imageSmoothingQuality = "high";
    context.drawImage(
      source.bitmap,
      crop.x + (index % columns) * tileWidth,
      crop.y + Math.floor(index / columns) * tileHeight,
      tileWidth,
      tileHeight,
      0,
      0,
      width,
      height,
    );
  };

  const download = (index: number) => {
    const canvas = document.createElement("canvas");

    drawTile(canvas, index, tile.width, tile.height);

    canvas.toBlob(
      (blob) => {
        if (!blob) {
          return;
        }

        const link = document.createElement("a");

        link.href = URL.createObjectURL(blob);
        link.download = `${source!.baseName}-${isGrid ? "grid-post" : "carousel-slide"}-${postNumber(index)}-of-${total}.jpg`;
        link.click();
        setTimeout(() => {
          URL.revokeObjectURL(link.href);
        }, 10000);
      },
      "image/jpeg",
      0.92,
    );
  };

  useEffect(() => {
    const cellWidth = Math.round(380 / columns);
    const cellHeight = Math.round((cellWidth * tile.height) / tile.width);

    previews.current.slice(0, total).forEach((canvas, index) => {
      if (canvas) {
        drawTile(canvas, index, cellWidth * 2, cellHeight * 2);
      }
    });
  });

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
            aria-label="Upload an image to split"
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
                <Grid3x3 />
              </EmptyMedia>
              <EmptyTitle>Drop an image here</EmptyTitle>
              <EmptyDescription>or click to browse — JPG, PNG, or WebP</EmptyDescription>
            </EmptyHeader>
            <EmptyContent>
              <span className="inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                <Lock className="size-3.5" aria-hidden /> Your photo never leaves your browser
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

        <div className="mb-6 flex flex-wrap gap-x-7 gap-y-4">
          <FieldSet className="gap-0">
            <FieldLegend variant="label">Layout</FieldLegend>
            <ToggleGroup
              type="single"
              variant="outline"
              spacing={2}
              className="flex-wrap"
              value={layoutId}
              onValueChange={(value) => {
                if (value) {
                  setLayoutId(value as (typeof layouts)[number]["id"]);
                }
              }}
            >
              {layouts.map((item) => {
                return (
                  <ToggleGroupItem key={item.id} value={item.id}>
                    {item.label}
                  </ToggleGroupItem>
                );
              })}
            </ToggleGroup>
          </FieldSet>
          <FieldSet className="gap-0">
            <FieldLegend variant="label">Tile size</FieldLegend>
            <ToggleGroup
              type="single"
              variant="outline"
              spacing={2}
              className="flex-wrap"
              value={tileId}
              onValueChange={(value) => {
                if (value) {
                  setTileId(value as (typeof tiles)[number]["id"]);
                }
              }}
            >
              {tiles.map((item) => {
                return (
                  <ToggleGroupItem key={item.id} value={item.id}>
                    {item.label}
                  </ToggleGroupItem>
                );
              })}
            </ToggleGroup>
          </FieldSet>
          {isGrid && (
            <FieldSet className="gap-0">
              <FieldLegend variant="label">Profile preview</FieldLegend>
              <Toggle variant="outline" pressed={overlay} onPressedChange={setOverlay}>
                Show 3:4 grid crop
              </Toggle>
            </FieldSet>
          )}
        </div>

        <div
          className={cn(
            "mx-auto grid gap-0.75 rounded-lg border bg-background/40 p-0.75",
            isGrid ? "max-w-95" : "max-w-140",
          )}
          style={{ gridTemplateColumns: `repeat(${columns}, 1fr)` }}
        >
          {Array.from({ length: total }, (_, index) => {
            return (
              <div key={`${layoutId}-${index}`} className="relative overflow-hidden">
                <canvas
                  ref={(canvas) => {
                    previews.current[index] = canvas;
                  }}
                  className="block h-auto w-full"
                />
                <Badge className="pointer-events-none absolute right-1.5 bottom-1.5 bg-black/55 text-white">
                  {tileLabel(index)}
                </Badge>
                {overlay && isGrid && shade > 0 && (
                  <>
                    <div
                      className="pointer-events-none absolute inset-y-0 left-0 bg-black/45"
                      style={{ width: `${shade}%` }}
                    />
                    <div
                      className="pointer-events-none absolute inset-y-0 right-0 bg-black/45"
                      style={{ width: `${shade}%` }}
                    />
                  </>
                )}
              </div>
            );
          })}
        </div>
        <p className="mt-2.5 text-center text-xs text-muted-foreground">
          {isGrid
            ? `How it'll look on your profile — ${total} tiles of ${tile.width} × ${tile.height} px.`
            : `Swipe order, left to right — ${total} slides of ${tile.width} × ${tile.height} px.`}
        </p>

        <Alert className="mt-5">
          <AlertDescription>
            {isGrid ? (
              <>
                <strong className="font-medium text-foreground">Posting order:</strong> Instagram
                shows your newest post top-left, so publish the tiles in the numbered order —
                bottom-right tile first, top-left tile last — and the picture assembles correctly.
              </>
            ) : (
              <>
                <strong className="font-medium text-foreground">Carousel:</strong> add the slides to
                one post in the numbered order. Instagram shows them edge to edge, so the panorama
                flows seamlessly as people swipe.
              </>
            )}
          </AlertDescription>
        </Alert>

        <div className="mt-5 flex flex-wrap justify-center gap-2">
          {order.map((index) => {
            return (
              <Button
                key={index}
                type="button"
                variant="outline"
                size="sm"
                onClick={() => {
                  download(index);
                }}
              >
                <Download aria-hidden />
                {tileLabel(index)}
              </Button>
            );
          })}
        </div>
        <div className="mt-5 flex justify-center">
          <Button
            type="button"
            onClick={async () => {
              for (const index of order) {
                download(index);
                // Browsers drop rapid-fire downloads; space them out.
                await new Promise((resolve) => {
                  return setTimeout(resolve, 450);
                });
              }
            }}
          >
            Download all {total} {isGrid ? "tiles" : "slides"}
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
            Instagram <span className="text-muted-foreground">grid maker</span>
          </h1>
          <p className="mx-auto mt-6 max-w-2xl text-lg leading-8 text-pretty text-muted-foreground">
            Split one photo into a 3×3, 3×2, or 3×1 puzzle grid — or seamless carousel slides — with
            a live profile preview and every tile numbered in posting order. All in your browser.
          </p>
          <div className="mx-auto mt-12 max-w-4xl sm:mt-16">
            <GridMaker />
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
