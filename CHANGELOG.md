## [1.22.0](https://github.com/zilfu/app/compare/v1.21.0...v1.22.0) (2026-12-12)

### Features

* **app:** show trial and payment status beside the plan in the backoffice ([fb22daf](https://github.com/zilfu/app/commit/fb22dafbd5e0d1a477fbd476e1c8e6edf34ad44a))

### Dependencies

* **deps:** upgrade laravel mcp to v1 ([c6ea59f](https://github.com/zilfu/app/commit/c6ea59f2e949c88efd2d2bdd6c67850d822b3bd9))

## [1.21.0](https://github.com/zilfu/app/compare/v1.20.4...v1.21.0) (2026-12-12)

### Features

* **app:** enable each social platform when its oauth keys are set ([107ed24](https://github.com/zilfu/app/commit/107ed2453edce5e565fa994b225ea76242208fb6))
* **app:** rate limit the mcp server ([d53f598](https://github.com/zilfu/app/commit/d53f598f44f01b116e4e05b5146a73e525123837))

### Bug Fixes

* **app:** count inbox replies against the publish limit ([ecf952e](https://github.com/zilfu/app/commit/ecf952e15b419807d13b9f3366fedfc451792453))
* **app:** rate limit media upload links ([7d19611](https://github.com/zilfu/app/commit/7d1961140acd3f7ab918134526e944b225af20a2))
* **app:** rate limit sending team invitations ([4ac26e0](https://github.com/zilfu/app/commit/4ac26e0934f8ae7ec432b38f28f8a3c67845eb2c))
* **app:** stop unrelated pages from sharing one rate limit ([6ef0637](https://github.com/zilfu/app/commit/6ef0637e5e913f7c21cb7c92457e84a8483ba5c1))

## [1.20.4](https://github.com/zilfu/app/compare/v1.20.3...v1.20.4) (2026-12-11)

### Refactors

* **landing:** read telemetry keys at runtime ([5ba0517](https://github.com/zilfu/app/commit/5ba0517e4b9dbeed53c2336499c29d84ec90d807))

## [1.20.3](https://github.com/zilfu/app/compare/v1.20.2...v1.20.3) (2026-12-11)

### Bug Fixes

* **landing:** add robots.txt ([2dd890a](https://github.com/zilfu/app/commit/2dd890ae9ae183c733e79775ef9870729a0bca1c))

## [1.20.2](https://github.com/zilfu/app/compare/v1.20.1...v1.20.2) (2026-12-11)

### Bug Fixes

* **app:** stop reporting rejected oauth tokens ([897a4d4](https://github.com/zilfu/app/commit/897a4d4f02ee5b277945612db2f86021391a831d))

## [1.20.1](https://github.com/zilfu/app/compare/v1.20.0...v1.20.1) (2026-12-11)

### Bug Fixes

* **app:** load stripe only when someone is about to pay ([295de88](https://github.com/zilfu/app/commit/295de889a318498bdb4d0bec20ebce5bddedace7))
