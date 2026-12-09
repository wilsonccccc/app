import { defineCommand, runMain } from "citty";
import { version } from "../package.json";
import { accounts } from "./commands/accounts";
import { analytics } from "./commands/analytics";
import { health } from "./commands/health";
import { login } from "./commands/login";
import { logout } from "./commands/logout";
import { media } from "./commands/media";
import { posts } from "./commands/posts";
import { slots } from "./commands/slots";
import { spaces } from "./commands/spaces";
import { whoami } from "./commands/whoami";

const main = defineCommand({
  meta: {
    name: "zilfu",
    version,
    description: "Zilfu command-line interface",
  },
  subCommands: {
    login,
    logout,
    whoami,
    health,
    spaces,
    accounts,
    posts,
    slots,
    analytics,
    media,
  },
});

runMain(main);
