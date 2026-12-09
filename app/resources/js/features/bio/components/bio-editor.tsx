import { Button } from "@zilfu/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@zilfu/ui/dropdown-menu";
import { Field, FieldContent, FieldError, FieldGroup, FieldLabel } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@zilfu/ui/tabs";
import { Textarea } from "@zilfu/ui/textarea";
import {
  CameraIcon,
  CopyIcon,
  ExternalLinkIcon,
  HeadingIcon,
  ImageIcon,
  LinkIcon,
  MonitorPlayIcon,
  PlusIcon,
  TypeIcon,
  UserIcon,
} from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { PAGE_SHELL_SCROLLER, PageShell } from "@/components/page-shell";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";
import type { Account } from "@/shared/types";
import type { BioBlock, BioFontOption, BioPage, BioPageSettings, BioThemeOption } from "../types";
import { useUpdateBioPage } from "../use-cases/use-update-bio-page";
import { useUpdateBioSettings } from "../use-cases/use-update-bio-settings";
import { useUploadBioAvatar } from "../use-cases/use-upload-bio-avatar";
import { BioAppearanceEditor } from "./bio-appearance-editor";
import type { AppearanceChangeOptions } from "./bio-appearance-editor";
import { BioBlockEditorDialog } from "./bio-block-editor-dialog";
import { BioBlockList } from "./bio-block-list";
import { BioPreview } from "./bio-preview";
import { BioSocialIconsEditor } from "./bio-social-icons-editor";

interface Props {
  bioPage: BioPage;
  accounts: Account[];
  blocks: BioBlock[];
  themes: BioThemeOption[];
  fonts: BioFontOption[];
}

type AddBlockType = BioBlock["type"] | null;

