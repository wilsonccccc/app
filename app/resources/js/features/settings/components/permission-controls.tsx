import { Badge } from "@zilfu/ui/badge";
import { RadioGroup, RadioGroupItem } from "@zilfu/ui/radio-group";
import type { OrganizationRoleKey, OrganizationRoleOption } from "../types";

export function roleLabel(
  role: OrganizationRoleKey | null,
  roles: OrganizationRoleOption[],
): string {
  return (
    roles.find((option) => {
      return option.value === role;
    })?.label ?? "Legacy permissions"
  );
}

export function PermissionBadges({
  role,
  roles,
}: {
  role: OrganizationRoleKey | null;
  roles: OrganizationRoleOption[];
}) {
  return <Badge variant={role ? "outline" : "secondary"}>{roleLabel(role, roles)}</Badge>;
}

export function RolePermissionsEditor({
  role,
  roles,
  onChange,
  idPrefix,
}: {
  role: OrganizationRoleKey | null;
  roles: OrganizationRoleOption[];
  onChange: (role: OrganizationRoleKey) => void;
  idPrefix: string;
}) {
  const selectRole = (value: string) => {
    const selectedRole = roles.find((candidate) => {
      return candidate.value === (value as OrganizationRoleKey);
    });

    if (!selectedRole) {
      return;
    }

    onChange(selectedRole.value);
  };

  return (
    <div className="flex flex-col gap-3">
      {role === null && (
        <p className="rounded-md bg-muted px-3 py-2 text-xs leading-relaxed text-muted-foreground">
          These permissions do not match a standard role. Select a role to replace them.
        </p>
      )}
      <RadioGroup aria-label="Role" value={role ?? ""} onValueChange={selectRole} className="gap-2">
        {roles.map((option) => {
          const selected = role === option.value;
          const id = `${idPrefix}-role-${option.value}`;

          return (
            <label
              key={option.value}
              htmlFor={id}
              className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors ${
                selected ? "border-primary bg-primary/5" : "border-input bg-transparent"
              }`}
            >
              <RadioGroupItem value={option.value} id={id} className="mt-0.5" />
              <span className="flex min-w-0 flex-col gap-0.5">
                <span className="text-sm font-medium">{option.label}</span>
                <span className="text-xs leading-relaxed text-muted-foreground">
                  {option.description}
                </span>
              </span>
            </label>
          );
        })}
      </RadioGroup>
    </div>
  );
}
