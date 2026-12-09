import { defineCommand } from "citty";
import { print } from "../output";
import { clientFor, globalArgs, guard, wantsJson } from "./_shared";

export const whoami = defineCommand({
  meta: { name: "whoami", description: "Show the authenticated user" },
  args: { ...globalArgs },
  run: ({ args }) => {
    return guard(async () => {
      const api = clientFor(args);
      const res = await api.session.get();

      print(res.data?.data ?? {}, { json: wantsJson(args) });
    });
  },
});