export function BioEditor({ bioPage, blocks, themes, fonts }: Props) {
  const [addingBlockType, setAddingBlockType] = useState<AddBlockType>(null);
  const [editingBlock, setEditingBlock] = useState<BioBlock | null>(null);
  const [copied, setCopied] = useState(false);
  const avatarInputRef = useRef<HTMLInputElement>(null);

  const { update: updateBioPage } = useUpdateBioPage();
  const { uploading: uploadingAvatar, upload: uploadAvatar } = useUploadBioAvatar();

  const [appearance, setAppearance] = useState<BioPageSettings>(bioPage.settings);
  const appearanceTimeout = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    setAppearance(bioPage.settings);
  }, [bioPage.settings]);

  const changeAppearance = (
    next: BioPageSettings,
    { debounce = false, persist = true }: AppearanceChangeOptions = {},
  ) => {
    setAppearance(next);
    if (!persist) {
      return;
    }

    if (appearanceTimeout.current) {
      clearTimeout(appearanceTimeout.current);
    }

    const put = () => {
      return updateBioPage({ settings: next });
    };

    if (debounce) {
      appearanceTimeout.current = setTimeout(put, 400);
    } else {
      put();
    }
  };

  const selectTheme = (theme: string) => {
    const preset = themes.find((t) => {
      return t.value === theme;
    });

    if (preset) {
      setAppearance(preset.settings);
    }

    updateBioPage({ theme });
  };

  const onAvatarChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];

    if (!file) {
      return;
    }

    e.target.value = "";
    uploadAvatar(file);
  };

  const { form: settingsForm, submit: saveSettings } = useUpdateBioSettings(bioPage);
  const onSettingsSave = useFormSubmission(saveSettings);

  const copyUrl = () => {
    navigator.clipboard.writeText(bioPage.public_url);
    setCopied(true);
    setTimeout(() => {
      return setCopied(false);
    }, 2000);
  };

  return (
    <PageShell
      variant="card"
      title="Bio Page"
      description="Your link-in-bio page, edited live against the preview beside it."
      headerClassName="pb-4"
      actions={
        <>
          <span
            className="hidden max-w-72 min-w-0 truncate text-sm text-muted-foreground md:block"
            title={bioPage.public_url}
          >
            {copied ? "Copied to clipboard!" : bioPage.public_url}
          </span>
          <Button type="button" variant="ghost" size="icon-sm" onClick={copyUrl}>
            <CopyIcon className="size-3.5" />
          </Button>
          <Button type="button" variant="ghost" size="icon-sm" asChild>
            <a href={bioPage.public_url} target="_blank" rel="noopener">
              <ExternalLinkIcon className="size-3.5" />
            </a>
          </Button>
          <Button
            variant={bioPage.is_enabled ? "outline" : "default"}
            size="sm"
            onClick={() => {
              return updateBioPage({ is_enabled: !bioPage.is_enabled } as Partial<BioPage>);
            }}
          >
            {bioPage.is_enabled ? "Unpublish" : "Publish"}
          </Button>
        </>
      }
    >
      {/**
       * The one scroll region on the page. The preview sticks against this
       * box rather than the viewport now: the card owns the height, so the
       * offset is measured from the top of the scroll region and no longer has
       * to account for the layout's bar or the banner stack above it.
       */}
      <div className={`${PAGE_SHELL_SCROLLER} px-5`}>
        <div className="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6 pt-6 pb-6 lg:flex-row lg:gap-10">
          {/* Live preview */}
          <div className="hidden lg:block lg:flex-1">
            <div className="sticky top-0">
              <BioPreview
                title={settingsForm.data.title}
                description={settingsForm.data.description}
                avatar={bioPage.avatar}
                settings={appearance}
                blocks={blocks}
                fonts={fonts}
              />
            </div>
          </div>

          {/* Toolbox */}
          <div className="flex w-full flex-col gap-4 lg:w-[400px] lg:shrink-0">
            <Tabs defaultValue="appearance">
              <TabsList className="w-full">
                <TabsTrigger value="appearance">Appearance</TabsTrigger>
                <TabsTrigger value="blocks">Blocks</TabsTrigger>
                <TabsTrigger value="settings">Settings</TabsTrigger>
              </TabsList>

              <TabsContent value="appearance" className="pt-3">
                <BioAppearanceEditor
                  settings={appearance}
                  selectedTheme={bioPage.theme}
                  themes={themes}
                  fonts={fonts}
                  onChange={changeAppearance}
                  onSelectTheme={selectTheme}
                />
              </TabsContent>

              <TabsContent value="blocks" className="flex flex-col gap-7 pt-3">
                <div>
                  <div className="mb-3 flex items-center justify-between">
                    <p className="text-sm font-medium">Blocks</p>
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild>
                        <Button variant="outline" size="sm" className="gap-1.5">
                          <PlusIcon className="size-4" />
                          Add
                        </Button>
                      </DropdownMenuTrigger>
                      <DropdownMenuContent align="end" className="w-48">
                        {(
                          [
                            { type: "link", label: "Link", icon: LinkIcon },
                            { type: "header", label: "Header", icon: HeadingIcon },
                            { type: "text", label: "Text", icon: TypeIcon },
                            { type: "image", label: "Image", icon: ImageIcon },
                            { type: "embed", label: "Embed", icon: MonitorPlayIcon },
                          ] as const
                        ).map(({ type, label, icon: Icon }) => {
                          return (
                            <DropdownMenuItem
                              key={type}
                              onClick={() => {
                                return setAddingBlockType(type);
                              }}
                            >
                              <Icon className="size-4" />
                              {label}
                            </DropdownMenuItem>
                          );
                        })}
                      </DropdownMenuContent>
                    </DropdownMenu>
                  </div>
                  <BioBlockList blocks={blocks} onEdit={setEditingBlock} />
                </div>

                <div>
                  <p className="mb-1 text-sm font-medium">Social icons</p>
                  <p className="mb-3 text-xs text-muted-foreground">
                    Display links to your social profiles on the bio page.
                  </p>
                  <BioSocialIconsEditor blocks={blocks} />
                </div>
              </TabsContent>

              <TabsContent value="settings" className="pt-3">
                <form onSubmit={onSettingsSave} className="flex flex-col gap-7">
                  <div className="flex items-center gap-4">
                    <input
                      ref={avatarInputRef}
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      className="hidden"
                      onChange={onAvatarChange}
                    />
                    <button
                      type="button"
                      onClick={() => {
                        return avatarInputRef.current?.click();
                      }}
                      disabled={uploadingAvatar}
                      className="group relative flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-full border bg-muted transition-colors hover:bg-muted/80"
                    >
                      {bioPage.avatar ? (
                        <img src={bioPage.avatar} alt="" className="size-full object-cover" />
                      ) : (
                        <UserIcon className="size-6 text-muted-foreground" />
                      )}
                      <div className="absolute inset-0 flex items-center justify-center rounded-full bg-black/40 opacity-0 transition-opacity group-hover:opacity-100">
                        <CameraIcon className="size-4 text-white" />
                      </div>
                    </button>
                    <div className="text-sm text-muted-foreground">
                      {uploadingAvatar ? "Uploading..." : "Click to upload avatar"}
                    </div>
                  </div>
                  <FieldGroup>
                    <Field>
                      <FieldLabel>URL</FieldLabel>
                      <FieldContent>
                        <div className="flex flex-1 items-center gap-0">
                          <span className="flex h-9 items-center rounded-l-md border border-r-0 bg-muted px-3 text-sm text-muted-foreground">
                            zilfu.app/u/
                          </span>
                          <Input
                            className="rounded-l-none"
                            value={settingsForm.data.slug}
                            onChange={(e) => {
                              return settingsForm.setData(
                                "slug",
                                e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ""),
                              );
                            }}
                          />
                        </div>
                        <FieldError>{settingsForm.errors.slug}</FieldError>
                      </FieldContent>
                    </Field>
                    <Field>
                      <FieldLabel>Title</FieldLabel>
                      <FieldContent>
                        <Input
                          value={settingsForm.data.title}
                          onChange={(e) => {
                            return settingsForm.setData("title", e.target.value);
                          }}
                        />
                        <FieldError>{settingsForm.errors.title}</FieldError>
                      </FieldContent>
                    </Field>
                    <Field>
                      <FieldLabel>Description</FieldLabel>
                      <FieldContent>
                        <Textarea
                          rows={3}
                          value={settingsForm.data.description}
                          onChange={(e) => {
                            return settingsForm.setData("description", e.target.value);
                          }}
                        />
                        <FieldError>{settingsForm.errors.description}</FieldError>
                      </FieldContent>
                    </Field>
                  </FieldGroup>
                  <Button
                    type="submit"
                    disabled={settingsForm.processing || !settingsForm.isDirty}
                    className="self-end"
                  >
                    Save Changes
                  </Button>
                </form>
              </TabsContent>
            </Tabs>
          </div>
        </div>
      </div>

      {/* Block editor dialog */}
      <BioBlockEditorDialog
        type={addingBlockType ?? editingBlock?.type ?? null}
        block={editingBlock}
        open={addingBlockType !== null || editingBlock !== null}
        onClose={() => {
          setAddingBlockType(null);
          setEditingBlock(null);
        }}
      />
    </PageShell>
  );
}
