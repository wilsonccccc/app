import type { FormDataConvertible } from "@inertiajs/core";
import { router } from "@inertiajs/react";
import { useState } from "react";
import { useSpace } from "@/shared/hooks/use-space";
import type { BioBlock } from "../types";

/** Create a new block or update an existing one from the block editor dialog. */
export function useSaveBioBlock() {
  const { space } = useSpace();
  const [processing, setProcessing] = useState(false);

  const save = (
    {
      block,
      type,
      content,
    }: { block: BioBlock | null; type: BioBlock["type"]; content: Record<string, unknown> },
    opts?: { onFinish?: () => void },
  ) => {
    setProcessing(true);

    const options = {
      preserveScroll: true,
      onFinish: () => {
        setProcessing(false);
        opts?.onFinish?.();
      },
    };

    if (block) {
      router.put(
        `/spaces/${space?.id}/bio/blocks/${block.id}`,
        { content: content as FormDataConvertible },
        options,
      );
    } else {
      router.post(
        `/spaces/${space?.id}/bio/blocks`,
        { type, content: content as FormDataConvertible },
        options,
      );
    }
  };

  return { processing, save };
}
