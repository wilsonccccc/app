## [1.23.0](https://github.com/zilfu/app/compare/v1.22.0...v1.23.0) (2026-12-12)

### Features

* **app:** add follow-up comments to linkedin posts ([521eabc](https://github.com/zilfu/app/commit/521eabca149ee648e21d36eef80c3f8cb392efd1))
* **app:** let ai assistants edit, delete and retry posts ([6ccf712](https://github.com/zilfu/app/commit/6ccf7121db81b88045bd835c18c218c683516dc7))
* **app:** let ai assistants use free slots, boards and first comments ([0da515a](https://github.com/zilfu/app/commit/0da515a3b29d09636eb252e759956bf495f7edac))
* **landing:** add a changelog page with a feed ([744541b](https://github.com/zilfu/app/commit/744541b8cdfdadc3d0f7807528b828f63c97f312))
* **landing:** show that zilfu is open source ([2ec4ee5](https://github.com/zilfu/app/commit/2ec4ee5dcf91fe0245adf9459f414ec3062be47a))

### Bug Fixes

* **cli:** stop warning that linkedin drops follow-up comments ([30131a5](https://github.com/zilfu/app/commit/30131a507ea2762505948a09d25a94267e706227))

### Refactors

* **app:** drop the post import rollout list ([d3c7adb](https://github.com/zilfu/app/commit/d3c7adbcf76c55c8ff204e45a16418a283aad25b))
* **app:** move post updating and retrying out of the controller ([251f8d3](https://github.com/zilfu/app/commit/251f8d3161c53c12def56363c7dac41dc12b00cd))
* **app:** move the queue, boards and comment logic into services ([21e33c5](https://github.com/zilfu/app/commit/21e33c5dd801cde1ede3e65993290bbb76f83d80))
* **app:** remove the app owner role ([de0f816](https://github.com/zilfu/app/commit/de0f81689395d7804e9d190499549c6ad221d402))
* **app:** stop requesting facebook read_insights ([e09512e](https://github.com/zilfu/app/commit/e09512e546206c3c7406cf8582d873c3845f3599))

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
