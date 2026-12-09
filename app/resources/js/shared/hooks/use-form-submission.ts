import { FormEvent } from "react";

export function useFormSubmission(handler: () => void) {
  return (e: FormEvent) => {
    e.preventDefault();
    handler();
  };
}
