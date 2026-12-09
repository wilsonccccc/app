import { defineCommand } from "citty";
import { print } from "../output";
import { clientFor, globalArgs, guard, toSpaceId, wantsJson } from "./_shared";

const list = defineCommand({
  meta: { name: "list", description: "List connected accounts in a space" },
  args: {
    ...globalArgs,
    space: { type: "string", required: true, description: "The space id" },
  },
  run: ({ args }) => {
    return guard(async () => {
      const space = toSpaceId(args["space"]);
      const api = clientFor(args);
      const res = await api.accounts.list({ path: { space } });

      print(res.data?.data ?? [], {
        json: wantsJson(args),
        columns: ["id", "social", "display_name", "handler", "is_active"],
      });
    });
  },
});

export const accounts = defineCommand({
  meta: { name: "accounts", description: "Manage connected accounts" },
  subCommands: { list },
});
