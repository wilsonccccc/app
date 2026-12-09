import {
  CalendarCheckIcon,
  CheckCircle2Icon,
  CheckIcon,
  ChevronRightIcon,
  ClockIcon,
  KeyRoundIcon,
  LinkIcon,
  MessageCircleIcon,
  ShieldCheckIcon,
  TriangleAlertIcon,
  UnlinkIcon,
} from "lucide-react";
import { DateTime } from "luxon";
import type { ReactNode } from "react";
import { AccountAvatar } from "@/components/account-avatar";
import { ConnectShell } from "@/components/connect-shell";
import { cn } from "@/shared/lib/utils";
import { PLATFORMS, type Platform } from "@/shared/platforms/registry";
import type { FlashMessage } from "@/shared/types";

interface ConnectedAccount {
  name: string;
  handle: string;
  social: string;
  avatar: string | null;
}

interface Props {
  status: "valid" | "invalid" | "done";
  token: string | null;
  organization_name: string | null;
  inviter_name: string | null;
  expires_at: string | null;
  socials: string[];
  /** What the connect that just finished wrote; empty on any other visit. */
  connected: ConnectedAccount[];
  connect_success: FlashMessage | null;
  connect_error: FlashMessage | null;
}

function platformFor(social: string): Platform | undefined {
  return PLATFORMS.find((p) => {
    return p.id === social;
  });
}

/**
 * The page an agency's client opens from a connect link. The reader may be
 * anyone — often someone who barely uses a computer — so every state says
 * what just happened, what happens next, and what is safe.
 */
export default function ConnectLinkPage(props: Props) {
  const { status, organization_name, connected, connect_error } = props;
  const org = organization_name ?? "Your agency";

  if (status === "invalid") {
    return (
      <ConnectShell title="Link expired">
        <Notice
          tone="amber"
          icon={<ClockIcon className="size-6" />}
          title="This link has expired"
          lead="These links stop working after 48 hours, or as soon as the person who sent them cancels them. It keeps your accounts safe."
        >
          <Note icon={<MessageCircleIcon className="size-4" />}>
            Ask the person who sent you this link for a new one, then open the new link.
          </Note>
          <Note
            icon={<ShieldCheckIcon className="size-4 text-emerald-600 dark:text-emerald-400" />}
          >
            Nothing was connected, and nothing changed on your accounts.
          </Note>
        </Notice>
      </ConnectShell>
    );
  }

  if (status === "done") {
    if (connected.length > 0) {
      return (
        <ConnectShell title="Connected">
          <div className="flex flex-col gap-5">
            {connect_error && <ErrorBox message={connect_error} org={org} />}
            <SuccessPanel accounts={connected} org={org} />
            <p className="text-center text-sm text-muted-foreground">
              Have another account? Open the link you were sent again.
            </p>
          </div>
        </ConnectShell>
      );
    }

    return (
      <ConnectShell title={connect_error ? "Not connected" : "Connect your accounts"}>
        {connect_error ? (
          <Notice
            tone="red"
            icon={<TriangleAlertIcon className="size-6" />}
            title="That didn't work"
            lead={typeof connect_error === "string" ? connect_error : connect_error.title}
          >
            <Note icon={<MessageCircleIcon className="size-4" />}>
              Open the link you were sent again and try once more. If it keeps happening, let
              whoever sent it know.
            </Note>
            <Note
              icon={<ShieldCheckIcon className="size-4 text-emerald-600 dark:text-emerald-400" />}
            >
              Nothing was connected, and nothing changed on your accounts.
            </Note>
          </Notice>
        ) : (
          <Notice
            tone="neutral"
            icon={<LinkIcon className="size-6" />}
            title="Connect your accounts"
            lead="Open the link you were sent to connect your social accounts."
          />
        )}
      </ConnectShell>
    );
  }

  return <ValidLink {...props} org={org} />;
}

