import { ChevronRightIcon } from "lucide-react";
import { cn } from "@/shared/lib/utils";
import { useConnectableSocials } from "@/shared/platforms/use-connectable-socials";

export function SocialConnectionGrid({
  redirectTo,
  className,
  columns = 3,
}: {
  /** Sent along to the OAuth flow so the callback lands back on this path. */
  redirectTo?: string;
  className?: string;
  columns?: 2 | 3;
}) {
  const socials = useConnectableSocials();

  return (
    <div className={cn("grid gap-2 sm:grid-cols-2", columns === 3 && "lg:grid-cols-3", className)}>
      {socials.map((social) => {
        return (
          <a
            key={social.id}
            href={`/oauth/redirect?social=${social.id}${
              redirectTo ? `&redirect_to=${encodeURIComponent(redirectTo)}` : ""
            }`}
            className="group flex items-center gap-3 rounded-lg border border-input bg-background px-3 py-2.5 transition-[border-color,background-color,scale] duration-150 outline-none hover:border-foreground/25 hover:bg-muted/50 focus-visible:ring-3 focus-visible:ring-ring/50 active:scale-[0.98]"
          >
            <social.icon className={cn("size-5 shrink-0", social.color)} />
            <span className="min-w-0 flex-1 truncate text-sm font-medium text-foreground">
              {social.name}
            </span>
            <ChevronRightIcon className="size-4 shrink-0 text-muted-foreground/50 transition-transform group-hover:translate-x-0.5 group-hover:text-muted-foreground" />
          </a>
        );
      })}
    </div>
  );
}
