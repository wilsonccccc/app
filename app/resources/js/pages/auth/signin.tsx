import { Head, useForm } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Field, FieldError, FieldGroup, FieldLabel, FieldSeparator } from "@zilfu/ui/field";
import { Input } from "@zilfu/ui/input";
import { LoaderCircleIcon } from "lucide-react";
import { GoogleButton } from "@/features/auth";
import { AuthLayout } from "@/layouts/auth-layout";
import { useFormSubmission } from "@/shared/hooks/use-form-submission";

export default function SignIn() {
  const form = useForm({ email: "", password: "" });

  const onSubmit = useFormSubmission(() => {
    return form.post("/signin", {
      onFinish: () => {
        return form.reset("password");
      },
    });
  });

  return (
    <>
      <Head title="Sign in — Zilfu">
        <meta
          name="description"
          content="Sign in to Zilfu to schedule, queue, and trigger posts across every channel."
        />
      </Head>

      <AuthLayout
        title="Welcome back"
        subtitle="Sign in to your Zilfu account to pick up where you left off."
        alternate={{ note: "New to Zilfu?", label: "Sign up", href: "/signup" }}
      >
        <form onSubmit={onSubmit} className="flex flex-col gap-6">
          <FieldGroup className="gap-5">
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
                autoComplete="current-password"
                required
                aria-invalid={Boolean(form.errors.password)}
                aria-describedby={form.errors.password ? "password-error" : undefined}
                value={form.data.password}
                onChange={(e) => {
                  return form.setData("password", e.target.value);
                }}
              />
              {form.errors.password && (
                <FieldError id="password-error">{form.errors.password}</FieldError>
              )}
            </Field>
          </FieldGroup>

          <Button type="submit" size="lg" className="w-full" disabled={form.processing}>
            {form.processing && <LoaderCircleIcon className="animate-spin" aria-hidden="true" />}
            {form.processing ? "Signing in…" : "Sign in"}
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
