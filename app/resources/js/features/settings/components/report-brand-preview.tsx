interface Props {
  name: string;
  logoUrl: string | null;
  accent: string;
  footer: string;
  hideZilfu: boolean;
}

/**
 * What the brand fields actually produce, mirroring the header and footer of
 * `resources/views/reports/show.blade.php`.
 *
 * A branding form with no preview asks the reader to hold a colour, a logo and
 * a footer line in their head and imagine the page they combine into — on the
 * one artefact in the product that a client sees and the agency does not
 * re-open. It is deliberately a static mock rather than an iframe of a real
 * report: a report needs a link, and the brand has to be editable before the
 * first one exists.
 */
export function ReportBrandPreview({ name, logoUrl, accent, footer, hideZilfu }: Props) {
  return (
    <div className="overflow-hidden rounded-xl border bg-card shadow-xs">
      <div className="bg-white p-5 text-[#18181b]">
        <div
          className="flex items-start justify-between gap-4 border-b-2 pb-3"
          style={{ borderColor: accent }}
        >
          <div className="min-w-0">
            <div className="flex items-center gap-2">
              {logoUrl && (
                <img src={logoUrl} alt="" className="size-7 shrink-0 rounded object-cover" />
              )}
              <p className="truncate text-sm font-semibold">{name || "Your organization"}</p>
            </div>
            <p className="mt-1 truncate text-base font-semibold tracking-tight">
              Client Co — social performance
            </p>
          </div>
          <div className="shrink-0 text-right text-[10px] leading-tight text-[#71717a]">
            <span className="block text-xs font-semibold text-[#18181b]">1 – 31 Mar 2026</span>
            Client Co
          </div>
        </div>

        <div className="mt-4 grid grid-cols-3 gap-2">
          {[
            { label: "Reach", value: "27,590" },
            { label: "Interactions", value: "1,785" },
            { label: "Engagement", value: "6.47%" },
          ].map((tile) => {
            return (
              <div key={tile.label} className="rounded-md border border-[#e4e4e7] px-2 py-1.5">
                <p className="text-[9px] tracking-wide text-[#71717a] uppercase">{tile.label}</p>
                <p className="text-sm font-semibold tabular-nums">{tile.value}</p>
              </div>
            );
          })}
        </div>

        <svg viewBox="0 0 240 44" className="mt-3 h-11 w-full" role="presentation">
          <path
            d="M0 36 L40 30 L80 33 L120 18 L160 22 L200 8 L240 12"
            fill="none"
            stroke={accent}
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
          />
        </svg>

        <div className="mt-3 border-t pt-2 text-[10px] text-[#71717a]">
          {footer || `Prepared by ${name || "your organization"}.`}
          {!hideZilfu && " Powered by Zilfu."}
        </div>
      </div>
    </div>
  );
}
