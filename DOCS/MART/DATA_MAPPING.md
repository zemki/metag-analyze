# MART Data Mapping

How MART API types map to database storage.

## ProjectOptions

| API Field | Storage Location | Notes |
|-----------|------------------|-------|
| `projectId` | `projects.id` | Main DB |
| `projectName` | `projects.name` | Main DB |
| `startDateAndTime` | `projects.inputs` JSON | In `martConfig.projectOptions` |
| `endDateAndTime` | `projects.inputs` JSON | In `martConfig.projectOptions` |
| `collectAndroidStats` | `projects.inputs` JSON | In `martConfig.projectOptions` |
| `collectDeviceInfos` | `projects.inputs` JSON | In `martConfig.projectOptions` |
| `initialHoursOfAndroidStats` | `projects.inputs` JSON | In `martConfig.projectOptions` |
| `overlapAndroidStatsHours` | `projects.inputs` JSON | In `martConfig.projectOptions` |
| `minBreakBetweenDataDonationQuestionnaires` | `projects.inputs` JSON | In `martConfig.projectOptions`, hours (decimals allowed). Sent only when a number of 0 or more; left out when empty |
| `minBreakBetweenAndroidStats` | `projects.inputs` JSON | In `martConfig.projectOptions`, hours (decimals allowed). Sent only when a number of 0 or more; left out when empty |
| `pages` | `mart_pages.id` array | MART DB, derived |
| `pagesToShowInMenu` | `mart_pages` where `show_in_menu=true` | MART DB |
| `pagesToShowOnFirstAppStart` | `mart_pages` where `show_on_first_app_start=true` | MART DB |
| `successPage` | `mart_pages` where `page_type='success'` | MART DB |
| `androidStatsPermissionPage` | `mart_pages` where `page_type='android_stats_permission'` | MART DB |
| `iOSNotificationPermissionPage` | `mart_pages` where `page_type='ios_notification_permission'` | MART DB |
| `androidNotificationPermissionPage` | `mart_pages` where `page_type='android_notification_permission'` | MART DB |
| `iOSDataDonationQuestionnaire` | `mart_schedules` where `is_ios_data_donation=true` | MART DB |
| `androidDataDonationQuestionnaire` | `mart_schedules` where `is_android_data_donation=true` | MART DB |

## Questionnaire (Schedule)

| API Field | Database Column | Table |
|-----------|-----------------|-------|
| `questionnaireId` | `mart_schedules.questionnaire_id` | MART DB |
| `type` | `mart_schedules.type` | `single` or `repeating` |
| `startDateAndTime` | `mart_schedules.timing_config->start_date_time` | JSON |
| `endDateAndTime` | `mart_schedules.timing_config->end_date_time` | JSON |
| `showProgressBar` | `mart_schedules.notification_config->show_progress_bar` | JSON |
| `showNotifications` | `mart_schedules.notification_config->show_notifications` | JSON |
| `notificationText` | `mart_schedules.notification_config->notification_text` | JSON |
| `minBreakBetweenQuestionnaire` | `mart_schedules.timing_config->min_break` | JSON, minutes |
| `dailyIntervalDuration` | `mart_schedules.timing_config->interval_duration` | JSON, hours |
| `maxDailySubmits` | `mart_schedules.timing_config->max_daily_submits` | JSON |
| `dailyStartTime` | `mart_schedules.timing_config->daily_start_time` | JSON |
| `dailyEndTime` | `mart_schedules.timing_config->daily_end_time` | JSON |
| `questAvailableAt` | `mart_schedules.timing_config->availability_mode` | JSON |

### Dynamic Start Date (per-participant)

| Config Field | Database Column | Notes |
|--------------|-----------------|-------|
| `start_on_first_login` | `mart_schedules.timing_config->start_on_first_login` | Boolean, single questionnaires only |
| `start_hours_after_login` | `mart_schedules.timing_config->start_hours_after_login` | Integer (0-168), delay after login |

**Note:** These are backend-only fields. Mobile receives concrete calculated dates, not the configuration.

### Dynamic Dates (per-participant)

| API Field | Database Column | Table |
|-----------|-----------------|-------|
| Per-case start date | `mart_case_schedules.timing_overrides->start_date_time` | MART DB |
| Per-case end date | `mart_case_schedules.timing_overrides->end_date_time` | MART DB |

## QuestionnaireItem (Question)

| API Field | Database Column | Table |
|-----------|-----------------|-------|
| `itemId` | `mart_questions.item_id` | MART DB; answers are stored by `question_uuid` |
| `text` | `mart_questions.text` | |
| `scaleId` | Derived from `type` + `config` | See Scale mapping |
| `imageUrl` | `mart_questions.config->image_url` | JSON |
| `videoUrl` | `mart_questions.config->video_url` | JSON |
| `options.randomizationGroupId` | `mart_questions.config->randomization_group_id` | JSON |
| `options.randomizeAnswers` | `mart_questions.config->randomize_answers` | JSON |
| `options.randomPositionWithinQuestionnaire` | `mart_questions.config->randomPositionWithinQuestionnaire` | JSON, `true`, `false` or `null` (checked on save); missing or `null` means `false` |
| `options.noValueAllowed` | `!mart_questions.is_mandatory` | Inverse |
| `options.itemGroup` | `mart_questions.config->item_group` | JSON |
| `posterUrl` | `mart_questions.config->posterUrl` | JSON, a URL of at most 2048 characters (checked on save); the editor saves it only with a video; left out when empty |

## Scale (Question Type Config)

