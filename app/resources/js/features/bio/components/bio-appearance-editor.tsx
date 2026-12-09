import { XIcon } from "lucide-react";
import { cn } from "@/shared/lib/utils";
import type { BioFontOption, BioPageSettings, BioThemeOption } from "../types";
import { BioThemeSelector } from "./bio-theme-selector";

const HEX_PATTERN = /^#([0-9a-f]{6}|[0-9a-f]{8})$/i;

const CHECKERBOARD: React.CSSProperties = {
  backgroundImage:
    "linear-gradient(45deg, #d4d4d8 25%, transparent 25%), linear-gradient(-45deg, #d4d4d8 25%, transparent 25%), linear-gradient(45deg, transparent 75%, #d4d4d8 75%), linear-gradient(-45deg, transparent 75%, #d4d4d8 75%)",
  backgroundSize: "8px 8px",
  backgroundPosition: "0 0, 0 4px, 4px -4px, -4px 0",
};

const COLOR_FIELDS = [
  { key: "bg", label: "Background" },
  { key: "text", label: "Text" },
  { key: "btn_bg", label: "Button" },
  { key: "btn_text", label: "Button text" },
] as const;

const BUTTON_SHAPES = [
  { value: "sharp", label: "Sharp", preview: "rounded-sm" },
  { value: "rounded", label: "Rounded", preview: "rounded-md" },
  { value: "pill", label: "Pill", preview: "rounded-full" },
] as const;

export interface AppearanceChangeOptions {
  debounce?: boolean;
  persist?: boolean;
}

interface Props {
  settings: BioPageSettings;
  selectedTheme: string;
  themes: BioThemeOption[];
  fonts: BioFontOption[];
  onChange: (next: BioPageSettings, options?: AppearanceChangeOptions) => void;
  onSelectTheme: (theme: string) => void;
}

export function BioAppearanceEditor({
  settings,
  selectedTheme,
  themes,
  fonts,
  onChange,
  onSelectTheme,
}: Props) {
  const setColor = (key: keyof BioPageSettings["colors"], value: string | null) => {
    const next = { ...settings, colors: { ...settings.colors, [key]: value } };
    const isValid = value === null || HEX_PATTERN.test(value);

    onChange(next, { debounce: true, persist: isValid });
  };

  return (
    <div className="flex flex-col gap-7">
      <div>
        <p className="mb-1 text-sm font-medium">Themes</p>
        <p className="mb-3 text-xs text-muted-foreground">
          Starting points — picking one resets the colors and font below.
        </p>
        <BioThemeSelector themes={themes} selected={selectedTheme} onSelect={onSelectTheme} />
      </div>

      <div>
        <p className="mb-3 text-sm font-medium">Colors</p>
        <div className="grid grid-cols-2 gap-2">
          {COLOR_FIELDS.map(({ key, label }) => {
            return (
              <ColorTile
                key={key}
                label={label}
                value={settings.colors[key]}
                onChange={(value) => {
                  return setColor(key, value);
                }}
              />
            );
          })}
          <ColorTile
            label="Button border"
            value={settings.colors.btn_border}
            clearable
            onChange={(value) => {
              return setColor("btn_border", value);
            }}
            onClear={() => {
              return setColor("btn_border", null);
            }}
          />
        </div>
      </div>

      <div>
        <p className="mb-3 text-sm font-medium">Button shape</p>
        <div className="flex gap-2">
          {BUTTON_SHAPES.map((shape) => {
            return (
              <button
                key={shape.value}
                type="button"
                onClick={() => {
                  return onChange({ ...settings, btn_radius: shape.value });
                }}
                className={cn(
                  "flex flex-1 flex-col items-center gap-1.5 rounded-lg border px-3 py-2.5 text-xs transition-colors",
                  settings.btn_radius === shape.value
                    ? "border-primary bg-primary/5"
                    : "border-input hover:bg-muted/50",
                )}
              >
                <span className={cn("h-2.5 w-10 border bg-muted", shape.preview)} />
                {shape.label}
              </button>
            );
          })}
        </div>
      </div>

      <div>
        <p className="mb-3 text-sm font-medium">Font</p>
        <div className="grid grid-cols-2 gap-2">
          {fonts.map((font) => {
            return (
              <button
                key={font.value}
                type="button"
                onClick={() => {
                  return onChange({ ...settings, font: font.value });
                }}
                className={cn(
                  "flex flex-col items-start gap-0.5 rounded-lg border p-3 text-left transition-colors",
                  settings.font === font.value
                    ? "border-primary bg-primary/5"
                    : "border-input hover:bg-muted/50",
                )}
              >
                <span className="text-sm font-medium" style={{ fontFamily: font.family }}>
                  {font.label}
                </span>
                <span className="text-xs text-muted-foreground" style={{ fontFamily: font.family }}>
                  The quick brown fox
                </span>
              </button>
            );
          })}
        </div>
      </div>
    </div>
  );
}

function ColorTile({
  label,
  value,
  clearable = false,
  onChange,
  onClear,
}: {
  label: string;
  value: string | null;
  clearable?: boolean;
  onChange: (value: string) => void;
  onClear?: () => void;
}) {
  const isSet = value !== null;

  return (
    <div className="group relative flex items-center gap-2.5 rounded-lg border p-2 transition-colors hover:bg-muted/40">
      <span
        className="relative size-9 shrink-0 overflow-hidden rounded-full border shadow-xs"
        style={CHECKERBOARD}
      >
        {isSet ? (
          <span className="absolute inset-0" style={{ backgroundColor: value }} />
        ) : (
          <span className="absolute inset-0 bg-background">
            <span className="absolute top-1/2 left-1/2 h-px w-[140%] -translate-x-1/2 -translate-y-1/2 -rotate-45 bg-muted-foreground/50" />
          </span>
        )}
        <input
          type="color"
          value={(value ?? "#cccccc").slice(0, 7)}
          onChange={(e) => {
            return onChange(e.target.value);
          }}
          className="absolute inset-0 size-full cursor-pointer opacity-0"
          aria-label={label}
        />
      </span>
      <span className="flex min-w-0 flex-1 flex-col">
        <span className="truncate text-xs font-medium">{label}</span>
        {isSet ? (
          <input
            value={value}
            onChange={(e) => {
              return onChange(e.target.value.trim());
            }}
            className="w-full bg-transparent font-mono text-xs text-muted-foreground uppercase outline-none"
            spellCheck={false}
            aria-label={`${label} hex value`}
          />
        ) : (
          <span className="text-xs text-muted-foreground">None</span>
        )}
      </span>
      {clearable && isSet && (
        <button
          type="button"
          onClick={onClear}
          className="absolute top-1 right-1 hidden rounded p-0.5 text-muted-foreground group-hover:block hover:text-foreground"
          aria-label={`Remove ${label}`}
        >
          <XIcon className="size-3" />
        </button>
      )}
    </div>
  );
}
