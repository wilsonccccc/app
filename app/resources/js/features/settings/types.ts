import type { OrganizationRole, SpacePermission } from "@/shared/types";

export type OrganizationRoleKey = Exclude<OrganizationRole, "owner">;

export type OrganizationRoleOption = {
  value: OrganizationRoleKey;
  label: string;
  description: string;
};

export type OrganizationMember = {
  id: number;
  name: string;
  email: string;
  role: OrganizationRoleKey | null;
  permissions: SpacePermission[];
  joined_at?: string | null;
  is_suspended: boolean;
};

export type OrganizationInvitation = {
  id: number;
  email: string;
  role: OrganizationRoleKey | null;
  permissions: SpacePermission[];
  expires_at: string;
  accepted_at: string | null;
  created_at: string;
  is_expired: boolean;
};

/** The account's API key: one per user, revealable, rotatable. */
export type ApiKey = {
  id: number;
  /** Null when the stored plaintext cannot be read back — see maskedSecret(). */
  masked: string | null;
  created_at: string;
  last_used_at: string | null;
};

/** Every other token: created by hand or by `zilfu login`, shown once. */
export type Token = {
  id: number;
  name: string;
  created_at: string;
  last_used_at: string | null;
};
