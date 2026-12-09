import { Button } from "@zilfu/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@zilfu/ui/dialog";
import { CheckIcon, CopyIcon, DownloadIcon, LoaderCircleIcon, Share2Icon } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { toast } from "sonner";
import {
  buildShareChartSvg,
  downloadFile,
  renderShareChartPng,
  type ShareChartImageInput,
} from "../domain/share-image";

export function ShareChartDialog({ image }: { image: ShareChartImageInput }) {
  const [open, setOpen] = useState(false);
  const [busyAction, setBusyAction] = useState<"copy" | "download" | null>(null);
  const [copied, setCopied] = useState(false);
  const [preview, setPreview] = useState<string | null>(null);
  const copiedTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    if (!open) {
      return;
    }

    let cancelled = false;

    setPreview(null);

    buildShareChartSvg(image)
      .then((svg) => {
        if (!cancelled) {
          setPreview(`data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`);
        }
      })
      .catch(() => {
        if (!cancelled) {
          toast.error("Couldn’t create the image preview. Please try again.");
        }
      });

    return () => {
      cancelled = true;
    };
  }, [image, open]);

  useEffect(() => {
    return () => {
      if (copiedTimer.current) {
        clearTimeout(copiedTimer.current);
      }
    };
  }, []);

  const createImage = async (): Promise<File | null> => {
    try {
      return await renderShareChartPng(image);
    } catch {
      toast.error("Couldn’t create the image. Please try again.");

      return null;
    }
  };

  const onCopy = async () => {
    setCopied(false);
    setBusyAction("copy");
    const file = await createImage();

    if (!file) {
      setBusyAction(null);

      return;
    }

    try {
      if (!navigator.clipboard?.write || typeof ClipboardItem === "undefined") {
        downloadFile(file);
        toast.info("This browser can’t copy images, so the PNG was downloaded instead.");

        return;
      }

      await navigator.clipboard.write([new ClipboardItem({ "image/png": file })]);
      setCopied(true);

      if (copiedTimer.current) {
        clearTimeout(copiedTimer.current);
      }

      copiedTimer.current = setTimeout(() => {
        return setCopied(false);
      }, 1800);
      toast.success("Image copied — paste it into your social post.");
    } catch {
      downloadFile(file);
      toast.error("Couldn’t copy the image, so the PNG was downloaded instead.");
    } finally {
      setBusyAction(null);
    }
  };

  const onDownload = async () => {
    setBusyAction("download");

    try {
      const file = await createImage();

      if (file) {
        downloadFile(file);
        toast.success("Image downloaded.");
      }
    } finally {
      setBusyAction(null);
    }
  };

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger asChild>
        <button
          type="button"
          aria-label={`Share ${image.metricLabel} chart`}
          className="-m-1 shrink-0 rounded-full p-1 text-muted-foreground/60 transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
          <Share2Icon className="size-3.5" />
        </button>
      </DialogTrigger>

      <DialogContent className="sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>Share this result</DialogTitle>
          <DialogDescription>
            Copy the image into a social post or download the PNG.
          </DialogDescription>
        </DialogHeader>

        <div className="overflow-hidden rounded-xl border bg-[#090a0f] shadow-sm">
          {preview ? (
            <img
              src={preview}
              alt={`Share image preview for ${image.metricLabel}`}
              className="aspect-[1200/630] w-full"
            />
          ) : (
            <div className="flex aspect-[1200/630] w-full items-center justify-center text-muted-foreground">
              <LoaderCircleIcon className="size-5 animate-spin" />
              <span className="sr-only">Creating image preview</span>
            </div>
          )}
        </div>

        <DialogFooter className="flex-row items-center justify-between">
          <Button onClick={onCopy} disabled={busyAction !== null || !preview}>
            {busyAction === "copy" ? (
              <LoaderCircleIcon className="animate-spin" />
            ) : copied ? (
              <CheckIcon />
            ) : (
              <CopyIcon />
            )}
            {copied ? "Copied" : "Copy"}
          </Button>
          <Button variant="outline" onClick={onDownload} disabled={busyAction !== null || !preview}>
            {busyAction === "download" ? (
              <LoaderCircleIcon className="animate-spin" />
            ) : (
              <DownloadIcon />
            )}
            Download
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
