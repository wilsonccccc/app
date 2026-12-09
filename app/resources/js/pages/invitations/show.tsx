import { Head, Link, router, useForm, usePage } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@zilfu/ui/card";
import { Field, FieldError, FieldGroup, FieldLabel } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";

type Status =
  | "invalid"
  | "expired"
  | "accepted"
  | "wrong_user"
  | "no_spaces"
  | "plan_required"
  | "valid";

interface Props {
  status: Status;
  token: string;
  has_existing_account: boolean;
  invitation: {
    email: string | null;
    organization_name: string;
    space_count: number;
    inviter_name: string;
    expires_at: string;
  } | null;
}

export default function ShowInvitation({ status, token, has_existing_account, invitation }: Props) {
  const { auth } = usePage().props;

  return (
    <>
      <Head title="Workspace Invitation — Zilfu" />
      <div className="flex min-h-svh items-center justify-center bg-muted/30 p-6">
        <div className="w-full max-w-md">
          <Card>
            <CardHeader>
              <CardTitle>
                {status === "valid" ? `Join ${invitation?.organization_name}` : "Invitation"}
              </CardTitle>
              <CardDescription>
                {status === "valid" && invitation
                  ? `${invitation.inviter_name} has invited you to join ${invitation.organization_name}.` +
                    (invitation.space_count > 1
                      ? ` You get access to all ${invitation.space_count} of their workspaces.`
                      : "")
                  : "About this invitation"}
              </CardDescription>
            </CardHeader>
            <CardContent>
              {status === "invalid" && (
                <p className="text-sm text-muted-foreground">
                  This invitation link is not valid. It may have been revoked.
                </p>
              )}
              {status === "expired" && (
                <p className="text-sm text-muted-foreground">
                  This invitation has expired. Ask the owner to send a new one.
                </p>
              )}
              {status === "accepted" && (
                <p className="text-sm text-muted-foreground">
                  This invitation has already been accepted.
                </p>
              )}
              {status === "wrong_user" && (
                <div className="space-y-3 text-sm">
                  <p className="text-muted-foreground">
                    This invitation is for a different account. You're signed in as{" "}
                    <strong>{auth.user?.email}</strong>. Sign out to accept it.
                  </p>
                  <Button asChild variant="outline" className="w-full">
                    <Link href="/signout" method="post" as="button">
                      Sign out
                    </Link>
                  </Button>
                </div>
              )}
              {status === "no_spaces" && invitation && (
                <p className="text-sm text-muted-foreground">
                  {invitation.organization_name} has no workspaces yet, so there is nothing to join
                  here. Ask {invitation.inviter_name} to create one, then open this link again — the
                  invitation stays valid.
                </p>
              )}
              {status === "plan_required" && invitation && (
                <p className="text-sm text-muted-foreground">
                  {invitation.organization_name} is currently on the Free plan, so this invitation
                  cannot be accepted. Ask the owner to upgrade, then open this same link again.
                </p>
              )}
              {status === "valid" && invitation && invitation.email && (
                <>
                  {auth.user ? (
                    <AcceptForAuthenticatedUser token={token} email={invitation.email} />
                  ) : has_existing_account ? (
                    <SignInPrompt email={invitation.email} />
                  ) : (
                    <SignupForm token={token} email={invitation.email} />
                  )}
                </>
              )}
            </CardContent>
          </Card>
        </div>
      </div>
    </>
  );
}

function AcceptForAuthenticatedUser({ token, email }: { token: string; email: string }) {
  return (
    <div className="space-y-3">
      <p className="text-sm text-muted-foreground">
        Signed in as <strong>{email}</strong>.
      </p>
      <Button
        className="w-full"
        onClick={() => {
          return router.post(`/invitations/${token}/accept`);
        }}
      >
        Accept Invitation
      </Button>
    </div>
  );
}

function SignInPrompt({ email }: { email: string }) {
  return (
    <div className="space-y-3 text-sm">
      <p className="text-muted-foreground">
        An account already exists for <strong>{email}</strong>. Sign in to accept this invitation.
      </p>
      <Button asChild className="w-full">
        <Link href="/signin">Sign In</Link>
      </Button>
    </div>
  );
}

function SignupForm({ token, email }: { token: string; email: string }) {
  const form = useForm({ name: "", password: "", password_confirmation: "" });

  const onSubmit = useFormSubmission(() => {
    return form.post(`/invitations/${token}/signup`);
  });

  return (
    <form onSubmit={onSubmit}>
      <FieldGroup>
        <Field>
          <FieldLabel>Email</FieldLabel>
          <Input value={email} disabled readOnly />
        </Field>
        <Field>
          <FieldLabel htmlFor="name">Name (optional)</FieldLabel>
          <Input
            id="name"
            type="text"
            value={form.data.name}
            onChange={(e) => {
              return form.setData("name", e.target.value);
            }}
          />
          {form.errors.name && <FieldError>{form.errors.name}</FieldError>}
        </Field>
        <Field>
          <FieldLabel htmlFor="password">Password</FieldLabel>
          <Input
            id="password"
            type="password"
            value={form.data.password}
            onChange={(e) => {
              return form.setData("password", e.target.value);
            }}
          />
          {form.errors.password && <FieldError>{form.errors.password}</FieldError>}
        </Field>
        <Field>
          <FieldLabel htmlFor="password_confirmation">Confirm Password</FieldLabel>
          <Input
            id="password_confirmation"
            type="password"
            value={form.data.password_confirmation}
            onChange={(e) => {
              return form.setData("password_confirmation", e.target.value);
            }}
          />
        </Field>
        <Button type="submit" className="w-full" disabled={form.processing}>
          Create Account & Join
        </Button>
      </FieldGroup>
    </form>
  );
}
