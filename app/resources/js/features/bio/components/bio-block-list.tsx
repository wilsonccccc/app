import { Button } from "@zilfu/ui/button";
import {
  EyeIcon,
  EyeOffIcon,
  HeadingIcon,
  ImageIcon,
  LinkIcon,
  MonitorPlayIcon,
  Trash2Icon,
  TypeIcon,
} from "lucide-react";
import { useEffect, useState } from "react";
import type { BioBlock } from "../types";
import { useDeleteBioBlock } from "../use-cases/use-delete-bio-block";
import { useReorderBioBlocks } from "../use-cases/use-reorder-bio-blocks";
import { useToggleBioBlockVisibility } from "../use-cases/use-toggle-bio-block-visibility";
import { arrayMove, SortableList, SortableRow } from "./sortable-list";

const BLOCK_ICONS: Record<string, React.ElementType> = {
  link: LinkIcon,
  header: HeadingIcon,
  text: TypeIcon,
  image: ImageIcon,
  embed: MonitorPlayIcon,
};

function blockLabel(block: BioBlock): string {
  switch (block.type) {
    case "link":
      return (block.content.label as string) || "Untitled link";
    case "header":
      return (block.content.text as string) || "Untitled header";
    case "text":
      return ((block.content.text as string) || "").slice(0, 40) || "Text block";
    case "image":
      return (block.content.alt as string) || "Image";
    case "embed":
      return block.embed ? `${block.embed.provider} embed` : "Embed";
    default:
      return "Block";
  }
}

function contentBlocks(blocks: BioBlock[]): BioBlock[] {
  return blocks
    .filter((b) => {
      return b.type !== "social_icons";
    })
    .toSorted((a, b) => {
      return a.sort_order - b.sort_order;
    });
}

interface Props {
  blocks: BioBlock[];
  onEdit: (block: BioBlock) => void;
}

export function BioBlockList({ blocks, onEdit }: Props) {
  const [items, setItems] = useState<BioBlock[]>(() => {
    return contentBlocks(blocks);
  });

  const { reorder: reorderBlocks } = useReorderBioBlocks();
  const { toggle: toggleVisibility } = useToggleBioBlockVisibility();
  const { remove: deleteBlock } = useDeleteBioBlock();

  useEffect(() => {
    setItems(contentBlocks(blocks));
  }, [blocks]);

  const reorder = (oldIndex: number, newIndex: number) => {
    const next = arrayMove(items, oldIndex, newIndex);

    setItems(next);

    reorderBlocks(
      next.map((b) => {
        return b.id;
      }),
      {
        onError: () => {
          return setItems(contentBlocks(blocks));
        },
      },
    );
  };

  if (items.length === 0) {
    return (
      <p className="py-6 text-center text-sm text-muted-foreground">
        No blocks yet. Add your first block.
      </p>
    );
  }

  return (
    <SortableList
      ids={items.map((b) => {
        return b.id;
      })}
      onReorder={reorder}
      className="flex flex-col gap-2"
    >
      {items.map((block) => {
        const Icon = BLOCK_ICONS[block.type] ?? LinkIcon;

        return (
          <SortableRow
            key={block.id}
            id={block.id}
            className="flex items-center gap-2 rounded-lg border bg-background p-3"
          >
            <Icon className="size-4 shrink-0 text-muted-foreground" />
            <button
              type="button"
              className="flex-1 truncate text-left text-sm"
              onClick={() => {
                return onEdit(block);
              }}
            >
              <span className={block.is_visible ? "" : "opacity-50"}>{blockLabel(block)}</span>
            </button>
            <div className="flex items-center gap-1">
              <Button
                variant="ghost"
                size="icon"
                className="size-7"
                onClick={() => {
                  return toggleVisibility(block);
                }}
              >
                {block.is_visible ? (
                  <EyeIcon className="size-3.5" />
                ) : (
                  <EyeOffIcon className="size-3.5" />
                )}
              </Button>
              <Button
                variant="ghost"
                size="icon"
                className="size-7 text-destructive"
                onClick={() => {
                  return deleteBlock(block);
                }}
              >
                <Trash2Icon className="size-3.5" />
              </Button>
            </div>
          </SortableRow>
        );
      })}
    </SortableList>
  );
}
