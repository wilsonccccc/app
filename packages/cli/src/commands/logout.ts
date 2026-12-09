import { defineCommand } from "citty";
import { clearConfig } from "../config";
import { guard } from "./_shared";

export const logout = defineCommand({
  meta: { name: "logout", description: "Remove stored credentials" },
  run: () => {
    return guard(() => {
      const removed = clearConfig();

      process.stdout.write(removed ? "Logged out.\n" : "No stored credentials found.\n");
    });
  },
});
