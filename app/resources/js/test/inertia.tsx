import type { ReactNode } from "react";
import { useRef, useState } from "react";
import { vi } from "vitest";

/**
 * Minimal @inertiajs/react mock for component tests.
 *
 * In a test file:
 *   vi.mock("@inertiajs/react", async () => await import("@/test/inertia"));
 *
 * Then import { router, formRequests, setPageProps, resetInertia } from
 * "@/test/inertia" to seed shared page props and assert on requests made.
 * Visits succeed synchronously (onSuccess/onFinish run right away).
 */

type VisitCallbacks = {
  onSuccess?: () => void;
  onError?: (errors: Record<string, string>) => void;
  onFinish?: () => void;
};

/**
 * The bag the next router visit is rejected with — the `setFormErrors` of
 * `router.post`, for the surfaces that visit without a form behind them.
 */
let routerErrors: Record<string, string> = {};

/** Reject the next router visit with these errors. Cleared by resetInertia. */
export function setRouterErrors(errors: Record<string, string>) {
  routerErrors = errors;
}

function succeed(options?: VisitCallbacks) {
  if (Object.keys(routerErrors).length > 0) {
    options?.onError?.(routerErrors);
    options?.onFinish?.();

    return;
  }

  options?.onSuccess?.();
  options?.onFinish?.();
}

export const router = {
  get: vi.fn((_url: string, _data?: unknown, options?: VisitCallbacks) => {
    return succeed(options);
  }),
  post: vi.fn((_url: string, _data?: unknown, options?: VisitCallbacks) => {
    return succeed(options);
  }),
  put: vi.fn((_url: string, _data?: unknown, options?: VisitCallbacks) => {
    return succeed(options);
  }),
  patch: vi.fn((_url: string, _data?: unknown, options?: VisitCallbacks) => {
    return succeed(options);
  }),
  delete: vi.fn((_url: string, options?: VisitCallbacks) => {
    return succeed(options);
  }),
  reload: vi.fn((options?: VisitCallbacks) => {
    return succeed(options);
  }),
  visit: vi.fn(),
  on: vi.fn(() => {
    return () => {};
  }),
};

const defaultPageProps = {
  auth: { user: null, spaces: [], paused_organizations: [] },
  flash: {
    new_token: null,
    new_space_id: null,
    oauth_success: null,
    oauth_error: null,
    success: null,
    error: null,
    new_webhook_secret: null,
  },
  impersonating: false,
  current_space_id: null,
  settings_panel: null,
  sidebar_accounts: [],
  account_alerts: { disconnected: [], degraded: [] },
  platform_incidents: [],
  failed_posts: false,
  approval_waiting: 0,
  /** Mirrors the new-connection lists: six GA socials, YouTube owner-only. */
  connect_socials: {
    supported: ["threads", "tiktok", "facebook", "instagram", "pinterest", "linkedin", "youtube"],
    enabled: ["threads", "tiktok", "facebook", "instagram", "pinterest", "linkedin"],
  },
  media: { transform: false, host: null },
  quota: null,
};

let pageProps: Record<string, unknown> = { ...defaultPageProps };
let pageUrl = "/";

/** Seed shared page props for the next render (merged over the defaults). */
export function setPageProps(overrides: Record<string, unknown>) {
  pageProps = { ...defaultPageProps, ...overrides };
}

/** Seed the current URL, for anything that reads it — active nav rows, filters. */
export function setPageUrl(url: string) {
  pageUrl = url;
}

/** Clear page props, recorded form requests, and router call history. */
export function resetInertia() {
  pageProps = { ...defaultPageProps };
  pageUrl = "/";
  formErrors = {};
  routerErrors = {};
  formRequests.length = 0;
  for (const fn of Object.values(router)) {
    fn.mockClear();
  }
}

export function usePage() {
  return { component: "", props: pageProps, url: pageUrl, version: null } as never;
}

export const usePoll = vi.fn();

/** Submissions made through useForm().post/put/patch/delete, oldest first. */
export const formRequests: { method: string; url: string; data: Record<string, unknown> }[] = [];

