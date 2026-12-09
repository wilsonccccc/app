import { router, useForm } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Field, FieldError, FieldLabel } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { Switch } from "@zilfu/ui/switch";
import { ImageIcon, Trash2Icon, UploadIcon } from "lucide-react";
import { useRef } from "react";
import {
  OrganizationSettingsPage,
  ReportBrandPreview,
  SettingsPanel,
  TimezonePicker,
} from "@/features/settings";
import { AppLayout } from "@/layouts/app-layout";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";

interface Branding {
  name: string;
  logo_url: string | null;
  accent: string | null;
  footer: string | null;
  hide_zilfu: boolean;
}

interface Props {
  branding: Branding;
  timezone: string;
  can_manage_organization: boolean;
  can_view_members: boolean;
}

const DEFAULT_ACCENT = "#4f46e5";

const PRESET_ACCENTS = [
  "#4f46e5",
  "#0f766e",
  "#b91c1c",
  "#c2410c",
  "#7c3aed",
  "#0369a1",
  "#15803d",
  "#18181b",
];

const onPickLogo = (file: File | undefined) => {
  if (!file) {
    return;
  }

  router.post(
    "/settings/organization/logo",
    { file },
    { forceFormData: true, preserveScroll: true },
  );
};

function OrganizationSettings({
  branding,
  timezone,
  can_manage_organization,
  can_view_members,
}: Props) {
  const fileInput = useRef<HTMLInputElement>(null);

  /* One form for the whole page. The name is a column and the rest is a jsonb
     blob, but that is storage, not something the reader should have to know
     when deciding which Save button applies to what. */
  const form = useForm({
    name: branding.name,
    timezone,
    accent: branding.accent ?? DEFAULT_ACCENT,
    footer: branding.footer ?? "",
    hide_zilfu: branding.hide_zilfu,
  });

  const onSubmit = useFormSubmission(() => {
    form.put("/settings/organization", { preserveScroll: true });
  });

  return (
    <OrganizationSettingsPage
      active="details"
      description="Your agency or company, and the brand every client report is presented under."
      canManageOrganization={can_manage_organization}
      canViewMembers={can_view_members}
    >
      {/**
       * Forms on the left, a live preview of what they produce on the right —
       * the same split the bio editor uses, for the same reason: this page
       * configures something the reader never otherwise sees, because the one
       * artefact it shapes goes to a client.
       */}
      {/* No `items-start`: it collapses the preview column to its own height,
          which leaves `sticky` nothing to travel within. */}
      <div className="flex flex-col gap-6 lg:flex-row lg:gap-8">
        {/**
         * One form wraps every section. The logo block inside it uploads on its
         * own — a file cannot wait for a Save that might never come — so its
         * controls are type="button" and post separately.
         */}
        <form onSubmit={onSubmit} className="flex min-w-0 flex-1 flex-col gap-6">
          {/* Two short panels on one row where there is room for them, so the
              brand controls below start above the fold rather than under a
              column of half-empty boxes. */}
          <div className="grid gap-6 xl:grid-cols-2">
            <SettingsPanel
              title="Details"
              description="Every workspace you own belongs to this organization, and reports fall back to its name when nothing else is set."
            >
              <Field>
                <FieldLabel htmlFor="organization-name">Name</FieldLabel>
                <Input
                  id="organization-name"
                  type="text"
                  placeholder="e.g. Acme Social"
                  value={form.data.name}
                  onChange={(e) => {
                    return form.setData("name", e.target.value);
                  }}
                />
                {form.errors.name && <FieldError>{form.errors.name}</FieldError>}
              </Field>
            </SettingsPanel>

            <SettingsPanel
              title="Logo"
              description="Sits at the top of every shared report, cropped to a square. A PNG with a transparent background works best."
            >
              <div className="flex items-center gap-4">
                <div
                  className={
                    "flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-muted/40 " +
                    (branding.logo_url ? "border" : "border border-dashed")
                  }
                >
                  {branding.logo_url ? (
                    <img
                      src={branding.logo_url}
                      alt="Your logo"
                      className="size-full object-cover"
                    />
                  ) : (
                    <ImageIcon className="size-5 text-muted-foreground" />
                  )}
                </div>
                <div className="flex flex-col items-start gap-2">
                  <div className="flex gap-2">
                    <Button
                      type="button"
                      variant="outline"
                      onClick={() => {
                        return fileInput.current?.click();
                      }}
                    >
                      <UploadIcon className="size-4" />
                      {branding.logo_url ? "Replace" : "Upload"}
                    </Button>
                    {branding.logo_url && (
                      <Button
                        type="button"
                        variant="ghost"
                        onClick={() => {
                          return router.delete("/settings/organization/logo", {
                            preserveScroll: true,
                          });
                        }}
                      >
                        <Trash2Icon className="size-4" />
                        Remove
                      </Button>
                    )}
                  </div>
                  <p className="text-xs text-muted-foreground">PNG, JPG or WebP. Up to 5 MB.</p>
                </div>
                <input
                  ref={fileInput}
                  type="file"
                  accept="image/png,image/jpeg,image/webp,image/gif"
                  className="hidden"
                  onChange={(e) => {
                    onPickLogo(e.target.files?.[0]);
                    e.target.value = "";
                  }}
                />
              </div>
            </SettingsPanel>
          </div>

          <SettingsPanel
            title="Timezone"
            description="Used for scheduling, calendars, and analytics across every workspace in this organization. Already scheduled posts keep their publish times."
          >
            <TimezonePicker
              value={form.data.timezone}
              onChange={(value) => {
                return form.setData("timezone", value);
              }}
            />
            {form.errors.timezone && <FieldError>{form.errors.timezone}</FieldError>}
          </SettingsPanel>

          <SettingsPanel
            title="Report branding"
            description="Applies to every workspace you own. A single workspace can override it from its own settings."
          >
            <div className="flex flex-col gap-5">
              <div className="grid gap-5 2xl:grid-cols-2">
                <Field>
                  <FieldLabel htmlFor="brand-accent">Accent colour</FieldLabel>
                  <div className="flex flex-wrap items-center gap-2">
                    {PRESET_ACCENTS.map((preset) => {
                      return (
                        <button
                          key={preset}
                          type="button"
                          aria-label={`Use ${preset}`}
                          aria-pressed={form.data.accent.toLowerCase() === preset}
                          onClick={() => {
                            return form.setData("accent", preset);
                          }}
                          className={
                            "size-7 rounded-full border-2 transition " +
                            (form.data.accent.toLowerCase() === preset
                              ? "border-foreground"
                              : "border-transparent hover:border-border")
                          }
                          style={{ backgroundColor: preset }}
                        />
                      );
                    })}
                    <div className="ml-1 flex items-center gap-2">
                      <Input
                        id="brand-accent"
                        type="color"
                        aria-label="Custom accent colour"
                        className="h-8 w-10 p-1"
                        value={form.data.accent}
                        onChange={(e) => {
                          return form.setData("accent", e.target.value);
                        }}
                      />
                      <Input
                        aria-label="Accent hex value"
                        type="text"
                        className="h-8 w-28 font-mono text-xs"
                        value={form.data.accent}
                        onChange={(e) => {
                          return form.setData("accent", e.target.value);
                        }}
                      />
                    </div>
                  </div>
                  {form.errors.accent && <FieldError>{form.errors.accent}</FieldError>}
                </Field>

                <Field>
                  <FieldLabel htmlFor="brand-footer">Report footer</FieldLabel>
                  <Input
                    id="brand-footer"
                    type="text"
                    placeholder="e.g. Questions? hello@acme.social"
                    value={form.data.footer}
                    onChange={(e) => {
                      return form.setData("footer", e.target.value);
                    }}
                  />
                  {form.errors.footer && <FieldError>{form.errors.footer}</FieldError>}
                </Field>
              </div>

              <div className="flex items-center justify-between gap-4 rounded-lg border p-3">
                <div className="flex flex-col gap-0.5">
                  <span className="text-sm font-medium">Hide Zilfu branding</span>
                  <span className="text-xs text-muted-foreground">
                    Removes the “Powered by” line from the bottom of shared reports.
                  </span>
                </div>
                <Switch
                  checked={form.data.hide_zilfu}
                  onCheckedChange={(checked) => {
                    return form.setData("hide_zilfu", checked);
                  }}
                  aria-label="Hide Zilfu branding"
                />
              </div>
            </div>
          </SettingsPanel>

          <div className="flex items-center gap-3">
            <Button type="submit" disabled={form.processing}>
              Save changes
            </Button>
            {form.isDirty && <span className="text-xs text-muted-foreground">Unsaved changes</span>}
          </div>
        </form>

        <div className="w-full lg:w-[380px] lg:shrink-0">
          <div className="flex flex-col gap-3 lg:sticky lg:top-[calc(5rem+var(--app-banner-h,0px))]">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
              Preview
            </p>
            <ReportBrandPreview
              name={form.data.name}
              logoUrl={branding.logo_url}
              accent={form.data.accent}
              footer={form.data.footer}
              hideZilfu={form.data.hide_zilfu}
            />
            <p className="text-xs text-muted-foreground">
              An example of the report header your clients open. Real figures come from the accounts
              each report covers.
            </p>
          </div>
        </div>
      </div>
    </OrganizationSettingsPage>
  );
}

OrganizationSettings.layout = (page: React.ReactNode) => {
  return <AppLayout title="Organization">{page}</AppLayout>;
};

export default OrganizationSettings;
