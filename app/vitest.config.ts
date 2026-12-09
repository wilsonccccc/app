import { fileURLToPath } from "node:url";
import { defineConfig } from "vitest/config";

export default defineConfig({
  resolve: {
    alias: {
      "@": fileURLToPath(new URL("./resources/js", import.meta.url)),
    },
  },
  test: {
    include: ["resources/js/**/*.test.{ts,tsx}"],
    // Default env stays node (domain/lib unit tests); component tests opt into
    // jsdom per file via a `// @vitest-environment jsdom` docblock.
    setupFiles: ["resources/js/test/setup.ts"],
  },
});
