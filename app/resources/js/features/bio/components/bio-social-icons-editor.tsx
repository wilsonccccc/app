import { Button } from "@zilfu/ui/button";
import { Input } from "@zilfu/ui/input";
import { Select } from "@zilfu/ui/select";
import { PlusIcon, Trash2Icon } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { platformIcon, platformLabel, SOCIAL_PLATFORMS } from "../domain/social-platforms";
import type { BioBlock } from "../types";
import { useSaveSocialLinks } from "../use-cases/use-save-social-links";
import type { SocialLink } from "../use-cases/use-save-social-links";
import { arrayMove, SortableList, SortableRow } from "./sortable-list";

/** A link paired with a stable client-side id so drag-and-drop tracks it across reorders. */
type LinkItem = SocialLink & { id: number };

/** Email links open the visitor's mail client; everything else is a web URL. */
function buildHref(platform: string, raw: string): string {
  const value = raw.trim();

  if (platform === "email") {
    return `mailto:${value.replace(/^mailto:/i, "")}`;
  }

  return /^https?:\/\//i.test(value) ? value : `https://${value}`;
}

function displayUrl(url: string): string {
  return url.replace(/^mailto:/i, "");
}

interface Props {
  blocks: BioBlock[];
}

export function BioSocialIconsEditor({ blocks }: Props) {
  const { save: saveSocialLinks } = useSaveSocialLinks();

  const socialBlock = blocks.find((b) => {
    return b.type === "social_icons";
  });

  const nextId = useRef(0);

  const withIds = (links: SocialLink[]): LinkItem[] => {
    return links.map((link) => {
      return { ...link, id: nextId.current++ };
    });
  };

  const [items, setItems] = useState<LinkItem[]>(() => {
    return withIds((socialBlock?.content?.links as SocialLink[]) ?? []);
  });

  const [newPlatform, setNewPlatform] = useState("website");
  const [newUrl, setNewUrl] = useState("");
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const block = blocks.find((b) => {
      return b.type === "social_icons";
    });

    setItems(withIds((block?.content?.links as SocialLink[]) ?? []));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [blocks]);

  const NewPlatformIcon = platformIcon(newPlatform);

  const commit = (updated: LinkItem[]) => {
    setItems(updated);
    setError(null);

    const links = updated.map(({ platform, url, account_id }) => {
      return { platform, url, account_id };
    });

    saveSocialLinks(socialBlock, links, {
      onError: (errors) => {
        setError(Object.values(errors)[0] ?? "Could not save social links.");
        setItems(withIds((socialBlock?.content?.links as SocialLink[]) ?? []));
      },
    });
  };

  const addLink = () => {
    if (!newUrl.trim()) {
      return;
    }

    const url = buildHref(newPlatform, newUrl);

    commit([...items, { platform: newPlatform, url, account_id: null, id: nextId.current++ }]);
    setNewUrl("");
  };

  const removeLink = (index: number) => {
    commit(
      items.filter((_, i) => {
        return i !== index;
      }),
    );
  };

  const reorder = (oldIndex: number, newIndex: number) => {
    commit(arrayMove(items, oldIndex, newIndex));
  };

  return (
    <div className="flex flex-col gap-3">
      {items.length > 0 && (
        <SortableList
          ids={items.map((item) => {
            return item.id;
          })}
          onReorder={reorder}
          className="flex flex-col gap-1.5"
        >
          {items.map((item, index) => {
            const Icon = platformIcon(item.platform);

            return (
              <SortableRow
                key={item.id}
                id={item.id}
                className="flex items-center gap-2.5 rounded-lg border bg-background px-2.5 py-1.5"
              >
                <Icon
                  className="size-4 shrink-0 text-muted-foreground"
                  title={platformLabel(item.platform)}
                />
                <span className="min-w-0 flex-1 truncate text-sm text-muted-foreground">
                  {displayUrl(item.url)}
                </span>
                <Button
                  variant="ghost"
                  size="icon"
                  className="size-7 shrink-0 text-destructive"
                  onClick={() => {
                    return removeLink(index);
                  }}
                >
                  <Trash2Icon className="size-3.5" />
                </Button>
              </SortableRow>
            );
          })}
        </SortableList>
      )}

      {items.length === 0 && <p className="text-sm text-muted-foreground">No social links yet.</p>}

      <div className="flex gap-2">
        <Select
          value={newPlatform}
          onValueChange={setNewPlatform}
          aria-label="Platform"
          className="w-fit shrink-0 gap-1.5"
          searchPlaceholder="Search platforms…"
          // The trigger shows the platform's mark alone; the list names it.
          renderValue={() => {
            return <NewPlatformIcon className="size-4" />;
          }}
          options={SOCIAL_PLATFORMS.map((p) => {
            return {
              value: p.id,
              label: p.label,
              icon: <p.icon className="size-4 text-muted-foreground" />,
            };
          })}
        />
        <Input
          type={newPlatform === "email" ? "email" : "text"}
          placeholder={newPlatform === "email" ? "you@example.com" : "https://..."}
          value={newUrl}
          onChange={(e) => {
            return setNewUrl(e.target.value);
          }}
          onKeyDown={(e) => {
            return e.key === "Enter" && addLink();
          }}
          className="flex-1"
        />
        <Button variant="outline" size="icon" onClick={addLink}>
          <PlusIcon className="size-4" />
        </Button>
      </div>

      {error && <p className="text-xs text-destructive">{error}</p>}
    </div>
  );
}
