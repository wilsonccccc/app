import { router } from "@inertiajs/react";
import { Button } from "@zilfu/ui/button";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@zilfu/ui/sheet";
import { RefreshCwIcon } from "lucide-react";
import { useMemo, useState } from "react";
import { EDGE_TO_EDGE } from "@/components/data-table";
import { MultiSelectFilter, type MultiSelectOption } from "@/components/multi-select-filter";
import { PAGE_SHELL_FLUSH_SCROLLER, PageShell } from "@/components/page-shell";
import {
  ApprovalDetail,
  ApprovalList,
  ApprovalStatusTabs,
  approvalUrl,
  useApprovalNavigation,
} from "@/features/approvals";
import type { ApprovalFilters, ApprovalTab } from "@/features/approvals";
import { PostComposer } from "@/features/posts";
import { AppLayout } from "@/layouts/app-layout";
import { usePermissions } from "@/shared/hooks/use-permissions";
import { useSession } from "@/shared/hooks/use-session";
import { cn } from "@/shared/lib/utils";
import type { Account, Paginated, Post, PostReview, Space } from "@/shared/types";

/** Completes the headline after the active tab's count. */
const HEADLINE: Record<ApprovalTab, string> = {
  waiting: "waiting for a decision",
  changes_requested: "sent back for changes",
  approved: "approved",
};

interface Props {
  space: Space;
  accounts: { data: Account[] };
  filters: ApprovalFilters;
  counts: Record<ApprovalTab, number>;
  reviews: Paginated<PostReview>;
  selected: PostReview | null;
}

function Approvals({ space, accounts, filters, counts, reviews, selected }: Props) {
  const [editPost, setEditPost] = useState<Post | null>(null);
  const [reloading, setReloading] = useState(false);
  const { user } = useSession();
  const { canApprove, canDelete, canEdit, canPublish, isReadOnly } = usePermissions();
  const navigation = useApprovalNavigation(filters, reviews.meta.current_page);

  const accountOptions = useMemo<MultiSelectOption[]>(() => {
    return accounts.data.map((account) => {
      return {
        value: String(account.id),
        label: account.display_name,
        account: {
          avatar: account.avatar,
          name: account.display_name,
          social: account.social,
        },
      };
    });
  }, [accounts.data]);

  const nextReviewId = useMemo(() => {
    if (!selected) {
      return undefined;
    }

    const index = reviews.data.findIndex((review) => {
      return review.id === selected.id;
    });

    return (
      reviews.data[index + 1]?.id ??
      reviews.data.find((review) => {
        return review.id !== selected.id;
      })?.id
    );
  }, [reviews.data, selected]);

  const afterDecision = () => {
    return router.visit(approvalUrl(filters, nextReviewId, {}, reviews.meta.current_page), {
      only: ["reviews", "selected", "counts", "approval_waiting"],
      preserveScroll: true,
      preserveState: true,
    });
  };

  const openEditor = (post: Post) => {
    setEditPost({ ...post, review: selected });
    navigation.closeReview();
  };

  const refresh = () => {
    return router.reload({
      only: ["reviews", "selected", "counts", "approval_waiting"],
      onStart: () => {
        return setReloading(true);
      },
      onFinish: () => {
        return setReloading(false);
      },
    });
  };

  const detail = (
    <Sheet
      open={selected !== null}
      onOpenChange={(open) => {
        return !open && navigation.closeReview();
      }}
    >
      <SheetContent
        side="right"
        showCloseButton={false}
        className="gap-0 overflow-hidden p-0 data-[side=right]:w-full data-[side=right]:sm:max-w-2xl"
      >
        {selected && (
          <>
            <SheetHeader className="sr-only">
              <SheetTitle>Review submission for {selected.post?.account.display_name}</SheetTitle>
              <SheetDescription>
                Review the post, publishing intent, feedback, and decision history.
              </SheetDescription>
            </SheetHeader>
            <ApprovalDetail
              key={selected.id}
              review={selected}
              spaceId={space.id}
              canApprove={canApprove}
              canComment={!isReadOnly}
              canEdit={canEdit}
              canPublish={canPublish}
              isRequester={selected.requested_by?.id === user?.id}
              onClose={navigation.closeReview}
              onDecision={afterDecision}
              onEdit={openEditor}
            />
          </>
        )}
      </SheetContent>
    </Sheet>
  );

  return (
    <PageShell variant="card">
      <header className="flex shrink-0 flex-col gap-4 px-6 pt-5 pb-4">
        <div className="flex min-w-0 flex-col gap-1">
          {/* Below md the layout's bar already names the page. */}
          <h1 className="hidden text-xs font-medium tracking-[0.12em] text-muted-foreground uppercase md:block">
            Approvals
          </h1>
          <p className="text-2xl font-semibold tracking-tight">
            <span className="tabular-nums">{counts[filters.tab]}</span>{" "}
            <span className="text-muted-foreground">{HEADLINE[filters.tab]}</span>
          </p>
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <ApprovalStatusTabs
            value={filters.tab}
            counts={counts}
            onChange={(tab) => {
              return navigation.applyFilters({ tab });
            }}
          />
          <div className="flex shrink-0 items-center gap-1">
            <MultiSelectFilter
              options={accountOptions}
              selected={filters.account_ids}
              onChange={(account_ids) => {
                return navigation.applyFilters({ account_ids });
              }}
              allLabel="All accounts"
              noun="accounts"
              className="mr-0"
            />
            <Button
              variant="ghost"
              size="icon"
              className="size-8"
              aria-label="Refresh approvals"
              onClick={refresh}
            >
              <RefreshCwIcon className={cn("size-3.5", reloading && "animate-spin")} />
            </Button>
          </div>
        </div>
      </header>

      <p aria-live="polite" className="sr-only">
        {counts.waiting} submissions are waiting for approval
      </p>

      <div className={cn(PAGE_SHELL_FLUSH_SCROLLER, EDGE_TO_EDGE, "flex flex-col pb-6")}>
        <ApprovalList
          reviews={reviews}
          tab={filters.tab}
          selectedId={selected?.id}
          onOpen={(review) => {
            return navigation.openReview(review.id);
          }}
          onPage={navigation.goToPage}
        />
      </div>
      {detail}

      <PostComposer
        intent="edit"
        open={editPost !== null}
        onOpenChange={(open) => {
          return !open && setEditPost(null);
        }}
        space={space}
        post={editPost}
        canPublish={canPublish}
        canDelete={canDelete}
        readOnly={false}
        onSuccess={() => {
          setEditPost(null);
          router.reload({ only: ["reviews", "selected", "counts", "approval_waiting"] });
        }}
      />
    </PageShell>
  );
}

Approvals.layout = (page: React.ReactNode) => {
  return <AppLayout title="Approvals">{page}</AppLayout>;
};

export default Approvals;
