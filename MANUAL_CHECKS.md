# Manual checks: `mart-web-port`

Three rounds: **1** your computer (Monday), **2** staging (metagtest), **3** the APK on a phone (later). Each round checks that MeTag still works (it's live) and that each MART change works.

Each check has: **Why** (what changed, with the commit to trace), **Steps**, **Expected**. Commands marked as yours are never run for you. "(not confirmed)" means the code doesn't settle it.

---

## Round 1: your computer

### Before you start

1. `git status`: branch `mart-web-port`, untracked only `IMPLEMENTATION_PLAN.md`, `MANUAL_CHECKS.md`, `bruno/`. (`composer install` already ran on 12 Nov.)
2. `npm ci`, then `npm run build` (or `npm run dev` while you test).
3. Optional: `mysqldump` both local databases.
4. `php artisan migrate`, then `php artisan migrate:mart`. The first `migrate:mart` copies the MART migration history from the main database, then adds `case_id` to `mart_entries`. Never `php artisan migrate --database=mart`.
5. `php artisan optimize:clear`.
6. Test data, any of these (never plain `php artisan db:seed`, it runs the Playwright and test token seeders first):
   - `php artisan db:seed --class=\MartAllTypesStudySeeder`: the study to consult. Give the email of an existing account (it asks again if no account has it, and never creates one); the study and its cases belong to it. "Everyday Life & Wellbeing", a two-week evening diary that ended 4 days ago, with every question type except uploads: text-only items, slider, slider with labels, single and multiple choice with "other", number, short and long text. 6 completed participants (`P01` to `P06`) with 9 to 13 evenings each. Runs again without asking; each run adds another copy.
   - `php artisan db:seed --class=\StagingMartSeeder`: give your email. Directus project 1, owned by you, questionnaires starting today, your case `participant-001` (active, no answers). Answer **yes** to "Add the 4 sample participants..." to also get `ref-p1` to `ref-p4` with their 12 answers as completed cases you can consult.
   - `php artisan db:seed --class=\MartReferenceProjectSeeder`: the same project with Directus's dates and the 4 sample participants, completed, with answers in questionnaires 1, 2, 3, 6, 7, 9. Owned by `reference-researcher@example.test` (password printed once).
7. Bruno `bruno/mart-api`, environment `local`: set `email`, `password`, `projectId`, run `Auth_flow`. Before using them, edit `Mobile_data/Submit entry` (real `questionnaireId`, `answers` as an object keyed by itemId, e.g. `{"1": [2], "2": ["hello"]}`) and `Files/Upload a file`. In PowerShell: `$base = "https://metag-analyze.test"` (add `-k` to `curl.exe` if it refuses Herd's certificate).
8. Note where `storage/logs/laravel.log` ends. With `MAIL_MAILER=log`, mails land there too.

**Two traps:**
- The set-password and email-verify pages share one limit of 3 requests per 10 minutes per IP. Leave 10 minutes between 1A.2, 1A.6, 1A.7 and 1B.3, or expect 429.
- A MeTag `/api/login` and the MART password check both overwrite `users.api_token`. Use different accounts for the MeTag API checks (1A.10, 1A.11) and for Bruno.

### 1A. MeTag still works

#### 1A.1 Login page, footer, avatar
- **Why:** footer with version added, avatar fallback (`eb10ff5`, `eaa4536`, `c399a3b`).
- **Steps:** open `/` logged out, log in, make the window narrow.
- **Expected:** footer `<APP_NAME> · Version 1.0.0 / Build 9 · © 2026 <owner>` on every page. The avatar stays visible when narrow; a broken avatar shows the default image.

#### 1A.2 Registration with the captcha
- **Why:** altcha captcha and a password rule (`4db7410`).
- **Steps:**
  1. `/register`: new email, password with a letter and a number, wait for the widget, "Register".
  2. Again without waiting for the widget, then with a password without a digit.
- **Expected:** account created as researcher, verification mail sent. Errors: "Please complete the captcha verification." and "Be sure your password contains at least 1 letter and 1 number."

#### 1A.3 Forgot password
- **Why:** reset and set-password pages rewritten (`b1324fc`).
- **Steps:** open `/password/reset` directly (the login page link goes to `/password/reset-form`), request a reset, open the mail link, set a new password, log in.
- **Expected:** "Reset Password", "Choose a new password for <email>"; login with the new password works.

#### 1A.4 Email change
- **Why:** email change flow fixed (`283a299`, `0935a8f`).
- **Steps:**
  1. Avatar menu > "Change your email", new address, confirm.
  2. Open the mail link in a private window.
  3. Repeat with an address another account uses.
- **Expected:** "An email has been sent... Link is valid for 60 minutes". The link works without being logged in; you log in with the new address. A taken address is refused.

#### 1A.5 Standard project: create, edit, duplicate
- **Why:** project form and duplication changed (`9d89265`, `b7d96d4`, `bc3635d`).
- **Steps:**
  1. `/projects/new` > "Standard Project", fill it, "Create Project".
  2. "Project Settings": rename, "Save and Close".
  3. Projects list > "Duplicate Project".
- **Expected:** created, renamed, "Project duplicated" with a copy in the list. Once it has a case (1A.7), Project Settings shows "Project Editing Disabled".

#### 1A.6 Invite a researcher
- **Why:** invite mail and its failure message (`0935a8f`). No page shows the invite form, so use the console.
- **Steps:**
  1. Browser console, logged in: `await axios.post('/projects/invite', { email: 'invitee@example.test', project: <projectId> })`
  2. Open the mail, "Set your password", log in as the invitee.
- **Expected:** `message: "user was invited!"`. The invitee sees the project with "Invited By <owner>".

#### 1A.7 Case, invitation mail, set password
- **Why:** case creation mails and the set-password page (`0935a8f`, `b1324fc`, `4db7410`).
- **Steps:**
  1. Project > "Create Case": "Case Name", "Duration", "User(s)" with a new email, "Create Case".
  2. Open the mail, click the button, set a password.
- **Expected:** "<email> has been invited.", then "Set your password", then you land on `/`. If mail fails, the case still exists ("... could NOT be sent").

#### 1A.8 Case page: entries, treemap, graphs
- **Why:** dashboard redesign and entry modal (`35222a9`, `6f477b5`, `7d1208d`, `81b0367`).
- **Steps:** on a MeTag case with entries: "Edit entry" and save; "Delete entry" on a throwaway entry; "Actions" > "Treemap View"; a graph page.
- **Expected:** all work as before.

#### 1A.9 Excel export
- **Why:** controllers around the export changed (`7d1208d`, `977dc57`).
- **Steps:** "Actions" > "Download all data"; a case's export.
- **Expected:** `cases from <project> project.xlsx`, same columns as on production.

#### 1A.10 MeTag app login over the API, device id
- **Why:** login, device id and throttle reworked (`bc3635d`, `2df0453`, `918e1aa`, `27cfc3a`). Use a throwaway case: login writes `lastDay` into its duration.
- **Steps:**
  ```powershell
  $now = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
  curl.exe -s -X POST "$base/api/login" -H "Accept: application/json" -d "email=PARTICIPANT_EMAIL" -d "password=PARTICIPANT_PASSWORD" -d "deviceID=manual-check-device-1" -d "datetime=$now"
  $t = "TOKEN_FROM_RESPONSE"
  curl.exe -s "$base/api/v2/project/PROJECT_ID" -H "Accept: application/json" -H "Authorization: Bearer $t"
  curl.exe -s "$base/api/v2/entry/CASE_ID" -H "Accept: application/json" -H "Authorization: Bearer $t"
  ```
  (Use `/api/v1/...` if the login says `"api_version":"v1"`.) Then log in again with the same device id, and once with a wrong password.
- **Expected:** 200 with `inputs`, `case`, `token`, `file_token`, `duration`, `api_version`; the v1/v2 calls answer 200. Notification Center shows "1 registered device(s)" on that case, also after the second login. Wrong password: 401 `{"error":"invalid credentials"}`.

#### 1A.11 MeTag login picks the MeTag case
- **Why:** login must ignore MART cases (`bc3635d`).
- **Steps:**
  1. Give a MeTag participant a newer case in a MART project, log in as in 1A.10.
  2. Log in with an account that has only a MART case.
- **Expected:** 1. `case.id` is still the MeTag case. 2. 499 `{"case":"No cases"}`.

#### 1A.12 MeTag login throttle
- **Why:** throttle fixed, now 30 per minute per IP (`27cfc3a`, `81b0367`).
- **Steps:** with an email that doesn't exist:
  ```powershell
  1..31 | ForEach-Object { curl.exe -s -o NUL -w "%{http_code} " -X POST "$base/api/login" -H "Accept: application/json" -d "email=nobody@example.test" -d "password=wrong" }
  ```
- **Expected:** thirty `401`, then `429`. Wait a minute before the next API check.

#### 1A.13 Admin panel
- **Why:** role handling (`b8a487d`) and Filament 4.16.2 / Livewire 3.8.11 from the security updates (`04e4bd7`).
- **Steps:** `/admin` > Settings: untick and tick "Enable MART Projects", save.
- **Expected:** styled, working pages, "Settings saved", no broken layout.

#### 1A.14 No boundary noise in the log
- **Why:** MeTag and MART databases are kept apart (`918e1aa`).
- **Steps:** read `laravel.log` since step 8.
- **Expected:** no "MeTag route used the MART database", no "MART route used unexpected main database tables", no `DatabaseBoundaryViolation`.

### 1B. MART changes

"Structure" below means Bruno `Mobile_data/Get project structure`, then look at `data.questionnaires[].items[]`, `data.scales[]` and `data.projectOptions.options`. Editor checks start at: MART project > "Project Settings" > Questionnaires > "Add Questionnaire" or "Edit Questionnaire".

#### App API and login

#### 1B.1 `/api/mobile` and the old URLs
- **Why:** `/api/mobile` is the main API now; `/api/mart` and `/mart-api` stay as aliases (`2df0453`, `c7acc44`).
- **Steps:** run `Auth_flow` and `Get project structure` (`/api/mobile`), then:
  ```powershell
  curl.exe -s -X POST "$base/api/mart/check-email" -d "email=nobody@example.test"
  curl.exe -s -o NUL -w "%{http_code}" "$base/mart-api/projects/PROJECT_ID/structure" -H "Authorization: Bearer MART_TOKEN"
  ```
- **Expected:** both URL sets answer the same, always JSON. Without a token: 401 `{"message":"Unauthenticated."}`.

#### 1B.2 Login screens and the 10-minute window
- **Why:** the window after the email step went from 1 to 10 minutes (`45abd56`, `1ee9731`).
- **Steps:**
  1. `Screen 1- Check if email exists`, wait 2 to 3 minutes, `Screen 2- Check password`, `Screen 3- Check project access`.
  2. Run Screen 3 again 6 minutes after Screen 2.
- **Expected:** 1. `emailExists: true`, then `bearerToken` and `refreshToken`, then `participantIsAllowed: true` with `participantId` and `caseId`. 2. 403 "Flow validation failed", `"step": "password_check_required"`.

#### 1B.3 New participant: password setup mail
- **Why:** setup mail and page (`b1324fc`, `4db7410`).
- **Steps:** Screen 1 with a new email, `Screen 1b- Send password setup email`, open the mail, set a password, run Screens 1 to 3.
- **Expected:** "Password setup email sent successfully...", the "Set your password" page, then tokens and a new case `P` plus 6 hex characters. Screen 1b for a verified account: 400 "Email already registered".

#### 1B.4 Device token
- **Why:** new `device-token` endpoint, at most 10 per account (`2df0453`).
- **Steps:** `Mobile_data/Register device token`:
  1. `{"token": "manual-token-1"}` twice.
  2. 11 different tokens.
  3. `{"token": "manual-token-1", "action": "unregister"}`.
  4. Once through `/mart-api/device-token`.
- **Expected:** 1. `changed: true, registered_devices: 1`, then `changed: false`. 2. stops at 10. 3. `changed: true`. 4. same answer. Notification Center shows the device count.

#### 1B.5 Device info owner check
- **Why:** the token used to be stored on whoever the body named (`2df0453`, `217316a`).
- **Steps:** `Mobile_data/Store device info` with `"fcmToken": "manual-token-2"`; then change `userId` to another account's email.
- **Expected:** 1. `success: true`, `push_token_registered: true`, token stored on your account. 2. 403.

#### 1B.6 MART login throttle
- **Why:** the throttle counted twice before (`81b0367`).
- **Steps:**
  ```powershell
  1..31 | ForEach-Object { curl.exe -s -o NUL -w "%{http_code} " -X POST "$base/api/mobile/auth/check-email" -d "email=nobody@example.test" }
  curl.exe -s -o NUL -w "%{http_code}" -X POST "$base/api/mart/check-email" -d "email=nobody@example.test"
  ```
- **Expected:** thirty `200`, then `429`; the old URL right after: `200` (own counter). Wait a minute after.

#### 1B.7 API docs
- **Why:** docs protection on by default (`b7d96d4`, `c7acc44`).
- **Steps:** open `/docs/api`.
- **Expected:** a login prompt ("MART API Docs") unless `.env` turns it off; wrong credentials 401; empty password setting 503 "API docs not available". Only `/api/mobile` routes are listed.

#### Editor and what the API sends

#### 1B.8 Scale ids
- **Why:** scale ids are unique per questionnaire, identical options share one (`6c05ce2`).
- **Steps:** in questionnaire N, two single choice questions with the same options, a third with other options. Save, check Structure.
- **Expected:** `itemId` 1, 2, 3; `scaleId` = N × 1000 + index + 1; the two identical ones share a `scaleId`. No id repeats across questionnaires.

#### 1B.9 Option values and jumps
- **Why:** option values start at 1, jump values are numbers (`2eb333b`, `c10f214`).
- **Steps:** single choice A, B, C; "Use as a filter", "Jump Condition (answer value)" 2, "Jump Over (number of items)" 1. Save.
- **Expected:** `radioOptions` values 1, 2, 3; `jump` is `{"jumpCondition": 2, "jumpOver": 1}` with numbers.

#### 1B.10 "Other" option
- **Why:** "Other" sent as the app expects (`9bd03c4`).
- **Steps:** multiple choice with "Include "Other" option with text field", label "Sonstiges", text field "Multiple lines". Save. Repeat with an empty label.
- **Expected:** last option `{"value": "text", "text": "Sonstiges"}`, `textOptions: {"type": "textarea"}`. Empty label: "Other".

#### 1B.11 Placeholder
- **Why:** new placeholder field (`b6dbe7c`).
- **Steps:** a "Text Field" with "Placeholder (Optional)" set, another without.
- **Expected:** `textOptions.placeholder` on the first only.

#### 1B.12 Default answers
- **Why:** new default value field (`be38fff`).
- **Steps:** "Default Value (Optional)" on a choice, a slider and a text field; one question with "No default".
- **Expected:** `defaultValue` in the scale's `options` (choice value from 1, the number, the text); nothing for "No default".

#### 1B.13 Item options kept
- **Why:** these options used to be dropped on save (`b7d96d4`).
- **Steps:** "Randomization Group (Optional)" 1, "Item Group (Optional)" "intro", "Randomize answer options", one question not mandatory. Save, reopen.
- **Expected:** values still there. Structure: `randomizationGroupId: 1`, `itemGroup: "intro"`, `randomizeAnswers: true`, `noValueAllowed: true` only on the optional question.

#### 1B.14 Slider with labels (gap 1)
- **Why:** new question type `rangeValues` (`0534d2c`).
- **Steps:** "Slider with Labels" with labels "schlecht", blank, "gut"; default on the second step. Then try with only one label.
- **Expected:** `type: rangeValues`, values 1, 2, 3, the blank one `""`, `defaultValue: 2`. With one label the save button stays disabled.

#### 1B.15 File upload question (gap 2)
- **Why:** new question type `fileUpload` (`ca206d9`, `2277b2d`).
- **Steps:** "File Upload", max size 20, formats `.jpg`, `.jpeg`, `.pdf`. Then try size 0, size 51, no format.
- **Expected:** `fileUploadOptions: {"maxFileSize": 20, "allowedFormats": [".jpg", ".jpeg", ".pdf"]}`. Audio includes `.wav` and `.aac`, no `.svg`. Invalid values keep save disabled.

#### 1B.16 Text-only item with disabled options (gap 7)
- **Why:** display items can show greyed-out options (`3feb611`).
- **Steps:** "Display Text Only", "Show answer options (disabled)", "Single Choice", two options, a timer. Try with one option.
- **Expected:** no mandatory, default, filter or shuffle fields. Structure: `itemId: null`, a `scaleId`, its scale has options and timer but never `defaultValue` or `jump`; later items keep their `itemId`. One option: save disabled.

#### 1B.17 Poster image, random position, clearing URLs (gap 9)
- **Why:** these were erased on every re-save, and an image or video URL couldn't be cleared (`f01ed46`).
- **Steps:**
  1. "Video URL (Optional)" with an `.mp4` URL, then fill "Poster image URL (Optional)". Tick "Random position within questionnaire". Save.
  2. Reopen, change only the text, save.
  3. Empty a saved "Image URL (Optional)", save.
- **Expected:** `posterUrl` and `randomPositionWithinQuestionnaire: true` still there after step 2. Step 3: `imageUrl` gone. Clearing the video hides the poster field.

#### Questionnaire and project settings

#### 1B.18 Data donation questionnaire (gap 12)
- **Why:** progress bar and notification settings make no sense there (`09f7333`).
- **Steps:** new questionnaire, "iOS Data Donation Questionnaire", no start date, "Create Questionnaire". Then edit it back to "Not a data donation questionnaire".
- **Expected:** the type, schedule, "Show Progress Bar" and "Show Notifications" fields disappear, with a grey note. It saves without a start date; the card shows "iOS Data Donation" and no notification or progress badges. Structure: `iOSDataDonationQuestionnaire` points at it, and it's not in `singleQuestionnaires`. Switching back shows both settings again.

#### 1B.19 Start delay after first login
- **Why:** the delay now applies on the MART login too (`b7d96d4`).
- **Steps:** single questionnaire, "Start after participant logs in", delay 2 hours; a new participant (1B.3), then Structure.
- **Expected:** `startDateAndTime` = first login plus 2 hours. On a repeating questionnaire: 422 "Start on first login is not supported...".

#### 1B.20 Minimum breaks (gap 8)
- **Why:** two new project options, in hours (`31e3e3a`).
- **Steps:** "Project Settings" > "Data Collection Settings": data donation break 1.5; tick "Collect Android Stats", break 6; "Save and Close". Then empty both.
- **Expected:** `minBreakBetweenDataDonationQuestionnaires: 1.5`, `minBreakBetweenAndroidStats: 6`. Emptied: both keys gone.

#### 1B.21 Duplicating a MART project
- **Why:** duplication keeps the breaks and now the media URLs (`31e3e3a`, `f156f78`).
- **Steps:** projects list > "Duplicate Project" on a MART project with an image or video question.
- **Expected:** a copy with questionnaires, questions (same image and video URLs), pages and both breaks.

#### Question order lock (gap 13)

#### 1B.22 Answers lock the order
- **Why:** answers map to questions by position, so moving saved questions would misfile them (`03e47f0`).
- **Steps:** "Edit Questionnaire" on a questionnaire with answers: try the arrows on saved questions, add two questions and move them, delete a saved one, save.
- **Expected:** a note that saved questions keep their places; arrows disabled on saved questions; new ones stay at the end. Saving works; the deleted question is gone.

#### 1B.23 The server refuses a stale reorder
- **Why:** the editor may have loaded before the first answer arrived (`03e47f0`).
- **Steps:** open "Edit Questionnaire" on a questionnaire without answers; submit an entry for it with Bruno; in the open dialog move question 2 up, rename, save.
- **Expected:** snackbar "This questionnaire already has answers, so its saved questions can't be moved...". After reopening: old order, old name, lock note.

#### 1B.24 Without answers, moves are free
- **Why:** warnings when a move breaks a jump or a randomization group (`03e47f0`).
- **Steps:** a filter question with a jump, two questions in one randomization group; move the question after the filter, move one group member away.
- **Expected:** two amber warnings; saving still works.

#### Submits, uploads, export

#### 1B.25 Answers land on the right question
- **Why:** answer mapping by itemId fixed (`6c05ce2`, `7d1208d`).
- **Steps:** `Submit entry` for a questionnaire with display items between questions, a different value per itemId; then "Actions" > "Download all data".
- **Expected:** 200 "Entry created successfully". In `<project> - MART data.xlsx`, sheet "Questionnaire Responses", each value under its own question; no columns for display items.

#### 1B.26 Display items never block a submit
- **Why:** a display item saved as mandatory blocked every submit (`3feb611`).
- **Steps:** submit without a key for the display item; then a display-only questionnaire with `"answers": {}`.
- **Expected:** both 200.

#### 1B.27 Submit email in another case
- **Why:** the email was compared exactly (`30d85dd`).
- **Steps:** `Submit entry` with `userId` in upper case; then with someone else's email.
- **Expected:** 200; then 422 "userId does not match the case owner".

#### 1B.28 File upload, linked to its question
- **Why:** the server refused the app's upload and never linked files (`ca206d9`, `81b0367`, `c7acc44`).
- **Steps:**
  ```powershell
  $m = "MART_BEARER_TOKEN"
  curl.exe -s -X POST "$base/api/mobile/cases/CASE_ID/files" -H "Authorization: Bearer $m" -F "file=@tests/fixtures/mart-uploads/sample.pdf" -F "file_type=file" -F "question_uuid=00000000-0000-0000-0000-000000000000"
  ```
  Then `Submit entry` with the file question answered `["/api/mobile/files/FILE_ID", "FILE_ID"]`. Then upload to another participant's case.
- **Expected:** 201 with `fileUrl` `/api/mobile/files/<id>`, `file_type: document`. After the submit the export's "Files" sheet shows it with a real `question_uuid`. Other case: 403 "Access denied to this case".

#### 1B.29 Audio recordings, WAV, AAC
- **Why:** in-app recordings were refused, which dropped the whole submit (`2277b2d`).
- **Steps:** upload with `-F "file_type=audio"`: `recording-aac-frag.mp4`, `recording-opus.webm`, `recording-aac.3gp`, `sample.wav`, `sample.aac` (in `tests/fixtures/mart-uploads`).
- **Expected:** 201 each, `file_type: audio`.

#### 1B.30 Every offered format (baseline for staging)
- **Why:** round 2 compares the server's file detection against this output (`ca206d9`, `2277b2d`).
- **Steps:**
  ```powershell
  Get-ChildItem tests\fixtures\mart-uploads\sample.* | ForEach-Object {
    $json = @{ file_type = "file"; file = [Convert]::ToBase64String([IO.File]::ReadAllBytes($_.FullName)); original_name = $_.Name } | ConvertTo-Json -Compress
    $tmp = New-TemporaryFile; Set-Content -Path $tmp -Value $json -Encoding ascii -NoNewline
    $r = curl.exe -s -X POST "$base/api/mobile/cases/CASE_ID/files" -H "Authorization: Bearer $m" -H "Content-Type: application/json" --data-binary "@$tmp"
    "$($_.Name): $r"; Remove-Item $tmp
  }
  ```
- **Expected:** 19 files, each 201 with a `file_type` and `mime_type`. Keep the output.

#### 1B.31 Participant data from the own project only (optional)
- **Why:** case names aren't unique across projects (`217316a`).
- **Steps:** two MART projects with a same-named case, a submit in A, Structure of B with that participant.
- **Expected:** A's submit doesn't appear in B.

#### MART and MeTag kept apart, operations

#### 1B.32 MART case page, treemap refused
- **Why:** MeTag views must not run on MART data (`977dc57`, `7d1208d`).
- **Steps:** open a MART case with submits (e.g. `P03` in "Everyday Life & Wellbeing"); "Actions"; open `/projects/<martId>/treemap`.
- **Expected:** one row per submission with its questionnaire, the app's duration in seconds and "answered / questions"; the arrow opens the answers, each as label (value) where there is a label, skipped ones as "—", the same values as the Excel export. No edit, delete, QR code or graph buttons; no "Treemap View"; the treemap URL gives 403.
- **Also:** the "Questions" button in the project header (MART only, not on a MeTag project) lists each questionnaire's questions with their type, "Optional" where not required, and the options numbered as stored ("1 At home", "text Somewhere else, followed by the typed answer"); sliders and numbers give their range. "Download all data" has a last sheet "Questions" with one row per question and the same coding. Optional: answer a text question in the app (or Bruno) with `=1+1`; in the export the cell shows `=1+1` as text, not `2`.

#### 1B.33 Log after the MART checks
- **Why:** boundary logging and safe error messages (`918e1aa`, `a0490f1`).
- **Steps:** read `laravel.log`.
- **Expected:** no "MART route used unexpected main database tables". A failed submit logs "MART submit failed" without SQL values.

#### 1B.34 Commands: about, scheduler, mail, roles
- **Why:** version info, scheduler fix, new mail test and role commands (`eb10ff5`, `0935a8f`, `8f1acea`, `4db7410`, `b8a487d`).
- **Steps:** `php artisan about`; `php artisan schedule:list`; `php artisan mail:sendtest you@example.org`; on a test account `roleadd:researcher` twice, `roleremove:researcher`, `role:cleanup --dry-run`.
- **Expected:** "App Version 1.0.0", "App Build 9". Schedule: `notifications:check` every minute, `notification:cleanID` 01:30, `telescope:prune` 03:17. A test mail arrives. The second add changes nothing; removing the last role asks first; the dry run changes nothing.

---

## Round 2: staging (metagtest)

### Settle before deploying (checked read only on 16 Nov)

| # | Item | Status |
|---|---|---|
| 1 | Branch: all MART work is in `mart-integration`, the branch metagtest already runs (pushed 16 Nov at `1311fae`) | done |
| 2 | Versions on metagtest: Filament 4.10.1 → 4.16.2, Livewire 3.7.15 → 3.8.11 (up), Telescope 5.20.0 → 5.19.0 (down, harmless; or bump it in the branch first) | known |
| 3 | MART migrations: on an empty MART database `migrate:mart` builds every table | OK, check `--status` after |
| 4 | Staging data | both databases wiped and rebuilt (decided 16 Nov, no backup) |
| 5 | `TRUSTED_PROXIES` | not needed: Apache ends TLS itself (`SSLEngine on`) |
| 6 | Mail: `MAIL_MAILER` is set; `MAIL_ENCRYPTION` is no longer read (port 465 = TLS, else STARTTLS) | check `MAIL_PORT` |
| 7 | Upload limits for the web PHP | **too low**: `post_max_size` 8M, `upload_max_filesize` 2M, `memory_limit` 128M. A file over about 5.8 MB fails and the app drops the whole submit |
| 8 | libmagic | OK: `file-5.45` |
| 9 | Apache switch scripts | don't run them; mart-web stays disabled |
| 10 | Seeding | only the seeders in the deploy step, class names in single quotes (`--class='\StagingMartSeeder'`) |
| 11 | Scheduler | **missing**: no `schedule:run` cron, so no planned notification goes out |
| 12 | MART database config, Node | OK: same `MART_DB_DATABASE` setup in both branches; Node 22, npm 10 |

### Deploy (you run, on metagtest)

1. Upload limits (needs sudo): `post_max_size = 80M`, `upload_max_filesize = 60M`, `memory_limit = 768M` in `/etc/php/8.3/apache2/php.ini` (a 50 MB file peaks around 440 MB). `sed` keeps a backup next to the file:
   ```bash
   sudo sed -i.bak-2026-11-16 -E 's/^;?[[:space:]]*post_max_size[[:space:]]*=.*/post_max_size = 80M/; s/^;?[[:space:]]*upload_max_filesize[[:space:]]*=.*/upload_max_filesize = 60M/; s/^;?[[:space:]]*memory_limit[[:space:]]*=.*/memory_limit = 768M/' /etc/php/8.3/apache2/php.ini
   grep -nE '^(post_max_size|upload_max_filesize|memory_limit)' /etc/php/8.3/apache2/php.ini
   grep -rnE 'post_max_size|upload_max_filesize|memory_limit' /etc/php/8.3/apache2/conf.d/ /etc/apache2/sites-enabled/ /var/www/html/metag-analyze/public/.htaccess
   sudo apachectl configtest && sudo systemctl reload apache2
   ```
   The first grep shows the three new values; the second should print nothing (nothing overrides them).
2. Scheduler (as `zemki`): adds `schedule:run` once and drops the `telescope:prune` line (the scheduler runs it at 03:17), keeping a backup:
   ```bash
   crontab -l > ~/crontab-backup-2026-11-16.txt 2>/dev/null
   (crontab -l 2>/dev/null | grep -v -e 'telescope:prune' -e 'schedule:run'; echo '* * * * * cd /var/www/html/metag-analyze && php artisan schedule:run >> /dev/null 2>&1') | crontab -
   crontab -l
   ```
3. No backup: staging starts from empty databases.
4. In `/var/www/html/metag-analyze`, as `zemki`, without sudo. `db:wipe` drops every MART table and `migrate:fresh` every main table, accounts included; the seeders then create the roles, your admin account and the testers' accounts:
   ```bash
   git status
   git rev-parse --short HEAD
   php artisan down
   git pull --ff-only origin mart-integration
   composer install --no-interaction --optimize-autoloader
   npm ci && npm run build
   php artisan db:wipe --database=mart --force
   php artisan migrate:fresh --force
   php artisan migrate:mart --force && php artisan migrate:mart --status
   php artisan db:seed --class='\RolesTableSeeder' --force
   php artisan db:seed --class='\UserRoleTableSeeder' --force
   php artisan db:seed --class='\StagingMartSeeder' --force
   php artisan optimize:clear
   php artisan up
   ```
   `UserRoleTableSeeder` asks for your admin email and password (it prints them back). `StagingMartSeeder` asks for the testers' emails, creates each account with a password shown once, and gives it project 1; give your own email too to get the researcher role. Optional, a study to consult: `php artisan db:seed --class='\MartAllTypesStudySeeder'` (asks for an existing account's email). On the server (bash) the class name needs the single quotes, or bash drops the backslash.
5. Check: `php artisan about` shows Laravel 11.57.1; every MART migration "Ran".
6. Rollback: `php artisan down && git reset --hard <commit noted in step 4> && composer install --no-interaction --optimize-autoloader && npm ci && npm run build && php artisan optimize:clear && php artisan up`. The databases stay as the fresh start left them; run the same wipe and seed steps again if they need rebuilding.
7. Bruno environment `staging`; PowerShell `$base = "https://metagtest.uni-bremen.de"`.

### 2A. MeTag on staging

#### 2A.1 Real mails, HTTPS links
- **Why:** mail settings and proxies differ from local (`4db7410`, `0935a8f`, `b1324fc`, `283a299`).
- **Steps:** repeat 1A.3, 1A.4, 1A.6, 1A.7 with a real inbox (mind the 3 per 10 minutes limit).
- **Expected:** mails arrive, every link starts with `https://metagtest...` and works.

#### 2A.2 MeTag app login
- **Why:** same as 1A.10 to 1A.12, over HTTPS.
- **Steps:** repeat 1A.10 to 1A.12 against `$base`.
- **Expected:** the same answers.

#### 2A.3 Boundary is enforced here
- **Why:** `APP_ENV=local` turns the MeTag/MART boundary from logging into errors (`918e1aa`).
- **Steps:** after 2A.2, read `storage/logs/laravel.log`.
- **Expected:** no `DatabaseBoundaryViolation`.

#### 2A.4 Footer and Telescope
- **Why:** `eb10ff5`, `8f1acea`.
- **Steps:** look at the footer; open `/telescope`.
- **Expected:** footer as in 1A.1; requests that ended in 404 aren't recorded.

### 2B. MART on staging

#### 2B.1 `/api/mobile` exists, old URLs still answer
- **Why:** staging served only the old URLs until now (`2df0453`, `c7acc44`).
- **Steps:** `Auth_flow` on `staging`; Helge's LEGACY folders.
- **Expected:** `/api/mobile/auth/check-email` answers 200 (404 on 3 Nov); old URLs as before.

#### 2B.2 Participant registration with real mail
- **Why:** `45abd56`, `b1324fc`.
- **Steps:** repeat 1B.2 and 1B.3 with a real address.
- **Expected:** the setup mail arrives, its link is `https://.../password/set?token=...`.

#### 2B.3 Upload limits
- **Why:** settle item 7 (`ca206d9`).
- **Steps:** send a ~20 MB and a ~48 MB `.mp4` as base64 JSON:
  ```powershell
  $m = "MART_BEARER_TOKEN"; $f = "C:\path\to\file.mp4"
  $json = @{ file_type = "video"; file = [Convert]::ToBase64String([IO.File]::ReadAllBytes($f)); original_name = "big.mp4" } | ConvertTo-Json -Compress
  $tmp = New-TemporaryFile; Set-Content -Path $tmp -Value $json -Encoding ascii -NoNewline
  curl.exe -s -w " %{http_code}" -X POST "$base/api/mobile/cases/CASE_ID/files" -H "Authorization: Bearer $m" -H "Content-Type: application/json" --data-binary "@$tmp"; Remove-Item $tmp
  ```
- **Expected:** 201 for both. 413 or 500 means the limits are too low.

#### 2B.4 File detection on the server
- **Why:** settle item 8 (`ca206d9`, `2277b2d`).
- **Steps:** run the 1B.30 loop against `$base`.
- **Expected:** the same 19 results as locally.

#### 2B.5 File download over HTTPS
- **Why:** `fileUrl` now uses `/api/mobile` (`c7acc44`).
- **Steps:** upload one file; `GET` it through `/api/mobile/files/<id>` and `/mart-api/files/<id>`.
- **Expected:** both return the file.

#### 2B.6 API docs locked
- **Why:** `b7d96d4`.
- **Steps:** open `https://metagtest.uni-bremen.de/docs/api`.
- **Expected:** a login prompt, or 503 if no password is set.

#### 2B.7 Editor and export, quick pass
- **Why:** the same features on the real server.
- **Steps:** repeat 1B.14 to 1B.25 and 1B.32 on a StagingMartSeeder project. Note the project and questionnaire ids for round 3.
- **Expected:** the same as locally.

#### 2B.8 Planned notifications
- **Why:** the scheduled run failed on every tick before (`0935a8f`, `81b0367`). Only with a cron (settle item 11).
- **Steps:** `php artisan notifications:check` once.
- **Expected:** "0 planned notifications..." or "N notification(s) sent.", no exception.

---

## Round 3: the APK on a phone (later)

### Before you start

1. Install the 24 August APK from `F:\mart-stefan\apk`; use the staging project from 2B.7.
2. The app probably still calls the old URLs (Stage 4 isn't started). See what it hits in `/telescope/requests` on metagtest.
3. Answers are only visible in the Excel export.
4. Reference questionnaires: 1 (every item type, poster, random position), 3 (slider with labels), 5 (uploads), 6 and 7 (data donation). Items are named below by the start of their text.

### 3A. MeTag on a phone (only with a MeTag build that can point at metagtest)

#### 3A.1 MeTag app login and device id
- **Why:** `bc3635d`, `2df0453`, `27cfc3a`.
- **Steps:** log in to a MeTag case, allow notifications; add an entry.
- **Expected:** the case opens; Notification Center shows "1 registered device(s)"; the entry appears on the case page with edit and delete.

#### 3A.2 Account with only a MART case
- **Why:** `bc3635d`.
- **Steps:** log in to the MeTag app with such an account.
- **Expected:** the app's "no case" handling (the server answers 499; how the app shows it: not confirmed).

### 3B. MART on the phone

#### 3B.1 Login and device token
- **Why:** `45abd56`, `30d85dd`, `2df0453`.
- **Steps:** register a new email, set the password from the mail; in the app type the email with a capital letter, wait 2 minutes on the password screen; allow notifications.
- **Expected:** login works, submits are accepted. Notification Center shows a device; if not, this build doesn't send the token yet.

#### 3B.2 Slider with labels
- **Why:** gap 1 (`0534d2c`).
- **Steps:** questionnaire 3.
- **Expected:** a label on each step, the default where set; the export shows the step number.

#### 3B.3 File upload question
- **Why:** gap 2 (`ca206d9`, `2277b2d`).
- **Steps:** questionnaire 5, "Upload von Dateien": pick a file over the size limit, then an allowed one, submit.
- **Expected:** the app refuses the big file; the submit goes through and the "Files" sheet links the file to its question.

#### 3B.4 Photo, audio recording, video
- **Why:** recordings were refused before (`2277b2d`, `81b0367`).
- **Steps:** questionnaire 5: take a photo, record audio, pick a video under 50 MB.
- **Expected:** the submit goes through; each file in the right bucket (photo, audio, video).

#### 3B.5 Text-only items with disabled options
- **Why:** gap 7 (`3feb611`).
- **Steps:** questionnaire 1, "Es wird eine deaktivierte Auswahl angezeigt".
- **Expected:** options greyed out, the timer runs, the submit goes through.

#### 3B.6 Poster and random position
- **Why:** gap 9 (`f01ed46`).
- **Steps:** questionnaire 1, "Radio mit Textarea und Video Datei und Poster" and the item ending "Position innerhalb des Fragebogens"; reopen a few times. Use your own question from 1B.17 for real media (seeded URLs point at `example.test`).
- **Expected:** the poster shows until the video plays; the random item moves but is never first.

#### 3B.7 Other, placeholders, defaults, jumps
- **Why:** Stage 6 payload fixes (`9bd03c4`, `b6dbe7c`, `be38fff`, `c10f214`, `2eb333b`).
- **Steps:** questionnaire 1, the "Checkboxen mit Text"/"Radio mit Textarea" items and the item starting "Wenn Wert 2".
- **Expected:** "Other" opens a text field; picking 2 skips the next item; the export shows `text, <words>` for "Other".

#### 3B.8 Answers land on the right questions
- **Why:** `6c05ce2`.
- **Steps:** fill questionnaire 1 with recognisable answers, submit.
- **Expected:** every answer under its own question in the export.

#### 3B.9 Order lock with a stale phone
- **Why:** gap 13 (`03e47f0`).
- **Steps:** with the questionnaire open on the phone, add a question at the end in the editor (leave "Mandatory question" unticked); submit from the phone without reloading; reload and submit again.
- **Expected:** both submits land correctly; the new question gets answers only after the reload.

#### 3B.10 Data donation questionnaires
- **Why:** gap 12 (`09f7333`).
- **Steps:** questionnaires 6 (iOS) and 7 (Android).
- **Expected:** started from "Donate", not by schedule; progress bar shown, no notifications.

#### 3B.11 Minimum breaks
- **Why:** gap 8 (`31e3e3a`).
- **Steps:** project with breaks 1 h (donation) and 6 h (Android stats).
- **Expected:** the next donation isn't offered for an hour; Android stats at most every 6 hours (how the app shows the wait: not confirmed).

#### 3B.12 Planned notification
- **Why:** `0935a8f`, `81b0367`. Needs 3B.1 and the cron.
- **Steps:** Notification Center > "Plan Notification" for the case.
- **Expected:** the push arrives at the planned time.

### Watch for on the phone

- A video or audio question with `maxFileSize` above 50 MB lets through a file the server refuses, and the app drops the whole submit (reference scale 504 has 100).
- A new mandatory question on a questionnaire a phone already loaded: that phone's next submit gets 422.
- A failed upload shows "File upload failed." on its item, often off screen, and stops the submit.
- A timed last item moving past the end leaves a blank page; Back reaches "Absenden".
- The app drops a `number` or `range` answer of 0 and ignores a range default of 0.
- The app ignores random position inside a randomization group.
- Directus project 1 changed since the snapshot the seeders use (27 October).

---

## Known open issues (don't report as new)

1. Submit and structure don't check that the bearer owns the case (uploads do).
2. On metagtest the Playwright admin and MART test token seeders still run (`APP_ENV=local`).
3. `max_daily_submits` 0 divides by zero.
4. `role:cleanup` can duplicate role assignments.
5. Notifications are queued; send-then-stamp only holds on a sync queue.
6. `NotificationChecker` ignores the data donation flags.
7. The `EntryController::destroy` bug.
8. Deleting a saved question after answers shifts later items by one (accepted 2026-11-10).
9. SVG stays out of uploads (decision).
10. `language` (gap 11) is out of scope.
11. Stage 4 (the app on `/api/mobile`, sending `device-token`) isn't started.
12. Scale ids can change when a questionnaire is edited (by design).
13. In production the MeTag boundary only logs until `METAG_BOUNDARY_ENFORCED=true` (by design).
14. Dependabot batch 4, npm and Laravel 12 are open; metagtest's lock still has the old Filament, Livewire, PhpSpreadsheet and jmespath.
15. The Apache switch scripts in `mart-web` run `artisan` as root in the wrong folder.
16. The invite form isn't on any page, and "Forgot your password?" goes to `/password/reset-form` (same on production).
