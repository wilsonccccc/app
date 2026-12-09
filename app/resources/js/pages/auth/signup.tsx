import { Head, useForm } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import {
  Field,
  FieldDescription,
  FieldError,
  FieldGroup,
  FieldLabel,
  FieldSeparator,
} from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { LoaderCircleIcon } from "lucide-react";
import { GoogleButton } from "@/features/auth";
import { AuthLayout } from "@/layouts/auth-layout";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";

export default function SignUp() {
  const form = useForm({ name: "", email: "", password: "" });

  const onSubmit = useFormSubmission(() => {
    return form.post("/signup", {
      onFinish: () => {
        return form.reset("password");
      },
    });
  });

  return (
    <>
      <Head title="Create your account — Zilfu">
        <meta
          name="description"
          content="Create your Zilfu account to schedule and publish posts across every social network."
        />
      </Head>

      <AuthLayout
        title="Create your account"
        subtitle="Start for free. No credit card required."
        alternate={{ note: "Already have an account?", label: "Sign in", href: "/signin" }}
      >
        <form onSubmit={onSubmit} className="flex flex-col gap-6">
          <FieldGroup className="gap-5">
            <Field data-invalid={Boolean(form.errors.name)}>
              <FieldLabel htmlFor="name">Name</FieldLabel>
              <Input
                id="name"
                type="text"
                name="name"
                className="h-10"
                autoComplete="name"
                placeholder="Your name"
                required
                maxLength={255}
                aria-invalid={Boolean(form.errors.name)}
                aria-describedby={form.errors.name ? "name-error" : undefined}
                value={form.data.name}
                onChange={(e) => {
                  return form.setData("name", e.target.value);
                }}
              />
              {form.errors.name && <FieldError id="name-error">{form.errors.name}</FieldError>}
            </Field>

            <Field data-invalid={Boolean(form.errors.email)}>
              <FieldLabel htmlFor="email">Email</FieldLabel>
              <Input
                id="email"
                type="email"
                name="email"
                className="h-10"
                autoComplete="email"
                placeholder="you@example.com"
                required
                aria-invalid={Boolean(form.errors.email)}
                aria-describedby={form.errors.email ? "email-error" : undefined}
                value={form.data.email}
                onChange={(e) => {
                  return form.setData("email", e.target.value);
                }}
              />
              {form.errors.email && <FieldError id="email-error">{form.errors.email}</FieldError>}
            </Field>

            <Field data-invalid={Boolean(form.errors.password)}>
              <FieldLabel htmlFor="password">Password</FieldLabel>
              <Input
                id="password"
                type="password"
                name="password"
                className="h-10"
                autoComplete="new-password"
                required
                minLength={8}
                aria-invalid={Boolean(form.errors.password)}
                aria-describedby={
                  form.errors.password ? "password-hint password-error" : "password-hint"
                }
                value={form.data.password}
                onChange={(e) => {
                  return form.setData("password", e.target.value);
                }}
              />
              <FieldDescription id="password-hint">Use at least 8 characters.</FieldDescription>
              {form.errors.password && (
                <FieldError id="password-error">{form.errors.password}</FieldError>
              )}
            </Field>
          </FieldGroup>

          <Button type="submit" size="lg" className="w-full" disabled={form.processing}>
            {form.processing && <LoaderCircleIcon className="animate-spin" aria-hidden="true" />}
            {form.processing ? "Creating account…" : "Create account"}
          </Button>

          <FieldSeparator className="my-0 [&_[data-slot=field-separator-content]]:bg-card">
            Or continue with
          </FieldSeparator>

          <GoogleButton label="Continue with Google" />
        </form>
      </AuthLayout>
    </>
  );
}
