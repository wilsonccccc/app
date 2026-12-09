import { Button } from "@zilfu/ui/button";
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from "@zilfu/ui/dialog";
import { Field, FieldContent, FieldGroup, FieldLabel } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { Label } from "@zilfu/ui/label";
import { RadioGroup, RadioGroupItem } from "@zilfu/ui/radio-group";
import { Textarea } from "@zilfu/ui/textarea";
import { ImageIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import type { BioBlock } from "../types";
import { useSaveBioBlock } from "../use-cases/use-save-bio-block";
import { useUploadBioBlockImage } from "../use-cases/use-upload-bio-block-image";

interface Props {
  type: BioBlock["type"] | null;
  block: BioBlock | null;
  open: boolean;
  onClose: () => void;
}

function getDefaultContent(type: BioBlock["type"]): Record<string, unknown> {
  switch (type) {
    case "link":
      return { label: "", url: "" };
    case "header":
      return { text: "", size: "h2" };
    case "text":
      return { text: "" };
    case "social_icons":
      return { links: [] };
    case "image":
      return { path: "", alt: "", link_url: "" };
    case "embed":
      return { url: "" };
    default:
      return {};
  }
}

function getTypeLabel(type: BioBlock["type"]): string {
  switch (type) {
    case "link":
      return "Link";
    case "header":
      return "Header";
    case "text":
      return "Text";
    case "social_icons":
      return "Social Icons";
    case "image":
      return "Image";
    case "embed":
      return "Embed";
    default:
      return "Block";
  }
}

export function BioBlockEditorDialog({ type, block, open, onClose }: Props) {
  const isEditing = block !== null;

  const effectiveType = type ?? "link";

  const [content, setContent] = useState<Record<string, unknown>>(
    block?.content ?? getDefaultContent(effectiveType),
  );

  const [imageUrl, setImageUrl] = useState<string | null>(null);
  const imageInputRef = useRef<HTMLInputElement>(null);

  const { processing, save: saveBlock } = useSaveBioBlock();
  const { uploading: uploadingImage, upload: uploadImage } = useUploadBioBlockImage();

  useEffect(() => {
    if (open) {
      setContent(block?.content ?? getDefaultContent(effectiveType));
      setImageUrl(block?.image_url ?? null);
    }
  }, [block, type, open]);

  const handleOpen = (isOpen: boolean) => {
    if (!isOpen) {
      onClose();
    }
  };

  const onImageChange = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];

    if (!file) {
      return;
    }

    e.target.value = "";

    const response = await uploadImage(file);

    if (!response) {
      return;
    }

    setContent((current) => {
      return { ...current, path: response.path };
    });
    setImageUrl(response.url);
  };

  const save = () => {
    saveBlock({ block, type: effectiveType, content }, { onFinish: onClose });
  };

  const saveDisabled = processing || uploadingImage || (effectiveType === "image" && !content.path);

  return (
    <Dialog open={open} onOpenChange={handleOpen}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>
            {isEditing ? "Edit" : "Add"} {getTypeLabel(effectiveType)}
          </DialogTitle>
        </DialogHeader>

        <div className="flex flex-col gap-4 py-2">
          {effectiveType === "link" && (
            <FieldGroup>
              <Field>
                <FieldLabel>Label</FieldLabel>
                <FieldContent>
                  <Input
                    placeholder="My Website"
                    value={(content.label as string) ?? ""}
                    onChange={(e) => {
                      return setContent({ ...content, label: e.target.value });
                    }}
                  />
                </FieldContent>
              </Field>
              <Field>
                <FieldLabel>URL</FieldLabel>
                <FieldContent>
                  <Input
                    placeholder="https://example.com"
                    value={(content.url as string) ?? ""}
                    onChange={(e) => {
                      return setContent({ ...content, url: e.target.value });
                    }}
                  />
                </FieldContent>
              </Field>
            </FieldGroup>
          )}

          {effectiveType === "header" && (
            <FieldGroup>
              <Field>
                <FieldLabel>Text</FieldLabel>
                <FieldContent>
                  <Input
                    placeholder="Section title"
                    value={(content.text as string) ?? ""}
                    onChange={(e) => {
                      return setContent({ ...content, text: e.target.value });
                    }}
                  />
                </FieldContent>
              </Field>
              <Field>
                <FieldLabel>Size</FieldLabel>
                <FieldContent>
                  <RadioGroup
                    value={(content.size as string) ?? "h2"}
                    onValueChange={(size) => {
                      return setContent({ ...content, size });
                    }}
                    className="flex gap-4"
                  >
                    {["h1", "h2", "h3"].map((size) => {
                      return (
                        <div key={size} className="flex items-center gap-2">
                          <RadioGroupItem value={size} id={`size-${size}`} />
                          <Label htmlFor={`size-${size}`}>{size.toUpperCase()}</Label>
                        </div>
                      );
                    })}
                  </RadioGroup>
                </FieldContent>
              </Field>
            </FieldGroup>
          )}

          {effectiveType === "text" && (
            <Field>
              <FieldLabel>Text</FieldLabel>
              <FieldContent>
                <Textarea
                  rows={5}
                  placeholder="Write something..."
                  value={(content.text as string) ?? ""}
                  onChange={(e) => {
                    return setContent({ ...content, text: e.target.value });
                  }}
                />
              </FieldContent>
            </Field>
          )}

          {effectiveType === "image" && (
            <FieldGroup>
              <Field>
                <FieldLabel>Image</FieldLabel>
                <FieldContent>
                  <input
                    ref={imageInputRef}
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="hidden"
                    onChange={onImageChange}
                  />
                  <button
                    type="button"
                    onClick={() => {
                      return imageInputRef.current?.click();
                    }}
                    disabled={uploadingImage}
                    className="flex min-h-32 w-full items-center justify-center overflow-hidden rounded-lg border border-dashed bg-muted/30 transition-colors hover:bg-muted/60"
                  >
                    {imageUrl ? (
                      <img src={imageUrl} alt="" className="max-h-64 w-full object-cover" />
                    ) : (
                      <span className="flex flex-col items-center gap-1.5 py-6 text-sm text-muted-foreground">
                        <ImageIcon className="size-5" />
                        {uploadingImage ? "Uploading..." : "Click to upload an image"}
                      </span>
                    )}
                  </button>
                </FieldContent>
              </Field>
              <Field>
                <FieldLabel>Alt text</FieldLabel>
                <FieldContent>
                  <Input
                    placeholder="Describe the image"
                    value={(content.alt as string) ?? ""}
                    onChange={(e) => {
                      return setContent({ ...content, alt: e.target.value });
                    }}
                  />
                </FieldContent>
              </Field>
              <Field>
                <FieldLabel>Link (optional)</FieldLabel>
                <FieldContent>
                  <Input
                    placeholder="https://example.com"
                    value={(content.link_url as string) ?? ""}
                    onChange={(e) => {
                      return setContent({ ...content, link_url: e.target.value || null });
                    }}
                  />
                </FieldContent>
              </Field>
            </FieldGroup>
          )}

          {effectiveType === "embed" && (
            <Field>
              <FieldLabel>URL</FieldLabel>
              <FieldContent>
                <Input
                  placeholder="https://www.youtube.com/watch?v=..."
                  value={(content.url as string) ?? ""}
                  onChange={(e) => {
                    return setContent({ ...content, url: e.target.value });
                  }}
                />
                <p className="text-xs text-muted-foreground">
                  Paste a YouTube, Vimeo, Spotify, or SoundCloud link.
                </p>
              </FieldContent>
            </Field>
          )}
        </div>

        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            Cancel
          </Button>
          <Button onClick={save} disabled={saveDisabled}>
            {isEditing ? "Save" : "Add Block"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
