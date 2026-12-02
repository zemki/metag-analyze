# Merge plan: Helge's MART work back into metag-analyze

MeTag is live, so metag-analyze stays the home of both MeTag and MART. Helge's `zemki/mart-web` was an extraction he was not supposed to make. Rule (Alessandro, 2026-10-27): adopt whatever helps MART and keeps MeTag working; leave the rest of the extraction behind. Details of every change: vault note `Weizenbaum - MART/2026-10-27 - mart-web Merge Report.md`.

Facts this plan relies on:
- **No fresh database, no squashed migrations, no single-database merge.** MeTag production data lives in the current schema. Deploys stay a normal pull, `composer install`, `migrate`.
- Helge's work is two different things:
  - **9 later commits** (`975b6b5..bb5a23f`, 2026-09-03 to 09-09): fixes to mail, push, roles, email change, scheduler, footer. They touch files we still have, so they are cherry-picked, which keeps Helge as author.
  - **The extraction commit** `02d8fd7`: MeTag deletion, one database, flat models, 4 baseline migrations, `/api/mobile` URLs. Never applied. Its few real MART improvements are re-implemented against `App\Mart` (Stage 2).
- Simulated on 2026-10-27 in a throwaway clone: 2 of the 9 picks are clean, up to 7 stop on conflicts, mostly `.env.example`. Git maps his `MobileApiController` changes onto our `MartApiController` by itself. The picked code uses only classes and fields ours already has (`User`, `Role`, `Cases`, `MartSchedule` fields), so nothing binds to the wrong model.

## Decisions

| # | Question | Recommendation |
|---|---|---|
| D1 | Adopt Helge's `/api/mobile` URLs? | **Decided: yes, with the old URLs kept as aliases.** `/api/mobile` is MART only (MeTag's login, QR login, v1 and v2 stay as they are). `/api/mart/*` and `/mart-api/*` keep working as aliases; their removal is not scheduled (2026-11-03). |
| D2 | Helge continues in metag-analyze, and mart-web is archived | Alessandro tells Helge (and Roland, if needed). Not a code step. |

Commits and pushes happen only after Alessandro approves each one.

## Stage 1: Cherry-pick Helge's later commits
**Goal**: Branch `mart-web-port` off `main` with Helge's 9 fix commits, MeTag still working.
**Steps**:
1. Commit the uncommitted 2026-10-22 work on `main` (Jest harness, axios, AGENTS.md, CreateProject spec).
2. `git switch -c mart-web-port`, then `git cherry-pick -x 02d8fd7..bb5a23f` (the remote `martweb` is already there). `-x` records each source hash.
3. Resolve each stop with these rules:
   - **Leave out his downgrades:** no `APP_KEY` in `about` (`AppServiceProvider`), docs protection on with an empty password (`.env.example`), mail fallback `smtp` not `log`, footer owner not "ACME Inc.", `TELESCOPE_ALLOW_ACCESS` honoured only in local.
   - **Keep ours:** `package-lock.json`, `composer.lock` (no dependency changes in his).
   - **Keep `routes/mobile.php`** (per D1), with his controller names swapped for ours: `MobileAuthController` to `MartAuthController`, `MobileApiController` to `MartApiController`, `UploadController` to `MartFileController`. The method names already match. Register it under `api/mobile` in `RouteServiceProvider`, as he did. Keep `routes/mart_api.php` and the `/api/mart` group as the aliases, and add `device-token` there too.
   - **Keep his `DOCS/API.md`**, with a note on the aliases and the throttle line corrected (see Stage 3).
   - **Keep a `User::saveDeviceId` shim** that calls his new `addDeviceToken`. The pick deletes it cleanly, but MeTag login still calls it (`ApiController.php:114`, `:584`), so MeTag login would crash.
   - **Fix the `fcmToken` owner bug while resolving:** device-infos stores the token on the bearer user, never on the user named in the body.
   - `InstallMetagCommand`, `Cases.php`, the two password blade views, `DOCS/README.md`: hand-merge.
**Success Criteria**: Pest green, MeTag tests included. `php artisan schedule:list` shows `notifications:check` as a command.
**Tests**: HTTP tests for device-token register, unregister and the 10-token cap. Device-infos with another user's email returns 403. MeTag login still stores a device id. His `MobileApiRoutingTest` with the old-prefix test inverted: old and new URLs both answer.
**Status**: Complete (2026-10-29). Local `mart-web-port`: 9 picks plus `0c2f7c2` with our adjustments and tests. Pest 188 passed, 1 skipped; Jest 28 passed. Not merged into main, not pushed.

