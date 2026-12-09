import { UserIcon } from "lucide-react";
import { platformIcon } from "../domain/social-platforms";
import type { BioBlock, BioFontOption, BioPageSettings } from "../types";
import "../../../../css/bio-surface.css";

const BUTTON_RADIUS: Record<BioPageSettings["btn_radius"], string> = {
  sharp: "0.25rem",
  rounded: "0.75rem",
  pill: "9999px",
};

interface Props {
  title: string;
  description: string;
  avatar: string | null;
  settings: BioPageSettings;
  blocks: BioBlock[];
  fonts: BioFontOption[];
}

export function BioPreview({ title, description, avatar, settings, blocks, fonts }: Props) {
  const { colors } = settings;

  const font = fonts.find((f) => {
    return f.value === settings.font;
  });

  const style = {
    "--bio-bg": colors.bg,
    "--bio-text": colors.text,
    "--bio-btn-bg": colors.btn_bg,
    "--bio-btn-text": colors.btn_text,
    "--bio-btn-border": colors.btn_border ? `1px solid ${colors.btn_border}` : "none",
    "--bio-btn-radius": BUTTON_RADIUS[settings.btn_radius],
    "--bio-font": font?.family ?? "'Inter', system-ui, sans-serif",
  } as React.CSSProperties;

  const visibleBlocks = [...blocks]
    .filter((block) => {
      return block.is_visible;
    })
    .toSorted((a, b) => {
      return a.sort_order - b.sort_order;
    });

  const socialBlocks = visibleBlocks.filter((block) => {
    return block.type === "social_icons";
  });

  const contentBlocks = visibleBlocks.filter((block) => {
    return block.type !== "social_icons";
  });

  return (
    <div className="mx-auto w-full max-w-lg overflow-hidden rounded-xl border shadow-sm">
      <div className="bio-surface h-[calc(100vh-8rem)] overflow-y-auto" style={style}>
        <div className="bio-container">
          <div className="bio-profile">
            {avatar ? (
              <img src={avatar} alt="" className="bio-avatar" />
            ) : (
              <span className="bio-avatar flex items-center justify-center bg-current/10">
                <UserIcon className="size-6 opacity-40" />
              </span>
            )}
            {(title || description) && (
              <div className="bio-profile-info">
                {title && <h1 className="bio-title">{title}</h1>}
                {description && <p className="bio-description">{description}</p>}
              </div>
            )}
          </div>

          {socialBlocks.map((block) => {
            return <PreviewBlock key={block.id} block={block} />;
          })}

          <div className="bio-blocks">
            {contentBlocks.map((block) => {
              return <PreviewBlock key={block.id} block={block} />;
            })}
          </div>

          <footer className="bio-footer">
            <a
              href="https://zilfu.app"
              onClick={(e) => {
                return e.preventDefault();
              }}
            >
              zilfu.app
            </a>
          </footer>
        </div>
      </div>
    </div>
  );
}

function PreviewBlock({ block }: { block: BioBlock }) {
  switch (block.type) {
    case "link":
      return (
        <a
          className="bio-link"
          href="#"
          onClick={(e) => {
            return e.preventDefault();
          }}
        >
          {(block.content.label as string) || "Untitled link"}
        </a>
      );
    case "header": {
      const size = (block.content.size as string) ?? "h2";

      return <div className={`bio-header bio-header--${size}`}>{block.content.text as string}</div>;
    }

    case "text":
      return <div className="bio-text">{block.content.text as string}</div>;
    case "image": {
      if (!block.image_url) {
        return null;
      }

      return (
        <img
          src={block.image_url}
          alt={(block.content.alt as string) ?? ""}
          className="bio-image"
          loading="lazy"
        />
      );
    }

    case "embed": {
      if (!block.embed) {
        return null;
      }

      return (
        <div className={`bio-embed${block.embed.aspect ? " bio-embed-video" : ""}`}>
          <iframe
            src={block.embed.src}
            height={block.embed.height ?? undefined}
            title={`${block.embed.provider} embed`}
            loading="lazy"
            allow="accelerometer; autoplay; clipboard-write; encrypted-media; fullscreen; gyroscope; picture-in-picture"
            allowFullScreen
            referrerPolicy="strict-origin-when-cross-origin"
          />
        </div>
      );
    }

    case "social_icons": {
      const links = (block.content.links as { platform: string; url: string }[] | undefined) ?? [];

      if (links.length === 0) {
        return null;
      }

      return (
        <div className="bio-social-icons">
          {links.map((link, index) => {
            const Icon = platformIcon(link.platform);

            return (
              <a
                key={`${link.platform}-${index}`}
                href="#"
                onClick={(e) => {
                  return e.preventDefault();
                }}
                className="bio-social-icon"
                aria-label={link.platform}
              >
                <Icon />
              </a>
            );
          })}
        </div>
      );
    }

    default:
      return null;
  }
}
