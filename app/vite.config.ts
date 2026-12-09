import { sentryVitePlugin } from "@sentry/vite-plugin";
import tailwindcss from "@tailwindcss/vite";
import react from "@vitejs/plugin-react";
import laravel from "laravel-vite-plugin";
import { defineConfig, loadEnv } from "vite";

export default defineConfig(({ mode }) => {
  // Load Sentry settings from .env, letting shell variables take precedence.
  const env = { ...loadEnv(mode, process.cwd(), "SENTRY_"), ...process.env };

  // Source maps are generated and uploaded to Sentry only when the build runs
  // with SENTRY_AUTH_TOKEN set (deploy); maps are deleted after upload so they
  // never ship to the public.
  const uploadToSentry = Boolean(env.SENTRY_AUTH_TOKEN);

  return {
    plugins: [
      laravel({
        input: [
          "resources/css/app.css",
          "resources/js/app.tsx",
          "resources/css/bio.css",
          "resources/css/report.css",
        ],
        refresh: true,
      }),
      tailwindcss(),
      react(),
      sentryVitePlugin({
        disable: !uploadToSentry,
        org: env.SENTRY_ORG,
        project: env.SENTRY_PROJECT,
        authToken: env.SENTRY_AUTH_TOKEN,
        telemetry: false,
        sourcemaps: {
          filesToDeleteAfterUpload: ["public/build/**/*.map"],
        },
      }),
    ],
    build: {
      sourcemap: uploadToSentry ? ("hidden" as const) : false,
    },
    server: {
      watch: {
        ignored: ["**/storage/framework/views/**"],
      },
    },
  };
});