## Stage 2: Re-implement the MART improvements from his extraction
**Goal**: The MART gains buried in `02d8fd7`, rebuilt on our `App\Mart` models and two databases. His code is the spec, not a patch.
**Steps**:
1. Item options (`randomizationGroupId`, `randomizeAnswers`, `itemGroup`, `posterUrl`) saved into the question config and read back; `noValueAllowed = !is_mandatory`. Today the editor sends them and the backend drops them (`AddEditQuestionnaireDialog.vue`, `Resources/Mart/QuestionSheetResource.php`).
2. `scaleId` unique across the payload (`questionnaireId*1000 + index + 1`), after Stefan confirms the app looks scales up by id (`Resources/Mart/ScaleResource.php`).
3. One `calculateMartDynamicEndDates` instead of three copies (`ApiController.php:449`, `MartApiController.php:715`, `MartAuthController.php:426`). Apply `start_hours_after_login` there; today only the MeTag login path applies it.
4. Small ports: `TrustProxies` from env, `DocsBasicAuth` protection toggle defaulting to on.
5. Tests: take the added assertions from his renamed copies of our tests (`MobileApiTest` vs our `MartApiTest`, and so on). Adapt his new files to `App\Mart`: `CaseStatusTest`, `EntryRelationsTest`, `ProjectOptionsPersistenceTest`, `ScheduleEndDateTest`, `ProjectDuplicationContentTest`.
**Success Criteria**: Structure payload has unique `scaleId`s and the saved item options. Pest green.
**Tests**: The ported tests above, plus a 24 h delay test for first login.
**Status**: In Progress (2026-10-29). Steps 1, 3, 4, 5 done on `mart-web-port`, uncommitted; step 2 (`scaleId`) moved to Stage 6, since the app's code settles it. The ported tests also caught and fixed: `Cases::firstDay()` never reaching `startDay:`, `Entry::cases()` on a missing column, a MART project without options getting MeTag-shaped options, and a project edit without `inputs` returning 500. `ProjectDuplicationContentTest` not ported: our `ProjectDuplicationMartTest` already covers it. Pest 222 passed, 1 skipped; Jest 28 passed.

## Stage 3: Inherited bugs that exist in ours
**Goal**: Fix what both repos got wrong, each with a failing test first.
**Steps**:
1. Upload answers never link to entries: `photoUpload` vs stored `photo/audio/video` (`MartApiController.php:347`).
2. Notification daily limit never applies: it reads `_mart_metadata` from `entries.inputs`, which nothing writes (`NotificationChecker.php:142`). Count MART entries by questionnaire instead.
3. Throttle: the api group's 120/min caps the documented 300/min (`Kernel.php:71`, `routes/mart_api.php:12`).
4. `MartAuthSeeder` and `PlaywrightUserSeeder` run on every `db:seed`; limit them to local and testing (`DatabaseSeeder.php`).
5. Two `env()` calls outside config break under `config:cache` (`ApiController.php:135`, `ProjectCasesController.php:390`).
**Success Criteria**: Each item has a test that failed before. Pest and Jest green.
**Status**: Done on `mart-web-port` (2026-10-29), uncommitted, to be committed next week before the re-stamp. Throttle turned out worse than planned: an unnamed throttle keys by user/IP only, so the group's 120 and a route's limit shared one counter and counted each request twice (data routes capped at 60/min, `/api/mart` auth at 15/min). Fixed by registering the MART route files with `bindings` only and giving the `/api/mart` auth throttles their own key prefix. Seeders: Playwright admin only in local/testing, MART test token everywhere except production. MeTag routes in `routes/api.php` had the same double count; fixed the same way with key prefixes, at Alessandro's request. MeTag login is 30 per minute per IP (decided 2026-11-04, replacing 10 per hour, so groups on one network can log in). Review of 2026-11-04 fixed four more: `notification:cleanID` wiping active MART tokens, `NotificationChecker` crashing on a missing profile, a deleted case or a case without a user, and the `/api/mobile` auth throttles sharing a counter. Open from that review: bearer user not checked against the case on submit, structure and file upload; Playwright seeder still runs on metagtest (APP_ENV=local); `max_daily_submits` 0 divides by zero; `role:cleanup` can duplicate assignments; notifications are queued, so send-then-stamp only holds on a sync queue.

