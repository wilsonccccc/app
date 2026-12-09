import { useForm, usePage } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle } from "@zilfu/ui/dialog";
import { Field, FieldError, FieldLabel } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { useEffect } from "react";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";
import { useSpace } from "@/shared/hooks/use-space";

interface Props {
  open: boolean;
  onOpenChange: (open: boolean) => void;
}

export function SpaceFormDialog({ open, onOpenChange }: Props) {
  const { setSpace } = useSpace();
  const { flash } = usePage().props;
  const form = useForm({ name: "" });

  useEffect(() => {
    if (flash.new_space_id) {
      setSpace(flash.new_space_id);
      onOpenChange(false);
    }
  }, [flash.new_space_id]);

  useEffect(() => {
    if (open) {
      form.reset();
      form.clearErrors();
    }
  }, [open]);

  const onSubmit = useFormSubmission(() => {
    return form.post("/spaces");
  });

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Create Space</DialogTitle>
        </DialogHeader>
        <form onSubmit={onSubmit}>
          <div className="flex flex-col gap-4">
            <Field>
              <FieldLabel htmlFor="space-name">Name</FieldLabel>
              <Input
                id="space-name"
                type="text"
                placeholder="e.g. My Brand"
                value={form.data.name}
                onChange={(e) => {
                  return form.setData("name", e.target.value);
                }}
                autoFocus
              />
              {form.errors.name && <FieldError>{form.errors.name}</FieldError>}
            </Field>
            <Button type="submit" disabled={form.processing}>
              Create
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  );
}
