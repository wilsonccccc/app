import { defineCommand } from "citty";
import { print } from "../output";
import { clientFor, globalArgs, guard, wantsJson } from "./_shared";

const list = defineCommand({
  meta: { name: "list", description: "List spaces you can access" },
  args: { ...globalArgs },
  run: ({ args }) => {
    return guard(async () => {
      const api = clientFor(args);
      const res = await api.spaces.list();

      print(res.data?.data ?? [], {
        json: wantsJson(args),
        columns: ["id", "name", "timezone"],
      });
    });
  },
});

export const spaces = defineCommand({
  meta: { name: "spaces", description: "Manage spaces" },
  subCommands: { list },
});
