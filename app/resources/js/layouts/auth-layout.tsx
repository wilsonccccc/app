import { Link, usePage } from "@inertiajs/react";
import { Alert, AlertDescription } from "@zilfu/ui/alert";
import { Card, CardContent, CardDescription, CardHeader } from "@zilfu/ui/card";
import type { ReactNode } from "react";

interface AuthLayoutProps {
  title: string;
  subtitle: string;
  /** The link under the card to the other auth page; left out where there is none. */
  alternate?: { note: string; label: string; href: string };
  children: ReactNode;
}

export function AuthLayout({ title, subtitle, alternate, children }: AuthLayoutProps) {
  const { flash } = usePage().props;

  return (
    <main className="flex min-h-svh items-center justify-center bg-background px-4 py-10 text-foreground sm:px-6">
      <div className="flex w-full max-w-md flex-col gap-6">
        <a
          href="/"
          aria-label="Zilfu home"
          className="flex items-center gap-2.5 self-center rounded-lg outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
        >
          <img src="/apple-touch-icon.png" alt="" className="size-9 rounded-lg" />
          <span className="text-xl font-semibold tracking-tight">Zilfu</span>
        </a>

        <Card className="gap-6 py-7 shadow-lg shadow-black/5 sm:py-8">
          <CardHeader className="gap-2 px-6 sm:px-8">
            <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
            <CardDescription>{subtitle}</CardDescription>
          </CardHeader>
          <CardContent className="flex flex-col gap-5 px-6 sm:px-8">
            {flash.error && (
              <Alert variant="destructive">
                <AlertDescription>{flash.error}</AlertDescription>
              </Alert>
            )}
            {children}
          </CardContent>
        </Card>

        {alternate && (
          <p className="text-center text-sm text-muted-foreground">
            {alternate.note}{" "}
            <Link
              href={alternate.href}
              className="rounded-sm font-medium text-primary underline-offset-4 outline-none hover:underline focus-visible:ring-3 focus-visible:ring-ring/50"
            >
              {alternate.label}
            </Link>
          </p>
        )}
      </div>
    </main>
  );
}
