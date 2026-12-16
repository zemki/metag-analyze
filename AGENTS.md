# AGENTS.md

Metag-Analyze: media diary and experience sampling platform (Laravel 11, PHP 8.3, Vue 3, Vite, Tailwind 4).
It serves two mobile clients: the MetaG app (legacy `/api/v1`, `/api/v2`) and the MART app (`/api/mobile`, with `/api/mart` and `/mart-api` kept as aliases).

## Commands

```bash
vendor/bin/pest                          # backend tests (run after every backend change)
vendor/bin/pest --filter=TestName        # one test or class
npm run test:unit                        # frontend tests (Jest)
npm run cypress:run                      # e2e

php artisan migrate                      # main DB only
php artisan migrate:mart                 # MART DB, history in its own migrations table; --status to check
php artisan migrate:status
php artisan migrate:fresh-all --seed     # DESTRUCTIVE: drops main AND MART DB; blocked in production
php artisan queue:work
```

Feature tests render Blade views with `@vite`, so `public/build` must exist. The user builds it before Pest runs on a fresh checkout.

## Rules

- Never run `npm run build` or `npm run dev`. The user compiles the frontend.
- Never run `php artisan serve`, `php artisan db:seed`, or Sail. The user manages server and seeding.
- Never commit or push unless asked. Provide a short commit message instead.
- Do not add documentation files unless asked.
- Backend change: run `vendor/bin/pest`. Frontend change: tell the user to rebuild.
- Tailwind is v4: `@import "tailwindcss"` in `resources/css/app.css`, plain CSS, no Sass. Use v4 class names (`shadow-xs`, `bg-gray-500/75`, `outline-hidden`).
- Filament is v4: forms use `Schema`, navigation icon and label via static methods, `User` implements `FilamentUser` and `HasName`. Read the Filament 4 docs before touching `app/Filament`.
- Check neighbouring files for conventions before adding dependencies or patterns.
- Never log or expose tokens, passwords or participant data.

## Environment

- Windows, PHP 8.3 served by Ezio Herdo, MySQL 8, Node 22. Local URL `https://metag-analyze.test`.
- `.env.testing`: main DB `metagtesting`, MART DB `metag_marttesting`. Tests must never point at the dev databases.
- CI (`.github/workflows/backend_tests.yml`) migrates both DBs, builds the frontend, runs Pest. Jest is not in CI.

## Architecture

### Two databases
- `mysql` (main): projects, cases, entries (MeTag answers; older MART submissions as empty rows), users, roles, settings.
- `mart` (MART): `mart_projects`, `mart_schedules`, `mart_questions`, `mart_question_history`, `mart_entries`, `mart_answers`, `mart_pages`, `mart_stats`, `mart_device_info`, `mart_case_schedules`, `mart_files`. Models live in `app/Mart/` with `protected $connection = 'mart'`.
- `DatabaseBoundary` middleware: `boundary:metag` on `/api/login`, `/api/qr-login`, `/api/v1`, `/api/v2` throws on any MART query, or only logs where `METAG_BOUNDARY_ENFORCED` is false, which is the default in production. `boundary:mart` on `/api/mobile`, `/api/mart`, `/mart-api` logs main tables other than `users`, `projects`, `cases`. The six `/api/v2/projects/{project}/pages` routes stay outside. Add the middleware to any new route under those prefixes.
- No cross-DB foreign keys. Links: `mart_projects.main_project_id -> projects.id`, `mart_entries.case_id -> cases.id`, `mart_entries.main_entry_id -> entries.id` (older submissions), `mart_case_schedules.case_id -> cases.id`, `mart_device_info.case_id -> cases.id`, `participant_id` = `cases.name`. The MART tables store no email: the app's `userId` is checked, never saved.

```php
$martProject = $project->martProject();   // MartProject|null, cached per request; no MART query for MeTag projects
$martEntry   = $entry->martEntry();       // MartEntry|null; same rule
if ($project->isMartProject()) { ... }    // reads the 'mart' marker in projects.inputs

DB::connection('mysql')->beginTransaction();
DB::connection('mart')->beginTransaction();
try {
    // ...
    DB::connection('mysql')->commit();
    DB::connection('mart')->commit();
} catch (\Exception $e) {
    DB::connection('mysql')->rollBack();
    DB::connection('mart')->rollBack();
    throw $e;
}
```

