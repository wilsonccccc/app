import { Head, Link, router, usePage } from "@inertiajs/react";
import { Alert, AlertDescription } from "@zilfu/ui/alert";
import { Button } from "@zilfu/ui/button";
import { LoaderCircleIcon, MailIcon } from "lucide-react";
import { useState } from "react";
import { AuthLayout } from "@/layouts/auth-layout";

interface VerifyEmailProps {
  email: string;
}

/**
 * Where an email signup waits for its confirmation link. Confirming is what
 * starts the free trial, so this is the step between signing up and the app.
 */
export default function VerifyEmail({ email }: VerifyEmailProps) {
  const { flash } = usePage().props;
  const [sending, setSending] = useState(false);

  const resend = () => {
    router.post(
      "/email/verification-notification",
      {},
      {
        preserveScroll: true,
        onStart: () => {
          return setSending(true);
        },
        onFinish: () => {
          return setSending(false);
        },
      },
    );
  };

  return (
    <>
      <Head title="Confirm your email — Zilfu" />

      <AuthLayout title="Check your email" subtitle="Confirm your email address to start for free.">
        <div className="flex items-start gap-3 rounded-lg border bg-muted/40 p-4 text-sm">
          <MailIcon className="mt-0.5 size-4 shrink-0 text-primary" aria-hidden="true" />
          <p>
            We sent a link to <span className="font-medium">{email}</span>. Open it on this device
            to continue.
          </p>
        </div>

        {flash.success && (
          <Alert role="status">
            <AlertDescription>{flash.success}</AlertDescription>
          </Alert>
        )}

        <Button size="lg" variant="outline" className="w-full" onClick={resend} disabled={sending}>
          {sending && <LoaderCircleIcon className="animate-spin" aria-hidden="true" />}
          {sending ? "Sending…" : "Send a new link"}
        </Button>

        <p className="text-center text-sm text-muted-foreground">
          Wrong address?{" "}
          <Link
            href="/signout"
            method="post"
            as="button"
            className="rounded-sm font-medium text-primary underline-offset-4 outline-none hover:underline focus-visible:ring-3 focus-visible:ring-ring/50"
          >
            Sign out
          </Link>
        </p>
      </AuthLayout>
    </>
  );
}
