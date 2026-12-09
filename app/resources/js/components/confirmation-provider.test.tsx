// @vitest-environment jsdom
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { useConfirmation } from "@/shared/hooks/use-confirmation";
import { ConfirmationProvider } from "./confirmation-provider";

function Asker({
  destructive,
  onAnswer,
}: {
  destructive: boolean;
  onAnswer: (answer: boolean) => void;
}) {
  const { confirm } = useConfirmation();

  return (
    <button
      type="button"
      onClick={async () => {
        onAnswer(
          await confirm({ message: "Delete this token?", confirmLabel: "Delete", destructive }),
        );
      }}
    >
      Ask
    </button>
  );
}

async function ask(destructive: boolean, onAnswer: (answer: boolean) => void) {
  render(
    <ConfirmationProvider>
      <Asker destructive={destructive} onAnswer={onAnswer} />
    </ConfirmationProvider>,
  );

  await userEvent.click(screen.getByRole("button", { name: "Ask" }));

  return screen.getByRole("button", { name: "Delete" });
}

describe("ConfirmationProvider", () => {
  it.each([true, false])(
    "resolves true only after confirmation (destructive=%s)",
    async (destructive) => {
      const onAnswer = vi.fn();
      const action = await ask(destructive, onAnswer);

      expect(action).toHaveAttribute("data-variant", destructive ? "destructive" : "default");
      expect(onAnswer).not.toHaveBeenCalled();
      await userEvent.click(action);

      await waitFor(() => {
        expect(onAnswer).toHaveBeenCalledExactlyOnceWith(true);
      });
      expect(screen.queryByRole("alertdialog")).not.toBeInTheDocument();
    },
  );

  it.each(["Cancel", "Escape"])("resolves false when dismissed with %s", async (dismissal) => {
    const onAnswer = vi.fn();

    await ask(true, onAnswer);

    expect(onAnswer).not.toHaveBeenCalled();
    if (dismissal === "Cancel") {
      await userEvent.click(screen.getByRole("button", { name: "Cancel" }));
    } else {
      await userEvent.keyboard("{Escape}");
    }

    await waitFor(() => {
      expect(onAnswer).toHaveBeenCalledExactlyOnceWith(false);
    });
    expect(screen.queryByRole("alertdialog")).not.toBeInTheDocument();
  });
});