/**
 * The bag the next useForm() submit is rejected with, so a test can put a
 * component into the state a real 422 leaves it in. Keyed exactly as Laravel
 * keys them, dots and all (`items.0.social`).
 *
 * Applied on submit rather than at mount, because that is when it arrives: a
 * dialog that clears its errors when it opens would wipe a bag seeded any
 * earlier, and the test would be asserting against a screen the server never
 * produced.
 */
let formErrors: Record<string, string> = {};

/** Reject the next form submit with these errors. Cleared by resetInertia. */
export function setFormErrors(errors: Record<string, string>) {
  formErrors = errors;
}

export function useForm<TForm extends Record<string, unknown>>(initial: TForm) {
  const initialRef = useRef(initial);
  const [data, setData] = useState(initial);
  const [errors, setErrors] = useState<Record<string, string>>({});

  /** The last transform() callback, applied to the recorded payload like Inertia does. */
  const transformRef = useRef<(data: TForm) => Record<string, unknown>>((current) => {
    return current;
  });

  const submit = (method: string) => {
    return (url: string, options?: VisitCallbacks) => {
      formRequests.push({ method, url, data: transformRef.current(data) });

      if (Object.keys(formErrors).length > 0) {
        setErrors(formErrors);
        options?.onError?.(formErrors);
        options?.onFinish?.();

        return;
      }

      succeed(options);
    };
  };

  return {
    data,
    errors: errors as Partial<Record<keyof TForm, string>>,
    processing: false,
    setData: (key: keyof TForm, value: TForm[keyof TForm]) => {
      return setData((current) => {
        return { ...current, [key]: value };
      });
    },
    reset: (...fields: (keyof TForm)[]) => {
      return setData((current) => {
        return fields.length === 0
          ? initialRef.current
          : {
              ...current,
              ...Object.fromEntries(
                fields.map((f) => {
                  return [f, initialRef.current[f]];
                }),
              ),
            };
      });
    },
    /**
     * Inertia's own semantics: no arguments clears everything, and otherwise a
     * field survives unless its name is listed *exactly*. Matching that here is
     * the point — a component clearing "items" does not clear "items.0.social",
     * and a mock that cleared by prefix would hide exactly that bug.
     */
    clearErrors: (...fields: string[]) => {
      return setErrors((current) => {
        return fields.length === 0
          ? {}
          : Object.fromEntries(
              Object.entries(current).filter(([key]) => {
                return !fields.includes(key);
              }),
            );
      });
    },
    setError: (key: string, message: string) => {
      return setErrors((current) => {
        return { ...current, [key]: message };
      });
    },
    transform: (fn: (data: TForm) => Record<string, unknown>) => {
      transformRef.current = fn;
    },
    get: submit("get"),
    post: submit("post"),
    put: submit("put"),
    patch: submit("patch"),
    delete: submit("delete"),
  };
}

export function Deferred({
  children,
}: {
  children: ReactNode;
  data: string | string[];
  fallback?: ReactNode;
}) {
  return <>{children}</>;
}

export function InfiniteScroll({ children }: { children: ReactNode }) {
  return <>{children}</>;
}

/**
 * The props the real `Link` acts on itself and never puts on the anchor.
 *
 * The mock used to spread everything it was handed, so a `<Link only={…}
 * preserveScroll>` — which is most of the paginated tables — printed a React
 * "does not recognize the prop" warning per attribute per render. A green suite
 * that always prints warnings is a suite whose warnings nobody reads, and these
 * are the same channel a genuine prop-type mistake would arrive on.
 */
const VISIT_PROPS = new Set([
  "method",
  "data",
  "replace",
  "preserveScroll",
  "preserveState",
  "only",
  "except",
  "headers",
  "queryStringArrayFormat",
  "async",
  "prefetch",
  "cacheFor",
  "onCancelToken",
  "onBefore",
  "onStart",
  "onProgress",
  "onFinish",
  "onCancel",
  "onSuccess",
  "onError",
]);

export function Link({
  href,
  children,
  ...props
}: { href: string | { url: string }; children?: ReactNode } & Record<string, unknown>) {
  const attributes = Object.fromEntries(
    Object.entries(props).filter(([prop]) => {
      return !VISIT_PROPS.has(prop);
    }),
  );

  return (
    <a href={typeof href === "string" ? href : href.url} {...attributes}>
      {children}
    </a>
  );
}

export function Head() {
  return null;
}
