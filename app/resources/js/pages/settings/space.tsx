import { router, useForm, usePage } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@zilfu/ui/card";
import { Field, FieldError, FieldGroup, FieldLabel } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { AppLayout } from "@/layouts/app-layout";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";
import { useSpace } from "@/shared/hooks/use-space";
import type { Space } from "@/shared/types";

interface Props {
  space: Pick<Space, "id" | "name">;
  can_delete_space: boolean;
}

function SpaceSettings({ space, can_delete_space }: Props) {
  const { errors } = usePage().props;
  const { confirm } = useConfirmation();
  const { spaces, setSpace } = useSpace();
  const spaceForm = useForm({ name: space.name });

  const onUpdateSpace = useFormSubmission(() => {
    spaceForm.put(`/spaces/${space.id}`);
  });

  const onDeleteSpace = async () => {
    if (
      await confirm({
        message: `Delete "${space.name}"?`,
        description: "The space is deleted along with its accounts, posts and schedule.",
        confirmLabel: "Delete",
        destructive: true,
      })
    ) {
      const remaining = spaces.filter((s) => {
        return s.id !== space.id;
      });

      if (remaining.length > 0) {
        setSpace(remaining[0].id, { reload: false });
      }

      router.delete(`/spaces/${space.id}`);
    }
  };

  return (
    <div className="mx-auto flex max-w-xl flex-col gap-6 pt-4 pb-12 md:pt-12">
      <Card>
        <CardHeader>
          <CardTitle>Space Settings</CardTitle>
          <CardDescription>Manage your space details.</CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={onUpdateSpace}>
            <FieldGroup>
              <Field>
                <FieldLabel htmlFor="space-name">Name</FieldLabel>
                <Input
                  id="space-name"
                  type="text"
                  placeholder="e.g. My Brand"
                  value={spaceForm.data.name}
                  onChange={(e) => {
                    return spaceForm.setData("name", e.target.value);
                  }}
                />
                {spaceForm.errors.name && <FieldError>{spaceForm.errors.name}</FieldError>}
              </Field>
              <Button type="submit" disabled={spaceForm.processing}>
                Save
              </Button>
            </FieldGroup>
          </form>
        </CardContent>
      </Card>

      {can_delete_space && (
        <Card>
          <CardHeader>
            <CardTitle>Delete Space</CardTitle>
            <CardDescription>Permanently delete this space and all its data.</CardDescription>
          </CardHeader>
          <CardContent>
            <div className="flex items-center gap-3">
              <Button type="button" onClick={onDeleteSpace}>
                Delete Space
              </Button>
              {errors.space && <p className="text-sm text-destructive">{errors.space}</p>}
            </div>
          </CardContent>
        </Card>
      )}
    </div>
  );
}

SpaceSettings.layout = (page: React.ReactNode) => {
  return <AppLayout title="Space Settings">{page}</AppLayout>;
};

export default SpaceSettings;