## Stage 4: App and docs
**Steps**:
1. With Stefan: move the app to `/api/mobile`, add `device-token`, `fcmToken` and `push_token_registered` to `martTypes.ts`, and agree the `scaleId` change. The old URLs stay as aliases with no removal date (decision 2026-11-03), so the upload response's `fileUrl` (`/mart-api/files/...`, `MartFileController.php:153`) keeps working as it is. Helge's Postman collections, now in untracked `bruno/mart-postman-helge`, cover both URL sets.
2. Docs: done on `mart-web-port` (2026-11-04), uncommitted. `/api/mobile` is the primary API (Alessandro, 2026-11-04): `fileUrl` and `/docs/api` use it, `DOCS/MART/API.md` is the single API guide (Helge's `DOCS/API.md` removed), `DOCS/DEPLOYMENT.md` rewritten for this repo and checked against the code, AGENTS.md, ADMIN_GUIDE.md and INSTALLATION.md updated.
**Status**: Not Started

## Stage 5: Deploy
**Steps**:
0. Done 2026-11-04 (main `3eb1841`, `mart-web-port` `8f1acea`); only repeat it if older-dated local commits need moving again. Before the first push, and before `main` is fast-forwarded onto `mart-web-port`, re-stamp the local commits. Ours get that day's author and commit date; Helge's keep him as author with his September dates, only their commit date moves. Tested on a scratch clone 2026-10-29: same tree, messages and `cherry picked from` lines kept.
   ```
   git switch main
   git commit --amend --no-edit --reset-author
   git switch mart-web-port
   git rebase --force-rebase --exec 'test "$(git log -1 --format=%an)" = "helge-hb" || git commit --amend --no-edit --reset-author --quiet' main
   ```
1. metagtest: pull, `composer install`, `migrate` (no new migrations expected), set `TRUSTED_PROXIES` and the `MAIL_*` names his mail config reads. Smoke test MeTag login and the MART app.
2. Production the same way, then push `main` after approval.
3. Helge works on branches in metag-analyze; `zemki/mart-web` is archived (D2).
4. Upload limits on metagtest (gap 2, 2026-11-10). The app sends files as base64 JSON, about 1.37 times the file. A 20 MB file (the editor default) is a 27 MB body and about 180 MB peak memory before the framework; 50 MB (the cap) is 68 MB and about 440 MB. Check `post_max_size`, `memory_limit` and nginx `client_max_body_size`, which only read the server. Too low means a 413 or 500, and the app then drops the whole submit. Also check that the server's libmagic sniffs the 17 offered formats as the local PHP 8.3 does (an older one reports FLAC as `audio/x-flac`, which the whitelist refuses).
**Status**: Not Started

## Stage 6: What the API sends the app (gap list, project 1)
**Goal**: The structure payload matches what the 24 August app build reads, and answers land on the right question. Plan approved 2026-11-06; details in the gap list and in the side-session note `plan-mart-api-gaps.md`.
**Steps**:
1. Gap 4: `scaleId` = `questionnaireId * 1000 + index + 1`, identical `options` share the first id. Fix the submit lookup: it used `itemId - 1` as a DB position, but the editor saves positions from 1.
2. Gap 3: "other" as a `radio`/`checkbox` option with `value: "text"` plus `textOptions.type`. Editor choice of single or multi line.
3. Gap 5: `textOptions.placeholder`.
4. Gap 6: `options.defaultValue`, only when set, plus the editor field.
5. Cast `jumpCondition` to an integer.
6. Gap 10: audit stored answers, exports and the jump conversion, then report. No change until Alessandro approves.
**Success Criteria**: Each gap has a test that failed before. Pest and Jest green. `DOCS/MART/API.md` updated.
**Tests**: `tests/Feature/MartScalePayloadTest.php`, a Jest spec for the editor's save payload.
**Status**: In Progress (2026-11-06). Steps 1-6 committed (`6c05ce2`, `9bd03c4`, `b6dbe7c`, `be38fff`, `c10f214`, `2eb333b`). Nothing pushed. Clearing the MART test answers on metagtest is Alessandro's deploy step.

## Stage 7: Remaining project 1 gaps (Roland's go, 2026-11-09)
**Goal**: Gaps 1, 2, 7, 8, 9, 12 and 13 from the gap list built, so Roland can test before the meeting on 17 or 18 November. Gap 11 (`language`) is out of scope (Stefan, 2026-11-09).
**How the work is split**:
- **Research first, in parallel, read only.** Three agents, no edits:
  - R1, gaps 1 and 2: what the 24 August APK (`F:\mart-stefan\apk`) and `martTypes.ts` read for `rangeValues` and `fileUpload`/`fileUploadOptions`, what the app posts on submit and upload for each, `allowedFormats` with the leading dot, fixtures scales 16, 301 and 501, and what the researcher views and exports do with an unknown type (`inputRenderers.js`, `scaleHelpers.js`, `UnknownTypeStub.vue`).
  - R2, gaps 7, 9, 12 and 13: how a stored answer is linked to its question (position or a stable id). If it's position, reordering a questionnaire that already has answers remaps them, and gap 13 needs a decision. Also: whether the app accepts a scale on an item with no item ID (`MartStructureResource.php:80` skips display items), the editor spots in `AddEditQuestionnaireDialog.vue`, and what the API sends for progress bar and notifications when a data donation questionnaire hides them.
  - R3, gap 8: units and app behaviour of `minBreakBetweenDataDonationQuestionnaires` and `minBreakBetweenAndroidStats` (project 1 has 1 and 6), and where `projectOptions` are stored (`editproject.vue`, `ProjectOptionsResource.php`).
- **Build one gap at a time, in this checkout.** Six of the seven gaps touch `AddEditQuestionnaireDialog.vue`, every gap edits `EXPECTED_DIFFERENCES` in `MartReferenceParityTest`, and there's one test database pair whose MART side isn't rolled back, so parallel builds would conflict.
- **Per gap**: a build agent writes the failing test, then the code, and leaves the tree uncommitted. A fresh review agent reads only the diff. Then I run Pint, the full Pest suite and Jest, and show the commit message. Alessandro commits, then the next gap starts.
- **Every build brief says**: no commits, no `npm run build`/`dev`, no `php artisan serve` or `db:seed`, no `.env*` changes. Update `DOCS/MART/API.md` for any payload change, and `MartReferenceProjectSeeder` when a seeded type changes (it seeds `rangeValues` as radio and `fileUpload` as photo).
**Order**: 1 `rangeValues`, 2 `fileUpload`, 7 scale on display items, 9 `posterUrl` and `randomPositionWithinQuestionnaire` editor fields, 8 minimum breaks, 12 hide progress bar and notifications on data donation questionnaires, 13 reorder questions. Then a small extra commit: project duplication copies `image_url` and `video_url`, which it drops today.
**Last step (Alessandro, 2026-11-10)**: once every fix is committed, write a manual check list for Alessandro in three rounds: (1) his computer, (2) staging (metagtest), (3) the APK on a phone, later. Each round checks that MeTag still works (it is live) and that each MART change works, step by step with what he should see.
**Research results (2026-11-10)**: all three reports are in and the key claims were checked against the code and the app.
- Answers are stored by question UUID; the app sends them under `itemId = position`. A reorder is the one change a stale phone can't detect.
- The app uploads with `file_type: "file"`, which the server refuses, and then drops the whole submit. Gap 2's server fix and new scale type ship in one commit.
- Editor saves erase `posterUrl` and `randomPositionWithinQuestionnaire` (fixed in gap 9). A display item saved as mandatory makes every submit fail (fixed in gap 7).
- Both minimum breaks are in hours and apply only when sent.
**Check of 2026-11-11 (before the gap 8 commit)**: gaps 1, 2, 7, 9, 8 and the upload and email fixes match the August app's code; where martTypes.ts differs (`fileType`, dot-less formats, upload request shape) the app wins. Live Directus project 1 (read only) matches Helge's export for every Stage 7 feature (scales 16, 301, 501, 11, poster and random position items, breaks 1 and 6). Directus changed elsewhere since the export: a Vimeo item in questionnaire 1, four image items in questionnaire 6, text typos, timers on scales 12 and 14 without `showCountdown`, plural `minBreakBetweenQuestionnaires` (the app reads the singular, default 30), numeric `itemGroup`s, an item `buttonText` the app ignores. Open risk found: video and audio `maxFileSize` above 50 MB (project 1 scale 504 has 100; no value means 200 MB for video in the app) lets a file through the app that the server refuses, which drops the whole submit.
**Decisions (Alessandro, 2026-11-10)**:
- Gap 13: lock the order. Once a questionnaire has entries its existing questions can't be moved; new ones can be added at the end; deleting works as today. Stable item IDs were reviewed adversarially and judged more than needed now.
- Gap 2: SVG stays out (one parity line stays, with the reason). The upload owner check (bearer user owns the case) goes into gap 2.
**Success Criteria**: Each gap's lines are gone from `EXPECTED_DIFFERENCES` (gaps 1, 2, 7, 8, 9), or a new test covers it (12 and 13, editor only). Pest and Jest green after every gap. At the end the list only holds the lines marked "Sent by MART only" and "Not in the gap list".
**Tests**: Parity test, `MartScalePayloadTest`, submit and upload tests for the new types, Jest specs for the editor's save payload.
**Not in this stage**: the open Stage 3 review items for submit and structure (upload is in gap 2), the `EntryController::destroy` bug, and the case page showing no MART answers (`Cases.php:594`; the Excel export is the only view).
**Status**: In Progress. Gap 1 (rangeValues) committed as `0534d2c` (Pest 414 passed, 1 skipped; Jest 91 passed). Gap 2 (fileUpload) committed as `ca206d9` (Pest 459 passed, 1 skipped; Jest 117 passed). Two existing bugs from the gap 2 review fixed: audio recordings (MP4/WebM/3GP) and WAV/AAC files accepted for audio as `2277b2d`; the submit email compared without case as `30d85dd` (Pest 471 passed, 1 skipped; Jest 117 passed). Gap 7 (answer options shown disabled on display items, plus the mandatory display item and display-only questionnaire submit fixes) committed as `3feb611` (Pest 496 passed, 1 skipped; Jest 140 passed). Gap 9 (posterUrl and randomPositionWithinQuestionnaire in the editor, kept on save, checked by closures; plus clearing a question's image or video URL sent as null) committed as `f01ed46` (Pest 517 passed, 1 skipped; Jest 161 passed). Gap 8 (both minimum breaks in the payload, the project editor for MART projects only, and the seeder) committed as `31e3e3a` (Pest 524 passed, 1 skipped; Jest 175 passed). Gap 12 (progress bar and notification settings and badges hidden on data donation questionnaires, saved as true/false; plus a new donation questionnaire saved without a start date) committed as `09f7333` (Pest 525 passed, 1 skipped; Jest 195 passed). Not fixed, noted: the server's NotificationChecker ignores the donation flags, so a repeating questionnaire with notifications later turned into a donation one could keep its planned notifications. Gap 13 (question order locked once a questionnaire has answers, up/down buttons in the editor, `has_entries` on the list) committed as `03e47f0` (Pest 538 passed, 1 skipped; Jest 222 passed; 539 passed after the hotfix merge). All seven gaps are done. The extra commit (project duplication copies each question's `image_url` and `video_url`) is `f156f78` (Pest 545 passed, 1 skipped; Jest 222 passed). The manual check list is written: `MANUAL_CHECKS.md` (untracked), round 1 on Monday 2026-11-16. Nothing from this branch pushed.
**Security hotfix (2026-11-11)**: GHSA-f9x3-7vq9-cph6 (TokenGuard bypass, fixed in Laravel 11.56.1). `e18ccb0` on top of production's `c111fa1` updates only `laravel/framework` to 11.57.1 in `composer.lock`; pushed to GitHub `main` and deployed on production the same day (verified read only: commit, version, patched `TokenGuard.php`, login page 200). `APP_DEBUG` set to false on production the same day.
**Symfony hotfix (2026-11-12)**: Batch 1 of the Dependabot triage (report in the side session `metag-dependabot`): `df83b59` on top of `e18ccb0`, `composer.lock` only (symfony/* 7.3 → 7.4.22/7.4.23, for the pre-auth Cache-Control ReDoS and the mail address CRLF injection) plus `tests/Feature/MailAddressLineBreakTest.php`; pushed to GitHub `main`, deployed, CI green, verified read only. Both hotfixes are merged into local `main` (`6bf0e9d`, lock rebuilt with `composer update laravel/framework "symfony/*" dedoc/scramble --no-blocking`, so Laravel 11.57.1 and Scramble 0.13.53) and into `mart-web-port` (`b6e586c`); none of the merges pushed. Pest on `mart-web-port` with gap 13's uncommitted work: 539 passed, 1 skipped. Batches 2 and 3 (same day): `c57307e` (PhpSpreadsheet 1.30.8, Laravel Excel 3.1.70, jmespath 2.9.2) and `b3e62ee` (Filament 4.16.2, Livewire 3.8.11 with its assets republished, tiptap 2.2.1), lock plus Filament's font files and `AdminPanelTest`; pushed, deployed, verified read only. Merged into local `main` (`0eb310a`, audit 56 → 30) and `mart-web-port` (`04e4bd7`, Pest 544 passed, 1 skipped). metagtest got the same two batches on its own lock (`dcef3b4`, `b498927`). Blade Icons components turned off app-wide (`config/blade-icons.php`), which stops a scan of 1,329 SVGs on every request (about 40 ms on production) and about 66 s of the test run: `97028d1` on `main` and `fbebe34` on `mart-integration`, both deployed; local `main` has it (`f3bbc33`), `mart-web-port` not yet (merge after Monday's checks). **2026-11-16**: test speedups `e9910f0` (Sleep::fake, duplicates removed), batch 4 `e0e7ed5` (guzzle 7.16.1, commonmark 2.10.7, altcha 1.3.3, protobuf, grpc, psysh, flysystem) and the access hotfix `0cc136f` (Notification Center and duplicate now need project access; Leave Project sends and requires `project`, which used to detach every invitation) on GitHub `main`; deployed on production, CI green, verified read only. Local `main` merged them (`8d1be8e`, Pest 187 passed, Jest 29). `mart-web-port` gets `main` after today's round 1, plus the test duplicate removal `2b86c70`. Found by the docs and frontend reviews and still open: the login lockout is never enforced, a participant can download another participant's upload by id, the case list's Entries/Status sort and the Pending filter are broken (MeTag), doc fixes in `F:\worktrees\metag-docs-sync`, editor fixes in `F:\worktrees\metag-ui-quick-wins`. metagtest keeps the Notification Center gap until it switches to `mart-web-port`. Still open: npm with the `main` release; Laravel 12 (Laravel 11 gets no more security fixes; Laravel advisory #214 stays open until then).
**metagtest hotfix (2026-11-12)**: `f50ac4b` on `mart-integration` (pushed, deployed by Alessandro, verified read only: Laravel 11.57.1, http-foundation 7.4.23, mime 7.4.22, Scramble 0.13.53, TokenGuard md5 matches, clean `git status`). Its lock starts from the one installed on metagtest, which held an uncommitted April update (Filament 4.10.1, Telescope 5.20.0); the old lock is saved as `~/composer.lock.before-hotfix` there. mart-web on metagtest (Laravel 11.51.0, token guard in `routes/mobile.php`) stays disabled. For the staging round: `mart-web-port` lacks `35ea3c6` (Telescope ignores 404s) and `f50ac4b`, its lock has Filament 4.9.4 (a downgrade on metagtest), and the MART tables already exist in metagtest's database: `migrate:mart` copies their history from the main `migrations` table on its first run (`MigrateMart::copyHistoryOnFirstRun`), so nothing runs twice; check `php artisan migrate:mart --status` there before and after. Locally (checked 2026-11-12): main has no pending migrations, the MART database has no history yet (first `migrate:mart` still to run), and `public/build` dates from 2026-10-22, older than the editor changes. The Apache switch scripts in `mart-web` run `artisan` as root in the wrong folder (`cd ... & php artisan`).

## Not taken from mart-web
MeTag removal, the single database, flat models and dropped `mart_` prefix, the 4 baseline migrations, `check-access` accepting non-MART projects, and the Docker stack (built for one database; optional later).

## After the merge (contract work, separate)
`rangeValues`, `fileUpload`, answer validation, token expiry, `language`, the two `minBreakBetween*` fields, "other" options per the new spec, MART case completion.

## Effort (guesses)
| Stage | Hours |
|---|---|
| 1 Cherry-pick, resolve, `/api/mobile` routes | 4 |
| 2 Re-implement MART improvements | 5 |
| 3 Inherited bugs | 3 |
| 4 App and docs | 1.5, plus Stefan's time |
| 5 Deploy | 1.5 |
| **Total** | **about 15** |

Remove this file once all stages are done.

## MART test seeders (approved 2026-11-08)
Full plan: `plan-mart-seeders-build.md` in the side-session notes.

### Stage S1: Reference project seeder
**Goal**: Directus project 1 seeded through `App\Mart` models in the editor's config format, from scrubbed fixtures.
**Success Criteria**: Seeds unattended on the test DBs. Payloads posted to the store route give identical rows. No personal data in the fixtures.
**Tests**: Store-route equivalence, smoke test.
**Status**: Complete (6c8d32e)

### Stage S2: Parity test
**Goal**: Structure endpoint compared with the fixtures, differences pinned in an expected list grouped by gap.
**Success Criteria**: Difference list equals the expected list exactly.
**Tests**: `MartReferenceParityTest`.
**Status**: Complete (6c8d32e)

### Stage S3: Staging and demo seeder fixes
**Goal**: Valid types and keys, single choice kept, answers from 1 via `submitEntry`, no 0 on range, positions from 1, unattended path, existing users untouched.
**Success Criteria**: Each seeder runs once on the test DBs and its structure has only types the app knows.
**Tests**: One run test per seeder.
**Status**: Complete (cf03f0b). Follow-up e6886f8: staging projects start today

## Web interface language switch (approved 2026-11-24)
Roland (2026-11-24) agreed: we send him every interface text in a two-column table with the English filled in, he adds the German, we load it. Scope: the whole researcher interface, MeTag pages included. The choice is saved per user (`users.locale`); before login the browser language decides. Filling in `de.json` waits for Roland's table.

### Stage L1: Remove Lingua leftovers
**Goal**: No trace of the removed `alessandrobelli/lingua` package: `config/lingua.php`, `resources/views/vendor/lingua/`, the admin "Translations" nav link, `LINGUA_ADMIN` in the env examples.
**Success Criteria**: No `lingua` reference outside old migrations. The `users.linguaprojects` column stays until Alessandro decides (dropping it touches production data).
**Tests**: Full Pest run.
**Status**: Complete (2026-11-24). Also removed the never-installed `translation-manager` views and config. `users.linguaprojects` kept, pending a decision.

### Stage L2: Locale switch
**Goal**: `users.locale` column, `SetLocale` middleware (user's choice, else browser language, else `en`) on the web group and the Filament panel, `POST /locale` to save it, an EN/DE switch in the navbar.
**Success Criteria**: A user who picks `de` gets `de` on every page and in `/admin`; an unknown locale is refused with 422; a guest gets the browser language.
**Tests**: `LocaleSwitchTest`.
**Status**: Complete (2026-11-24). `LocaleSwitchTest` 10 passed.

### Stage L3: German Laravel files
**Goal**: `resources/lang/de/{auth,passwords,pagination,validation}.php` with the same keys as the English ones.
**Success Criteria**: Validation errors come out in German under `de`.
**Tests**: Key parity test between `en` and `de`.
**Status**: Complete (2026-11-24). `GermanLangFilesTest` 9 passed. Attribute names (e.g. `email`) stay English inside the German messages.

### Stage L4: Hardcoded texts through the translation lookup
**Goal**: The remaining literal interface texts (project settings labels, `MartEntryTable`, `MartQuestionsModal`, `MartQuestionnaireController` messages, the nav) go through `trans()` / `__()`.
**Success Criteria**: The export in L5 lists them; nothing changes in English.
**Tests**: Full Pest and Jest runs.
**Status**: Complete (2026-11-24). Whole portal wrapped (Vue, Blade, web controllers, Filament, app.js); runtime keys declared in `en.json`. Pest 641 passed, 1 skipped; Jest 278 passed. The export lists 922 texts. Left as they are: a few keys still built by concatenation in the MART editor, the store-badge fragments on the 401 page, and the pagination aria-label (a `Pagination` key collides with `pagination.php` on Windows).

### Stage L5: Export and import of interface texts
**Goal**: `translations:export {locale=de}` writes an .xlsx (English, German) of every literal key used in `resources/js`, `resources/views` and `app`; `translations:import {file} {locale=de}` writes the filled-in German into `resources/lang/de.json`.
**Success Criteria**: Round trip export, fill, import gives a `de.json` with the filled rows only; existing translations are prefilled in the export.
**Tests**: `TranslationExportImportTest`.
**Status**: Complete (2026-11-24). `TranslationExportImportTest` 17 passed. Group keys like `auth.failed` are left out (translated in the PHP files).

### Stage L6: Translations page in the admin (approved 2026-11-24)
**Goal**: Filament page "Translations": download the spreadsheet, upload the filled-in one. The upload is parsed and discarded; its translations go to `storage/app/lang/{locale}.json` (`config('app.translations_path')`), which overrides `resources/lang/{locale}.json` for both `window.trans` and `__()`. Export and import logic shared with the commands in `App\Helpers\InterfaceTranslations`.
**Success Criteria**: An upload on a server never writes into the code folder; a later `git pull` can't overwrite it.
**Tests**: `TranslationsPageTest`, `UploadedTranslationsTest`, `TranslationExportImportTest`.
**Status**: Complete (2026-11-24). Pest 652 passed, 1 skipped; Jest 278 passed.

### Stage L7: Safety review of the translation feature (2026-11-24)
**Goal**: Close what an uploaded spreadsheet or a non-admin could abuse.
**Done**: The import refuses translations that add HTML or change `:name` / `{name}` placeholders (some texts render through `v-html` and `HtmlString`); the Xlsx reader only (no HTML/XML/CSV auto-detect), data only; the locale can't name a path; uploads max 2 MB; Settings escapes its translated warning; the locale switch redirects only within the site; Settings and Translations override `canAccess()` (the panel's admin check already runs on Livewire requests through Filament's persistent `Authenticate`). Guard tests: `TranslationAndAdminGuardsTest`.
**Status**: Complete. Pest 671 passed, 1 skipped; Jest 278 passed. Patch releases applied (Filament 4.17.0, Livewire 3.8.12, PhpSpreadsheet 1.30.9, Laravel 11.57.2, plus their dependencies; `--no-blocking`), lock only, Pest 671 and Jest 278 still pass. Open: `composer audit` lists 5 Laravel 11 advisories fixed only in 12/13.

## Stable item and questionnaire IDs (26.11 meeting, task 3; approved 2026-11-30)

Reordering after data collection, moving keeps the ID, new item = highest ID + 1, editable ID with a uniqueness check, "Reassign IDs 1..N", same rules for questionnaire IDs. Decided 2026-11-30 (to confirm with Roland in the next email): editing IDs and "Reassign" lock once a questionnaire has answers; reordering stays free.

### Stage I1: `item_id` on `mart_questions`
**Goal**: Every question stores its item number. Existing questions keep today's number.
**Success Criteria**: MART migration adds `item_id` (unsigned small int, unique with `schedule_id`), backfilled as place + 1 in position order, display items included. A question created without one gets the schedule's highest + 1 (model hook), so seeders and duplication need no change.
**Tests**: Backfill numbers match the old index + 1; a new question gets highest + 1; duplication keeps the IDs.
**Status**: Complete (2026-11-30)

### Stage I2: The app API reads `item_id`
**Goal**: `itemId` and `scaleId` come from `item_id`; the submit and its required check find questions by it; the codebook (export) numbers items by it.
**Success Criteria**: Structure `itemId = item_id` (null for display), `scaleId = questionnaireId * 1000 + item_id`. Answers under an unknown itemId are refused as today.
**Tests**: After two items swap places, the structure keeps their itemIds and a submit stores each answer on the right question.
**Status**: Complete (2026-11-30)

### Stage I3: Questions route assigns and checks IDs
**Goal**: `PUT /questionnaires/{schedule}/questions` accepts `item_id` per question, saves order freely, and protects IDs once there are answers.
**Success Criteria**: IDs 1 to 999, unique in the questionnaire (422 otherwise); a missing ID gets highest + 1. With answers: a saved question's ID can't change (422, nothing written); the old "saved items can't move" 422 is gone.
**Tests**: duplicate ID, out of range, changed ID with answers, reorder with answers allowed.
**Status**: Complete (2026-11-30)

### Stage I4: Editor
**Goal**: Up and down always work; each item shows an editable ID (new item = highest + 1); "Reassign IDs 1..N"; ID field and button disabled when the questionnaire has answers.
**Success Criteria**: Duplicate or out-of-range IDs marked red before save. Jump and randomization warnings unchanged.
**Tests**: Jest for new-item ID, reassign, duplicate marking, lock with `has_entries`.
**Status**: Complete (2026-11-30)

### Stage I5: Questionnaire IDs
**Goal**: Editable `questionnaire_id` (unique in the project, 1 to 2,147,483) and "Reassign IDs 1..N" in the questionnaire list, locked once a participant has logged in (phones and planned notifications use the ID) or there are answers.
**Success Criteria**: 422 on a duplicate; scale IDs stay unique; "show after" links follow a changed ID.
**Tests**: `MartQuestionnaireIdTest`; Jest for the dialog field and the reassign button.
**Status**: Complete (2026-12-01)

## Project password (Roland 26.11, API agreed with Stefan 27.11; approved 2026-12-01)

Required from the next deploy: no grace period (Alessandro, 2026-12-01).

### Stage P1: Login check
**Goal**: `check-access` needs `projectPassword` (422 if missing). An unknown ID, a MeTag project, a project without a password and a wrong password all get one 403 with `step: project_credentials_invalid`.
**Success Criteria**: Password trimmed and compared case-sensitively with `hash_equals`. The structure response never contains it. Telescope hides `projectPassword`.
**Tests**: `MartProjectPasswordTest` (login cases); `MartAuthFlowTest` and `ForceJsonResponseTest` send the password.
**Status**: Complete (2026-12-01)

### Stage P2: Saving the password
**Goal**: Stored trimmed in the MART config (`projectOptions.projectPassword`). Required when creating a MART project and in Project Settings.
**Success Criteria**: Store and update return 422 for a MART config without a password; a rename without `inputs` still works. Duplicates copy it. Seeders set one.
**Tests**: `MartProjectPasswordTest` (store, update, duplicate); Jest for both forms.
**Status**: Complete (2026-12-01)

### Stage P3: Docs and texts
**Goal**: AGENTS.md, `DOCS/MART/API.md`, the Scramble docblock and `de.json` describe the field.
**Success Criteria**: Pest and Jest pass.
**Tests**: Full Pest and Jest runs.
**Status**: Complete (2026-12-01)