function ValidLink({
  token,
  inviter_name,
  expires_at,
  socials,
  connected,
  connect_error,
  org,
}: Props & { org: string }) {
  const platforms = PLATFORMS.filter((platform) => {
    return socials.includes(platform.id);
  });

  const done = connected.length > 0;

  return (
    <ConnectShell title={`Connect to ${org}`} wide>
      <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:gap-12">
        {/*
          Left: who is asking, then either the intro or — once something is
          connected — the result. The result replaces the intro rather than
          stacking above the platform list, so the right column never moves.
        */}
        <div className="flex flex-col gap-8">
          <div className="flex flex-col gap-4">
            <div className="flex items-center gap-2.5">
              <span className="flex size-9 items-center justify-center rounded-lg bg-primary/10 text-base font-semibold text-primary">
                {org.trim().charAt(0).toUpperCase()}
              </span>
              <p className="text-sm text-muted-foreground">
                <span className="font-medium text-foreground">{inviter_name ?? org}</span> invited
                you
              </p>
            </div>

            {done ? (
              <SuccessPanel accounts={connected} org={org} />
            ) : (
              <header className="flex flex-col gap-4">
                <h1 className="text-2xl font-semibold tracking-tight text-balance sm:text-3xl">
                  Connect your accounts to {org}
                </h1>
                <p className="text-base text-pretty text-muted-foreground">
                  {org} will be able to post for you. Your password stays with you.
                </p>
              </header>
            )}
          </div>

          {!done && <Steps />}

          <div className="flex flex-wrap gap-2 lg:mt-auto">
            <Chip icon={<ShieldCheckIcon className="text-emerald-600 dark:text-emerald-400" />}>
              Password never shared
            </Chip>
            {expires_at && (
              <Chip icon={<ClockIcon />}>
                Link expires{" "}
                {DateTime.fromISO(expires_at).toLocaleString({
                  weekday: "short",
                  day: "numeric",
                  month: "short",
                  hour: "numeric",
                  minute: "2-digit",
                })}
              </Chip>
            )}
          </div>
        </div>

        {/* Right: the thing to do. Same shape before and after a connect. */}
        <div className="flex flex-col gap-6">
          {connect_error && <ErrorBox message={connect_error} org={org} />}

          <section>
            <h2 className="mb-3 text-sm font-medium text-muted-foreground">
              {done ? "Have another account? Connect it too" : "Pick where your account is"}
            </h2>
            {platforms.length === 0 && (
              <p className="rounded-xl border border-dashed border-input p-4 text-sm text-muted-foreground">
                This platform isn't available right now. Let {org} know, and they'll send you a new
                link.
              </p>
            )}
            <div className="flex flex-col gap-2">
              {platforms.map((platform) => {
                return (
                  <a
                    key={platform.id}
                    href={`/connect/${token}/${platform.id}`}
                    className="group flex items-center gap-3.5 rounded-xl border border-input bg-background px-4 py-3 transition-[border-color,background-color,scale] duration-150 outline-none hover:border-foreground/25 hover:bg-muted/50 focus-visible:ring-3 focus-visible:ring-ring/50 active:scale-[0.99]"
                  >
                    <platform.icon className={cn("size-6 shrink-0", platform.color)} />
                    <span className="min-w-0 flex-1 truncate text-sm font-medium">
                      {platform.name}
                    </span>
                    <ChevronRightIcon className="size-4 shrink-0 text-muted-foreground/50 transition-transform group-hover:translate-x-0.5 group-hover:text-muted-foreground" />
                  </a>
                );
              })}
            </div>
          </section>
        </div>
      </div>
    </ConnectShell>
  );
}

function Steps() {
  const steps = ["Pick a platform", "Sign in and allow access", "Come back here, done"];

  return (
    <ol className="flex flex-col gap-3">
      {steps.map((step, index) => {
        return (
          <li key={step} className="flex items-center gap-3 text-sm font-medium">
            <span className="flex size-6 shrink-0 items-center justify-center rounded-full border border-input text-xs text-muted-foreground">
              {index + 1}
            </span>
            {step}
          </li>
        );
      })}
    </ol>
  );
}

function Chip({ icon, children }: { icon: ReactNode; children: ReactNode }) {
  return (
    <span className="inline-flex items-center gap-1.5 rounded-full border border-input px-2.5 py-1 text-xs text-muted-foreground [&_svg]:size-3.5 [&_svg]:shrink-0">
      {icon}
      {children}
    </span>
  );
}