A MART project is a normal `projects` row whose `inputs` JSON contains one object with `type: "mart"` (project options live there) plus a `mart_projects` row. Questions live only in the MART DB.

### Core files
- `routes/mobile.php` (the MART app's API), `routes/mart_api.php` and `routes/api.php` under `prefix('mart')` (aliases), `routes/web.php` (researcher questionnaire CRUD).
- `app/Http/Controllers/MartApiController.php`: structure, submit, device-infos, stats.
- `app/Http/Controllers/MartAuthController.php`: 3-screen login, refresh.
- `app/Http/Controllers/MartFileController.php`: encrypted file uploads.
- `app/Http/Controllers/MartQuestionnaireController.php`: researcher CRUD with question versioning.
- `app/Http/Resources/Mart/*`: mobile JSON shape. `app/Mart/MartSchedule::toMobileFormat()` builds schedule options.
- `app/Exports/Mart/*`: Excel export (entries, device info, stats, files, questions), project-wide or per case.
- `resources/js/components/mart/`: `MartQuestionnaireManager.vue`, `AddEditQuestionnaireDialog.vue`, `VersionHistoryModal.vue`; the project page (`ProjectCasesView.vue`) opens them in their own overlay not inside Project Settings. A new MART project opens with `?settings=1`, which opens Project Settings.
- `app/Http/Middleware/ForceJsonResponse.php`: all MART routes return JSON, never a login redirect.
- Legacy, do not extend: `app/MartPage.php`, `app/MartQuestionnaireSchedule.php`, `MartScheduleController.php`, main-DB `mart_*` tables.

## MART API contract

The source of truth is `martTypes.ts` from the app developer. Keep the current copy at `DOCS/martTypes.ts` (git-ignored). If it is missing, ask the user for it before changing any API field.

Interactive docs: `/docs/api` (Scramble + Stoplight), HTTP Basic auth via `API_DOCS_USER` / `API_DOCS_PASSWORD` unless `API_DOCS_PROTECT_ACCESS=false` (default true); an empty password returns 503. See `.claude/docs/scramble-laravel-openapi.md`.

### Auth
- Flow: `/api/mobile/auth/check-email` -> `/send-password-setup` or `/check-password` -> `/check-access` -> `/refresh`. Steps are chained through cache keys (email + IP) with 10 and 5 minute windows.
- `check-password` returns `bearerToken` (30 days) and `refreshToken` (7 days). Tokens are stored as `sha256` in `users.api_token` / `users.refresh_token`; the `auth:api` guard is Laravel's token driver.
- `check-access` needs `projectPassword` (422 if missing): the project's password, stored trimmed in the MART config's `projectOptions.projectPassword` and read with `$project->martProjectPassword()`. It is case-sensitive and trimmed. A wrong password, an unknown ID, a MeTag project and a project without one all get the same 403 (`step: project_credentials_invalid`). Creating a MART project and saving its settings require it (422); `ProjectOptionsResource` never sends it. Telescope hides the `projectPassword` parameter in every environment, but not a settings save, where it travels inside `inputs`. `php artisan mart:set-project-password {password} [--all]` gives MART projects without one (with `--all`, every MART project) that password; it refuses to run when `APP_ENV` is `production`.
- `check-access` auto-creates a case named `P` + 6 hex chars and sets `cases.first_login_at`.
- Everything under `/api/mobile` outside `auth/` needs `Authorization: Bearer`.
- A missing case (deleted by the researcher, or never there) gets `MartApiController::caseNotFound()` on every data endpoint: the status the call always had (403 or 404), `step: case_not_found`, and a `message` for the participant. Submit and file upload get it through `->missing()` on their `{case}` routes, in `routes/mobile.php` and `routes/mart_api.php`.
- `/api/mart/*` and `/mart-api/*` are aliases with no removal date. Add new endpoints to `routes/mobile.php`, and to `routes/mart_api.php` when the alias needs them. `/docs/api` lists `/api/mobile` only.

### Response shape (structure endpoint)
- Keys: `projectOptions`, `questionnaires`, `scales`, `pages`, `deviceInfos`, `repeatingSubmits`, `singleSubmits`, `lastDataDonationSubmit`, `lastAndroidStatsSubmit`.
- Dates `DD.MM.YYYY`, times `HH:MM`. Use `questionnaireId` (not `sheetId`), `randomizationGroupId`, `iOSDataDonationQuestionnaire`, `androidDataDonationQuestionnaire`, `lastDataDonationSubmit`.
- Items: `itemId` is the question's stored `mart_questions.item_id` (1 to 999, unique in the questionnaire; moving keeps it, a new item gets the highest + 1). `scaleId` is `questionnaireId * 1000 + item_id`, unique across the payload, and items with identical options share one. `itemId` is `null` for `display` items, and so is `scaleId` unless the item shows answer options (`config.displaySelection`).
- Answers on submit are keyed by `itemId`, and the submit finds each question by its `item_id`, not by its place.
- Scales have `scaleId` and `options` only (no `name`, no `projectId`). A default answer goes in `options.defaultValue` for every type except `display`, and only when `config.defaultValue` is set. The app doesn't read `rangeOptions.defaultValue`, which stays because `martTypes.ts` requires it.
- Choice and `range values` option `value`s start at 1, because the app drops a radio value of 0. `config` keeps 0-based keys, and `ScaleResource` adds 1 on output to `value`, `jumpCondition` and a choice or `range values` `defaultValue`. MeTag scales stay 0-based.
- Pages carry both `id` and `pageId`.
- The structure endpoint serves only the bearer's own case in the project: a `participant_id` of anyone else's case is a 404 like an unknown one, and an account without a case gets 403. Only `check-access` creates cases.
- Data-donation schedules are excluded from `singleQuestionnaires` and `repeatingQuestionnaires`, so the app never reads their `showProgressBar` or notification settings: it always shows the progress bar and sends no notifications for them. The editor hides those settings for a donation questionnaire and saves `show_progress_bar` true and `show_notifications` false, keeping the form's values for a switch back to none; the questionnaire list shows no progress bar or notification badges for them.
- `projectOptions.options.minBreakBetweenDataDonationQuestionnaires` and `minBreakBetweenAndroidStats` are optional, in hours (decimals allowed), stored in the MART entry's `projectOptions`. The app applies a break only when its key is present, so `ProjectOptionsResource` sends a key only when its value is numeric and not negative (as `$value + 0`, so 6 stays 6 and 1.5 stays 1.5), and `editproject.vue` deletes the Android key when its field is empty, negative or not a number. The data donation break is set in the questionnaire editor next to the data donation choice: store and the questions route take `data_donation_break` (hours, 0 or more, null removes it) and write it to `projectOptions`, the index route sends it, and a Project Settings save keeps the stored value (`Project::withMartDataDonationBreak`). Project Settings have no data donation switch: any single questionnaire can be marked as one.

### Question types
| Storage (`mart_questions.type`) | API `options.type` | Notes |
|---|---|---|
| `display` | none, or `radio` / `checkbox` | text only, no scale. With `config.displaySelection` (`radio` or `checkbox`) it gets that choice's scale from `config.options` (and "other"), shown disabled because `itemId` is null; it can share the scale with an identical answerable choice. At least 2 options, none blank, and a known `displaySelection`, checked on store and update. `ScaleResource` leaves out `defaultValue` and `jump`, and the item sends `randomizeAnswers` false, whatever config holds: the app would apply them without an `itemId`. A timer is sent; the editor saves none for a display item without options |
| `number` | `number` | `minValue`, `maxValue`, `maxDigits` |
| `range` | `range` | `rangeOptions` {minValue, maxValue, steps, defaultValue} |
| `text` / `textarea` | `text` / `textarea` | optional `textOptions` {type, placeholder}, only sent with a placeholder |
| `one choice` | `radio` | `radioOptions` [{value, text}]. `config.includeOtherOption` adds an option with the value `"text"` (never `"textarea"`) plus `textOptions.type` from `config.otherTextType` |
| `multiple choice` | `checkbox` | `checkboxOptions`, "other" works the same way |
| `range values` | `rangeValues` | `rangeValueOptions` [{value, text}] from `config.options`, values from 1. A blank label (stored as null) is sent as `""`. No "other", no jump. At least 2 options, checked on store and update |
| `photo` / `audio` / `video` | `photoUpload` / `audioUpload` / `videoUpload` | optional `*UploadOptions` passed through |
| `file` | `fileUpload` | `fileUploadOptions` {maxFileSize (MB), allowedFormats} from config. Size sent as a number; formats sent lowercase with one leading dot, once; keys without a value left out; no `fileType`. On store and update: a size from 1 to 50 and at least one format, each from `MartFile::FILE_UPLOAD_EXTENSIONS` (any case, dot optional, no SVG) |

Question-level options (stored in `config`, emitted under `items[].options`): `randomizationGroupId`, `randomizeAnswers` (the editor saves it for radio and checkbox only; always false for `display`), `randomPositionWithinQuestionnaire` (the editor saves it only when true; the app ignores it on an item with a `randomizationGroupId`), `itemGroup`. `noValueAllowed` is derived (`! is_mandatory`, always true for `display`). `posterUrl` is stored in `config` too but emitted on the item; the editor saves it only with a video URL. On store and update, `posterUrl` must be a URL of at most 2048 characters and `randomPositionWithinQuestionnaire` true, false or null, both checked by closures on `questions.*` (a `questions.*.config.*` rule would strip the other config keys). `timer` and `jump` go under scale `options`. Question text may contain HTML. `image_url` / `video_url` are columns and appear as `imageUrl` / `videoUrl`; the questions route clears one sent as null or left out, while `MartQuestion::updateQuestion` keeps a URL key it isn't given.

Saving a question writes a `mart_question_history` row and bumps its `version`, changed or not; answers store `question_uuid` plus `question_version`. The questionnaire's own `mart_schedules.version` (from 1) rises only when a save on the questions route changes `MartSchedule::contentFingerprint()`: name, introductory text, and items in order (item ID, text, type, config, required, media), not timing or notifications. Each submission stores it in `mart_entries.questionnaire_version` (empty for older ones), the export's Questionnaire answers sheet has it as the `questionnaire_version` column, the editor list shows it, and a duplicated project starts at 1.
`PUT /questionnaires/{schedule}/questions` saves the order the questions arrive in (`array_values`) and each one's `item_id`: 1 to 999, `distinct`, else the stored one, else the highest + 1; a given number above 999 is a 422 (the `MartQuestion` creating hook throws instead), since `scaleId` would reach the next questionnaire's. Questions left out are deleted first and changed numbers cleared before the new ones are written, so swaps and a deleted item's number pass the unique index. Once the schedule has a `mart_entries` row, a saved question sent with another `item_id` gets 422 and nothing is written (uuids compared without case), and so does a new question with an `item_id` at or below the highest stored one (it may be a deleted item's, still on old phones); moving and adding stay allowed. Deleting an item, saving, and later adding one with its number is not caught. The index route sends `has_entries` (`withExists`); with it, the editor locks saved items' ID fields and "Reassign IDs 1..N". The migration numbered existing questions by place + 1, display items included, so phones kept their numbers.
The editor keys the question list by uuid, or by a client-side `clientId` for a new question, never sent. It warns, without blocking, when a move changes which questions a jump skips or splits a randomization group, compared with the order the dialog opened with (new questions counted at the end).

