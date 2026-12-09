import { Button } from "@zilfu/ui/button";
import { Popover, PopoverContent, PopoverTrigger } from "@zilfu/ui/popover";
import { useState } from "react";
import type { OrganizationRoleKey, OrganizationRoleOption } from "../types";
import { roleLabel, RolePermissionsEditor } from "./permission-controls";

/** Roles are drafted here and saved once, when the popover closes. */
export function MemberPermissionsPopover({
  idPrefix,
  label,
  role,
  roles,
  onSave,
}: {
  idPrefix: string;
  label: string;
  role: OrganizationRoleKey | null;
  roles: OrganizationRoleOption[];
  onSave: (role: OrganizationRoleKey) => void;
}) {
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState<OrganizationRoleKey | null>(role);

  const onOpenChange = (isOpen: boolean) => {
    setOpen(isOpen);

    if (isOpen) {
      setDraft(role);

      return;
    }

    if (draft !== null && draft !== role) {
      onSave(draft);
    }
  };

  return (
    <Popover open={open} onOpenChange={onOpenChange}>
      <PopoverTrigger asChild>
        <Button size="sm" variant="outline" aria-label={label}>
          {roleLabel(role, roles)}
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-96">
        <RolePermissionsEditor idPrefix={idPrefix} role={draft} roles={roles} onChange={setDraft} />
      </PopoverContent>
    </Popover>
  );
}
