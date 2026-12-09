import { PlayIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { cn } from "@/shared/lib/utils";

interface Props {
  src: string;
  className?: string;
  showBadge?: boolean;
}

export function VideoPreview(props: Props) {
  return <Preview key={props.src} {...props} />;
}

function Preview({ src, className, showBadge = true }: Props) {
  const container = useRef<HTMLSpanElement>(null);
  const [visible, setVisible] = useState(false);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    if (typeof IntersectionObserver === "undefined") {
      setVisible(true);

      return;
    }

    const observer = new IntersectionObserver(
      (entries) => {
        if (
          entries.some((entry) => {
            return entry.isIntersecting;
          })
        ) {
          setVisible(true);
          observer.disconnect();
        }
      },
      { rootMargin: "200px" },
    );

    if (container.current) {
      observer.observe(container.current);
    }

    return () => {
      return observer.disconnect();
    };
  }, []);

  return (
    <span
      ref={container}
      aria-hidden
      className={cn(
        "pointer-events-none relative block size-full overflow-hidden bg-muted",
        className,
      )}
    >
      {visible && !failed && (
        <video
          src={src}
          className="size-full object-cover"
          muted
          playsInline
          preload="metadata"
          draggable={false}
          onLoadedMetadata={(event) => {
            const video = event.currentTarget;

            // Seek just past the start to request a frame without playing the clip.
            if (Number.isFinite(video.duration) && video.duration > 0) {
              video.currentTime = Math.min(0.1, video.duration / 2);
            }
          }}
          onError={() => {
            return setFailed(true);
          }}
        />
      )}
      {!visible || failed ? (
        <span className="absolute inset-0 flex items-center justify-center">
          <PlayIcon className="size-6 text-muted-foreground" />
        </span>
      ) : showBadge ? (
        <span className="absolute right-1.5 bottom-1.5 flex size-5 items-center justify-center rounded-full bg-black/60 text-white">
          <PlayIcon className="size-2.5 fill-current" />
        </span>
      ) : null}
    </span>
  );
}
