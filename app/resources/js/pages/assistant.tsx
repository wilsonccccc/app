import { Button } from "@zilfu/ui/button";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@zilfu/ui/empty";
import { SparklesIcon } from "lucide-react";
import type { ReactNode } from "react";
import { PAGE_SHELL_SCROLLER, PageShell } from "@/components/page-shell";
import {
  AssistantComposer,
  AssistantMessages,
  AssistantRequestError,
  useAssistantChat,
} from "@/features/assistant";
import { AppLayout } from "@/layouts/app-layout";
import type { Account } from "@/shared/types";

interface Props {
  /** Whether the server has an API key for its AI provider. */
  enabled: boolean;
  /** The current space's accounts, so a post waiting for confirmation can name them. */
  accounts: { data: Account[] };
  /** The zone a scheduled time is shown in. */
  timezone: string;
  /** The space the page is open in. Null when the person has none. */
  space_id: number | null;
}

/** What to tell the person when a message could not be answered. */
function failure(error: Error | undefined): string | null {
  if (!error) {
    return null;
  }

  const status = error instanceof AssistantRequestError ? error.status : null;

  if (status === 429) {
    return "You are sending messages too quickly. Wait a minute and try again.";
  }

  // Refused for what was sent, so sending it again cannot work.
  if (status === 422 || status === 413) {
    return "This chat can't take that message. Start a new chat and try again.";
  }

  return "The assistant could not answer. Try again in a moment.";
}

const SUGGESTIONS = [
  "Draft a post about our latest news for all my accounts",
  "What is scheduled for this week?",
  "Which of my posts did best this month?",
];

/**
 * The same header as Posts, Approvals and Inbox: the page's name as a small
 * label, and under it the one line that says where things stand.
 */
function Header({ headline, actions }: { headline: string; actions?: ReactNode }) {
  return (
    <header className="flex shrink-0 flex-col gap-4 px-6 pt-5 pb-4">
      <div className="flex min-w-0 flex-col gap-1">
        {/* Below md the layout's bar already names the page. */}
        <h1 className="hidden text-xs font-medium tracking-[0.12em] text-muted-foreground uppercase md:block">
          Assistant
        </h1>
        <div className="flex min-w-0 flex-wrap items-center justify-between gap-3">
          <p className="text-2xl font-semibold tracking-tight">{headline}</p>
          {actions}
        </div>
      </div>
    </header>
  );
}

function Assistant({ enabled, accounts, timezone, space_id: spaceId }: Props) {
  const { messages, pending, error, send, decide, stop, reset } = useAssistantChat();

  if (!enabled) {
    return (
      <PageShell variant="card">
        <Header headline="Not set up yet" />
        <Empty className="flex-1">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <SparklesIcon />
            </EmptyMedia>
            <EmptyTitle>The assistant is not set up</EmptyTitle>
            <EmptyDescription>
              It needs an API key from an AI provider. Whoever runs this server can turn it on by
              setting <code>ANTHROPIC_API_KEY</code>, or another provider with{" "}
              <code>AI_PROVIDER</code>, in the environment.
            </EmptyDescription>
          </EmptyHeader>
        </Empty>
      </PageShell>
    );
  }

  return (
    <PageShell variant="card">
      <Header
        headline={messages.length === 0 ? "New chat" : "Chat"}
        actions={
          messages.length > 0 && (
            <Button variant="outline" size="sm" className="h-8 text-xs" onClick={reset}>
              New chat
            </Button>
          )
        }
      />
      <div className={`${PAGE_SHELL_SCROLLER} px-4`}>
        <div className="mx-auto flex min-h-full w-full max-w-3xl flex-col py-6">
          {messages.length === 0 ? (
            <Empty className="flex-1">
              <EmptyHeader>
                <EmptyMedia variant="icon">
                  <SparklesIcon />
                </EmptyMedia>
                <EmptyTitle>What would you like to do?</EmptyTitle>
                <EmptyDescription>
                  Ask for a post, a schedule or your numbers. This chat is not saved: it ends when
                  you leave the page.
                </EmptyDescription>
              </EmptyHeader>
              <div className="flex flex-col gap-2">
                {SUGGESTIONS.map((suggestion) => {
                  return (
                    <Button
                      key={suggestion}
                      variant="outline"
                      size="sm"
                      onClick={() => {
                        return send(suggestion);
                      }}
                    >
                      {suggestion}
                    </Button>
                  );
                })}
              </div>
            </Empty>
          ) : (
            <AssistantMessages
              messages={messages}
              pending={pending}
              error={failure(error)}
              accounts={accounts.data}
              timezone={timezone}
              spaceId={spaceId}
              onDecide={decide}
            />
          )}
        </div>
      </div>

      <div className="shrink-0 px-4 pb-4">
        <div className="mx-auto w-full max-w-3xl">
          <AssistantComposer
            pending={pending}
            onSend={send}
            onStop={() => {
              return void stop();
            }}
          />
        </div>
      </div>
    </PageShell>
  );
}

Assistant.layout = (page: React.ReactNode) => {
  return <AppLayout title="Assistant">{page}</AppLayout>;
};

export default Assistant;
