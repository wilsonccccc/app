import { defineCommand } from "citty";
import { print } from "../output";
import { clientFor, globalArgs, guard, wantsJson } from "./_shared";

export const health = defineCommand({
  meta: { name: "health", description: "Check the Zilfu API health" },
  args: { ...globalArgs },
  run: ({ args }) => {
    return guard(async () => {
      const api = clientFor(args, { requireToken: false });
      const res = await api.health.check();

      print(res.data ?? {}, { json: wantsJson(args) });
    });
  },
});