### Schedules
- `type` is `single` or `repeating`. Config lives in `timing_config` and `notification_config` JSON.
- `questionnaire_id` (the app's `questionnaireId`): 1 to 2,147,483 (`MartSchedule::MAX_QUESTIONNAIRE_ID`, so `scaleId` stays 32-bit), unique in the project (422). The editor suggests the highest + 1; store and the questions route take an edited one, and `POST /projects/{project}/questionnaires/reassign-ids` numbers them 1..N in ID order. Both move other questionnaires' `show_after_repeating.repeatingQuestId` along. Once a case of the project has `first_login_at` (or a questionnaire has answers), a saved questionnaire's ID can't change and reassign is refused (422): phones and planned notifications use the ID. The index route sends `questionnaire_ids_locked`.
- Dynamic dates: `start_on_first_login` (plus `start_hours_after_login`) and `use_dynamic_end_date` are backend-only. On first login `MartCaseSchedule::calculateForCase()` writes concrete dates to `mart_case_schedules`; the app only ever receives dates.
- `max_total_submits` is backend-only: duration in days = ceil(max_total_submits / max_daily_submits).
- `is_ios_data_donation` and `is_android_data_donation` are mutually exclusive per schedule.

### Submissions and files
- Completed cases reject submissions with 422. `userId` must match the case owner's email, ignoring case (invites keep the email as typed, login finds it in any case).
- Each submit writes `mart_entries` and `mart_answers` only, and `entry_id` in the response is the `mart_entries` id.
- The required check skips `display` items: the app never sends an answer for an item without an `itemId`. The editor saves `display` items with `is_mandatory` false. `answers` is `present|array`, not `required`: a questionnaire of display items only sends `{}`.
- The web entry routes (`/cases/{case}/entries`) refuse MART cases with 403. Case lists build a MART case's `entries` from `mart_entries`, so those rows carry `mart_entries` ids, not `entries` ids.
- `device-infos` and `stats` return 403 when `userId` is not the bearer token's account.
- Device infos are a history: `device-infos` adds a row only when `os`, `os_version`, `model` or `manufacturer` differ from the case's newest row, with `detected_at` (and the raw `detected_at_ms`) from the app's `timestamp`. Stats link the newest row. Submissions keep the app's raw start in `mart_entries.started_at_ms`; the export names date columns `*_datetime` and puts a `*_ts` column (Unix milliseconds) after each, the Android sheet's `collected_at` included, and names the file `mart_project_{project ID}_data_{all or participant ID}`.
- Push: `POST /api/mobile/device-token` (or `fcmToken` on `device-infos`) stores FCM tokens in `users.deviceID`, newest 10. `notification:cleanID` clears them once the latest case has ended.
- Files: `POST /api/mobile/cases/{case}/files` accepts multipart (`file`) or JSON base64. Only the case's owner may upload (403 otherwise). MIME is detected from content and checked against `MartFile::ALLOWED_MIME_TYPES`; the `audio` bucket also takes `video/mp4`, `video/webm` and `video/3gpp`, because the app's recordings arrive in those containers (without a `file_type` the content still lands in `video`); `file_type` `file` (the app's fileUpload) or none means the bucket is inferred; 50 MB max; stored encrypted under `storage/app/mart/`. The app uploads with the zero `question_uuid` and answers `[fileUrl, file_id]`; the submit links the case's file to the entry and sets its `question_uuid` to the answered question. `GET /api/mobile/files/{id}` serves a participant only their own case's files; researchers open files through the web route `/projects/{project}/mart-files/{id}` (project `view` policy), linked from the case page answers and the `download_url` column of the export's Files sheet.

## Admin and settings
- Filament panel at `/admin`. Settings keys: `mart_enabled`, `max_studies_per_user`, `api_v2_cutoff_date`, `mart_max_login_attempts`, `mart_lockout_duration`. Read with `Setting::get('key', $default)`.
- Interface language: `config('app.locales')` (en, de), saved per user in `users.locale`, else the browser language (`SetLocale` middleware, web group and Filament). Every interface text goes through `trans()` (Vue/JS, `resources/js/utils/trans.js`, `:name` placeholders) or `__()` with the English text as key; keys the code builds at runtime are listed in `resources/lang/en.json`. The admin "Translations" page and `translations:export` / `translations:import` exchange an .xlsx (English, translation); imports go to `storage/app/lang/{locale}.json`, which overrides `resources/lang/{locale}.json`. A one-word key named like a `lang/en/*.php` file (`Pagination`) breaks `__()` on Windows.
- `/mart/login` is the login page with the MART logo (`LoginController::showMartLoginForm`); it posts to the normal login and leads to the same interface. The `mart_login` cookie, set there and cleared by a login through `/login`, preselects MART in the project form. The app lives under `/metag` on production, so Apache there needs `Alias /mart/login /var/www/html/metag/public/index.php` in the `:443` vhost; elsewhere the route is enough.
- `BLOCKED_IPS` in `.env` (comma-separated) returns 403 for all routes via `BlockIpMiddleware`.
- Roles are database rows: `roleadd:*`, `roleremove:*` (admin, researcher, user), `role:cleanup`. `ADMINS` in `.env` grants no role; it controls the Telescope gate and the unverified-users report.
- Sharing: the project page's "Share" overlay (`projectsInvites.vue`) posts to `/projects/invite` and `/projects/invite/{user}`. Only the owner and admins invite or remove people (`ProjectPolicy::manageMembers`); members see the list and can leave. An invite gives the account the researcher role, keeping its other roles, and mails a set-password link (fixed text) to new or unverified accounts. The page and the response send only `Project::memberForDisplay()` (id, email, pending), never a token.
- `mail:sendtest {email}` checks the mail setup. `TRUSTED_PROXIES` lists the proxies in front of the app.
- Legacy MetaG uploads are validated by content in `Helper::extension()`; only audio and image types pass.

## Gotchas
- "entity" replaced "media" in the UI and API v2, but tables and columns are still `media`. MART projects have no media/entity and no backend-only cases.
- Projects created before `api_v2_cutoff_date` use API v1 (`media`), later ones v2 (`entity`). `FORCE_API_V2` overrides.
- Mobile timestamps arrive in milliseconds for MART and in seconds for legacy entries.
- Never call `env()` outside `config/`: it returns null under `config:cache`.
- A plain `throttle:N,M` keys its counter by user or IP only, so limits on the same route or sharing a window share one counter. Give each limit its own third argument, as `routes/api.php` and `routes/mobile.php` do.
- `Cases::isConsultable()` is also true when a case has no `lastDay`, which is how MART cases start.
- `/api/login` opens the user's newest MeTag case, not `latestCase`, which can be a MART case. MART cases log in through `/api/mobile/auth`, and someone with only MART cases gets 499.
- `APP_ENV=production` assumes the `/metag` subfolder (Livewire, Telescope, graph breadcrumb). metagtest runs `APP_ENV=local`, so environment checks do not protect it.
- Run `php artisan migrate`, then `php artisan migrate:mart`. MART migrations live in `database/migrations/mart/`, with their history in the MART DB's own `migrations` table; new ones go there too. Never run `migrate --database=mart`: it runs every migration on the MART DB. `migrate:fresh` resets main only, so use `migrate:fresh-all` to reset both, test DBs included: old MART rows collide with restarted main IDs.
- Seeders must use `bcrypt()`, not `Hash::make()`.
- `MartReferenceProjectSeeder` rebuilds Directus project 1 from `database/seeds/fixtures/mart-reference/` (a 27 October 2026 snapshot, personal data removed), in the editor's config format. `MartReferenceParityTest` lists every remaining difference from Directus, and a gap fix must remove its lines. The fixtures stay free of personal data; `MartReferenceProjectSeederTest` checks.
- Trigger migrations need `SUPER` or `log_bin_trust_function_creators=1`; they skip with a warning otherwise.
- Researchers never see a MART participant's email: the case list sends the user's `id` only and searches the participant ID only, the case row and strip leave the user line out, the Notification Center hides it, and the MART export sheets have no `user_id` column. The MART tables store no email at all (migration `2026_12_03_000001`); device infos are found by `case_id`.
- Case lists and exports for MART come from the MART DB. The treemap, the graph pages and `store` on `/api/v1` and `/api/v2` refuse MART with 403.
- Blade Icons components are off (`config/blade-icons.php`), so `<x-heroicon-*>` and `<x-fi-*>` don't exist. Use `@svg('heroicon-o-check')` or `<x-filament::icon icon="heroicon-o-check" />`.

## Docs
- `DOCS/MART/API.md` (endpoint reference), `DOCS/MART/DATA_MAPPING.md`, `DOCS/MART/README.md`.
- `DOCS/ARCHITECTURE.md`, `DOCS/INSTALLATION.md`, `DOCS/DEPLOYMENT.md`, `DOCS/ADMIN_GUIDE.md`.
- `.claude/docs/bruno-api-client.md`, `.claude/docs/scramble-laravel-openapi.md`.
