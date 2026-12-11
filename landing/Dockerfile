# syntax=docker/dockerfile:1
# Build from the repository root: docker build -f landing/Dockerfile -t zilfu-landing .
# Export the contract first with APP_URL=<application-origin> pnpm spec:export,
# or use pnpm build:images to export and build all images together.

FROM node:24.21.0-bookworm-slim AS base
WORKDIR /workspace

FROM base AS manifests
ENV PNPM_HOME=/pnpm
ENV PATH=$PNPM_HOME:$PATH
RUN corepack enable

# Use the exact pnpm version declared by the root packageManager field.
# Lockfile and app manifest changes can reuse the package manager installation.
COPY package.json ./
RUN corepack install

# Only these workspace packages are needed. Source edits do not reinstall dependencies.
COPY pnpm-lock.yaml pnpm-workspace.yaml ./
COPY landing/package.json ./landing/package.json
COPY packages/ui/package.json ./packages/ui/package.json
COPY packages/telemetry/package.json ./packages/telemetry/package.json

FROM manifests AS dependencies
RUN --mount=type=cache,id=zilfu-pnpm,target=/pnpm/store \
    pnpm --filter landing... install --frozen-lockfile --store-dir=/pnpm/store

FROM manifests AS production-dependencies
RUN --mount=type=cache,id=zilfu-pnpm,target=/pnpm/store \
    pnpm --filter landing... install --prod --frozen-lockfile --store-dir=/pnpm/store

FROM dependencies AS build
COPY packages/ui/src ./packages/ui/src
COPY packages/telemetry/src ./packages/telemetry/src
COPY packages/telemetry/consent.json ./packages/telemetry/consent.json
COPY openapi.json ./
COPY app/public/openapi.json ./app/public/openapi.json
COPY landing/app ./landing/app
COPY landing/content ./landing/content
COPY landing/public ./landing/public
COPY landing/resources ./landing/resources
COPY landing/scripts ./landing/scripts
COPY scripts/api-spec.mjs ./scripts/api-spec.mjs
COPY landing/react-router.config.ts landing/tsconfig.json landing/vite.config.ts ./landing/

# Vite embeds this public URL at build time; keep it after the dependency layers.
# Telemetry keys are read at runtime (app/lib/telemetry-config.server.ts), never built in.
ARG VITE_APP_URL
WORKDIR /workspace/landing
RUN API_SPEC_PREGENERATED=1 pnpm build

FROM base AS runtime
ENV NODE_ENV=production
ENV HOST=0.0.0.0
ENV PORT=3000

# Preserve pnpm's workspace links while excluding build tools and source files.
COPY --from=production-dependencies /workspace/node_modules ./node_modules
COPY --from=production-dependencies /workspace/landing/package.json ./landing/package.json
COPY --from=production-dependencies /workspace/landing/node_modules ./landing/node_modules
COPY --from=production-dependencies /workspace/packages/ui/package.json ./packages/ui/package.json
COPY --from=production-dependencies /workspace/packages/ui/node_modules ./packages/ui/node_modules
COPY --from=production-dependencies /workspace/packages/telemetry/package.json ./packages/telemetry/package.json
COPY --from=production-dependencies /workspace/packages/telemetry/node_modules ./packages/telemetry/node_modules
COPY --from=build /workspace/landing/build ./landing/build

WORKDIR /workspace/landing
USER node
EXPOSE 3000
CMD ["node", "node_modules/@react-router/serve/bin.cjs", "./build/server/index.js"]
