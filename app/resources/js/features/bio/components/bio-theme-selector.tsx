import { Checkbox } from "@zilfu/ui/checkbox";
import { Label } from "@zilfu/ui/label";
import { cn } from "@/shared/lib/utils";
import type { BioThemeOption } from "../types";

interface Props {
  themes: BioThemeOption[];
  selected: string;
  onSelect: (theme: string) => void;
}

export function BioThemeSelector({ themes, selected, onSelect }: Props) {
  return (
    <div className="grid grid-cols-2 gap-2">
      {themes.map((theme) => {
        const isSelected = selected === theme.value;
        const { colors } = theme.settings;

        return (
          <Label
            key={theme.value}
            className={cn(
              "flex cursor-pointer items-center gap-2 rounded-lg border p-2.5 transition-colors",
              isSelected ? "border-primary bg-primary/5" : "border-input bg-transparent",
            )}
          >
            <Checkbox
              checked={isSelected}
              onCheckedChange={() => {
                return onSelect(theme.value);
              }}
            />
            <div className="flex min-w-0 flex-col items-start text-left">
              <span className="text-sm leading-tight font-medium">{theme.label}</span>
              <span className="text-xs text-muted-foreground">{theme.description}</span>
            </div>
            <div
              className="ml-auto flex h-8 w-8 shrink-0 items-center justify-center rounded-md border"
              style={{ backgroundColor: colors.bg }}
            >
              <div
                className="h-1.5 w-4 rounded-full"
                style={{
                  backgroundColor: colors.btn_bg,
                  border: colors.btn_border ? `1px solid ${colors.btn_border}` : undefined,
                }}
              />
            </div>
          </Label>
        );
      })}
    </div>
  );
}
