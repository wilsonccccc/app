import { Head } from "@inertiajs/react";
import { PAGE_SHELL_SCROLLER, PageShell } from "@/components/page-shell";
import { BioEditor, BioSetupForm } from "@/features/bio";
import type { BioBlock, BioFontOption, BioPage, BioThemeOption } from "@/features/bio";
import { AppLayout } from "@/layouts/app-layout";
import type { Account } from "@/shared/types";

interface Props {
  bioPage?: BioPage | null;
  accounts?: { data: Account[] };
  blocks?: { data: BioBlock[] };
  themes?: BioThemeOption[];
  fonts?: BioFontOption[];
}

function Bio({ bioPage, accounts, blocks, themes, fonts }: Props) {
  const fontPreviewHref =
    fonts && fonts.length > 0
      ? `https://fonts.bunny.net/css?family=${fonts
          .map((f) => {
            return f.bunny;
          })
          .join("|")}&display=swap`
      : null;

  if (!bioPage) {
    return (
      <PageShell
        variant="card"
        title="Bio Page"
        description="Create a link-in-bio page to share all your important links in one place."
        headerClassName="pb-4"
      >
        <div className={`${PAGE_SHELL_SCROLLER} px-5`}>
          <div className="mx-auto flex w-full max-w-xl min-w-0 flex-col gap-6 pt-6 pb-6">
            <BioSetupForm themes={themes ?? []} />
          </div>
        </div>
      </PageShell>
    );
  }

  return (
    <>
      {fontPreviewHref && (
        <Head>
          <link rel="stylesheet" href={fontPreviewHref} />
        </Head>
      )}
      <BioEditor
        bioPage={bioPage}
        accounts={accounts?.data ?? []}
        blocks={blocks?.data ?? []}
        themes={themes ?? []}
        fonts={fonts ?? []}
      />
    </>
  );
}

Bio.layout = (page: React.ReactNode) => {
  return <AppLayout title="Bio Page">{page}</AppLayout>;
};

export default Bio;