| API Type | Database `type` | Config Fields |
|----------|-----------------|---------------|
| `number` | `number` | `minValue`, `maxValue`, `maxDigits` |
| `text` | `text` | `placeholder` in config, sent as `textOptions.placeholder` |
| `textarea` | `textarea` | `placeholder` in config, sent as `textOptions.placeholder` |
| `radio` | `one choice` | `options[]` in config, sent with `value` = key + 1. With `includeOtherOption`, adds an option with the value `text` (label from `otherOptionLabel`) and `textOptions.type` from `otherTextType` |
| `checkbox` | `multiple choice` | Same as `radio` |
| `range` | `range` | `minValue`, `maxValue`, `steps`, `defaultValue` in `rangeOptions` |
| `rangeValues` | `range values` | `options[]` in config (the labels; a blank one is stored as `null` and sent as `""`), sent as `rangeValueOptions` with `value` = key + 1. At least 2 options, checked on save. No "other" option |
| `photoUpload` | `photo` | `photoUploadOptions` |
| `audioUpload` | `audio` | `audioUploadOptions` |
| `videoUpload` | `video` | `videoUploadOptions` |
| `fileUpload` | `file` | `fileUploadOptions` {`maxFileSize` (MB), `allowedFormats`} in config, saved as sent. Sent with `maxFileSize` as a number and each format lowercase with one leading dot (`MartFile::normaliseFileFormat`), listed once; a key without a value is left out. No `fileType`. A size from 1 to 50 and at least one format, each one from `MartFile::FILE_UPLOAD_EXTENSIONS`, checked on save |
| `radio` / `checkbox`, shown disabled | `display` | Only with `displaySelection` (`radio` or `checkbox`) in config. Then `options[]`, `includeOtherOption`, `otherTextType` and `otherOptionLabel` work as for `radio`, and the scale is the one an answerable choice with the same config gets, so the two can share it. At least 2 options, none blank, and a known `displaySelection`, checked on save. Never sent with a `defaultValue`, `jump` or `randomizeAnswers`, whatever config holds (the editor saves none); a `timer` is sent. Without `displaySelection` a `display` item has no scale, and the editor saves no timer for it |

`defaultValue` in config goes to `options.defaultValue` for any type. For `radio`, `checkbox`
and `rangeValues`, config holds the option's 0-based key and the API sends key + 1, the same as
the option's `value`. `jump.jumpCondition` works the same way (`radio` and `checkbox` only).
The editor finds a choice default by its text, and a `rangeValues` default by its position,
because a slider's labels can be blank or repeat.

A `display` item's `itemId` is `null` either way, so the app greys out its options and sends
no answer for it. The editor saves it with `is_mandatory` false, and the submit doesn't
require an answer for a `display` item, so older rows saved as mandatory are accepted too.
`answers` may be empty, as it is for a questionnaire of `display` items only.

## Page

| API Field | Database Column | Table |
|-----------|-----------------|-------|
| `id` | `mart_pages.id` | MART DB |
| `pageId` | `mart_pages.id` | Same as `id` |
| `name` | `mart_pages.name` | |
| `content` | `mart_pages.content` | HTML |
| `options.buttonText` | `mart_pages.button_text` | |

## Submit (Entry)

| API Field | Database Column | Table |
|-----------|-----------------|-------|
| `questionnaireId` | `mart_entries.questionnaire_id` | MART DB |
| `projectId` | Via `mart_entries.schedule_id` → `mart_schedules.mart_project_id` | |
| `participantId` | `mart_entries.participant_id` | From `cases.name` |
| `userId` | not stored | Checked: the case owner's email, ignoring case |
| `questionnaireStarted` | `mart_entries.started_at` | Timestamp |
| `questionnaireDuration` | `mart_entries.duration_ms` | Milliseconds |
| `answers` | `mart_answers.answer_value` | Per question UUID |
| `timestamp` | `mart_entries.timestamp` | Unix timestamp |
| `timezone` | `mart_entries.timezone` | |

An upload answer (`photo`, `audio`, `video`, `file`) is `[fileUrl, file_id]`, stored as sent
in `mart_answers.answer_value`. The submit links the `mart_files` row of that `file_id`, when
it belongs to the submitting case: `mart_entry_id` is set to the entry and `question_uuid` to
the answered question, replacing the zero UUID the app uploads with. `mart_files.file_type`
is the bucket inferred from the content (`photo`, `video`, `audio`, `document`) when the app
sends `file`.

## DeviceInfo

| API Field | Database Column | Table |
|-----------|-----------------|-------|
| `participantId` | `mart_device_info.participant_id` | MART DB |
| `userId` | not stored | Checked: the bearer's account and the case owner. The row is keyed by `mart_device_info.case_id`, one per case |
| `os` | `mart_device_info.os` | `android`/`ios` |
| `osVersion` | `mart_device_info.os_version` | |
| `model` | `mart_device_info.model` | |
| `manufacturer` | `mart_device_info.manufacturer` | |

## Stats

| API Field | Database Column | Table |
|-----------|-----------------|-------|
| `participantId` | `mart_stats.participant_id` | MART DB |
| `userId` | not stored | Checked: the bearer's account and the case owner. `device_id` is the case's device row |
| `androidUsageStats` | `mart_stats.android_usage_stats` | JSON |
| `androidEventStats` | `mart_stats.android_event_stats` | JSON |
| `timestamp` | `mart_stats.timestamp` | Unix timestamp |
| `timezone` | `mart_stats.timezone` | |
