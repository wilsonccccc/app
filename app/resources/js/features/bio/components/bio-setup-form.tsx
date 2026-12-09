import { Button } from "@zilfu/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@zilfu/ui/card";
import { Field, FieldContent, FieldError, FieldGroup, FieldLabel } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { Textarea } from "@zilfu/ui/textarea";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";
import type { BioThemeOption } from "../types";
import { useCreateBioPage } from "../use-cases/use-create-bio-page";
import { BioThemeSelector } from "./bio-theme-selector";

interface Props {
  themes: BioThemeOption[];
}

export function BioSetupForm({ themes }: Props) {
  const { form, submit } = useCreateBioPage(themes[0]?.value ?? "minimal");

  const onSubmit = useFormSubmission(submit);

  return (
    <Card>
      <CardHeader>
        <CardTitle>Create your Bio Page</CardTitle>
      </CardHeader>
      <CardContent>
        <form onSubmit={onSubmit} className="flex flex-col gap-6">
          <FieldGroup>
            <Field>
              <FieldLabel>URL</FieldLabel>
              <FieldContent>
                <div className="flex items-center gap-0">
                  <span className="flex h-9 items-center rounded-l-md border border-r-0 bg-muted px-3 text-sm text-muted-foreground">
                    zilfu.app/u/
                  </span>
                  <Input
                    className="rounded-l-none"
                    placeholder="my-brand"
                    value={form.data.slug}
                    onChange={(e) => {
                      return form.setData(
                        "slug",
                        e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ""),
                      );
                    }}
                  />
                </div>
                <FieldError>{form.errors.slug}</FieldError>
              </FieldContent>
            </Field>
            <Field>
              <FieldLabel>Title</FieldLabel>
              <FieldContent>
                <Input
                  placeholder="Your name or brand"
                  value={form.data.title}
                  onChange={(e) => {
                    return form.setData("title", e.target.value);
                  }}
                />
                <FieldError>{form.errors.title}</FieldError>
              </FieldContent>
            </Field>
            <Field>
              <FieldLabel>Description</FieldLabel>
              <FieldContent>
                <Textarea
                  placeholder="A short bio..."
                  rows={3}
                  value={form.data.description}
                  onChange={(e) => {
                    return form.setData("description", e.target.value);
                  }}
                />
                <FieldError>{form.errors.description}</FieldError>
              </FieldContent>
            </Field>
          </FieldGroup>

          <div>
            <p className="mb-3 text-sm font-medium">Theme</p>
            <BioThemeSelector
              themes={themes}
              selected={form.data.theme}
              onSelect={(theme) => {
                return form.setData("theme", theme);
              }}
            />
          </div>

          <Button type="submit" disabled={form.processing || !form.data.slug}>
            Create Bio Page
          </Button>
        </form>
      </CardContent>
    </Card>
  );
}