function SuccessPanel({ accounts, org }: { accounts: ConnectedAccount[]; org: string }) {
  const single = accounts.length === 1;

  const platformNames = [
    ...new Set(
      accounts.map((account) => {
        return platformFor(account.social)?.name ?? account.social;
      }),
    ),
  ].join(" or ");

  const title = single ? "You're connected!" : `${accounts.length} accounts connected`;

  return (
    <section aria-live="polite" className="flex flex-col gap-5">
      <div className="flex flex-col gap-2">
        <h1 className="flex items-center gap-2.5 text-2xl font-semibold tracking-tight sm:text-3xl">
          <CheckCircle2Icon className="size-7 shrink-0 text-emerald-600 dark:text-emerald-400" />
          {title}
        </h1>
        <p className="text-base text-muted-foreground">
          {org} can now post for you. Nothing else to do.
        </p>
      </div>

      <ul className="flex flex-col gap-2">
        {accounts.map((account) => {
          return (
            <li
              key={`${account.social}:${account.handle}`}
              className="flex items-center gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/5 px-3 py-2.5"
            >
              <AccountAvatar
                social={account.social}
                src={account.avatar}
                name={account.name}
                size="md"
              />
              <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-medium">{account.name}</span>
                <span className="block truncate text-xs text-muted-foreground">
                  {platformFor(account.social)?.name ?? account.social}
                </span>
              </span>
              <CheckIcon
                aria-label="Connected"
                className="size-4 shrink-0 text-emerald-600 dark:text-emerald-400"
              />
            </li>
          );
        })}
      </ul>

      <div className="flex flex-col gap-2">
        <Note icon={<CalendarCheckIcon className="size-4" />}>
          {org} schedules and publishes your posts.
        </Note>
        <Note icon={<KeyRoundIcon className="size-4" />}>Your password stays private.</Note>
        <Note icon={<UnlinkIcon className="size-4" />}>
          Stop anytime from your {platformNames} settings.
        </Note>
      </div>
    </section>
  );
}

function ErrorBox({ message, org }: { message: FlashMessage; org: string }) {
  const { title, description } =
    typeof message === "string" ? { title: message, description: null } : message;

  return (
    <div
      role="alert"
      className="flex items-start gap-3 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-100"
    >
      <TriangleAlertIcon className="mt-0.5 size-4 shrink-0 text-red-600 dark:text-red-400" />
      <div className="flex-1">
        <p className="font-medium">{title}</p>
        <p className="mt-0.5 text-red-800 dark:text-red-200/80">
          {description ??
            `Nothing was connected. Try again below, and if it keeps happening, let ${org} know.`}
        </p>
      </div>
    </div>
  );
}

const TONES = {
  amber: "bg-amber-500/10 text-amber-600 dark:text-amber-400",
  red: "bg-red-500/10 text-red-600 dark:text-red-400",
  neutral: "bg-muted text-muted-foreground",
};

/** A single-message page: what happened, centred, then what to do about it. */
function Notice({
  tone,
  icon,
  title,
  lead,
  children,
}: {
  tone: keyof typeof TONES;
  icon: ReactNode;
  title: string;
  lead: string;
  children?: ReactNode;
}) {
  return (
    <div className="flex flex-col items-center text-center">
      <span className={cn("flex size-14 items-center justify-center rounded-full", TONES[tone])}>
        {icon}
      </span>
      <h1 className="mt-5 text-xl font-semibold tracking-tight text-balance sm:text-2xl">
        {title}
      </h1>
      <p className="mt-2 max-w-sm text-sm leading-relaxed text-pretty text-muted-foreground">
        {lead}
      </p>
      {children && (
        <div className="mt-6 flex w-full flex-col gap-3 rounded-xl border border-input bg-muted/30 p-4 text-left">
          <p className="text-sm font-medium text-foreground">What to do now</p>
          {children}
        </div>
      )}
    </div>
  );
}

function Note({ icon, children }: { icon: ReactNode; children: ReactNode }) {
  return (
    <div className="flex items-start gap-2.5 text-sm text-muted-foreground">
      <span className="mt-0.5 shrink-0">{icon}</span>
      <p className="text-pretty">{children}</p>
    </div>
  );
}
