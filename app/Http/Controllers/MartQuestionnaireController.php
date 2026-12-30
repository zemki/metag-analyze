<?php

namespace App\Http\Controllers;

use App\Mart\MartCodebook;
use App\Mart\MartFile;
use App\Mart\MartProject;
use App\Mart\MartQuestion;
use App\Mart\MartSchedule;
use App\MartQuestionnaireSchedule;
use App\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MartQuestionnaireController extends Controller
{
    /**
     * Get all questionnaires for a project.
     * Now queries MART database
     */
    public function index(Project $project)
    {
        $this->authorize('view', $project);

        // Get MART project
        $martProject = $project->martProject();

        if (! $martProject) {
            return response()->json([
                'success' => false,
                'message' => 'MART project not found',
            ], 404);
        }

        // Get questionnaires with questions from MART database.
        // has_entries tells the editor to lock the item IDs.
        $questionnaires = MartSchedule::forProject($martProject->id)
            ->with('questions')
            ->withExists('entries as has_entries')
            ->orderBy('questionnaire_id')
            ->get();

        return response()->json([
            'success' => true,
            'questionnaires' => $questionnaires,
            'questionnaire_ids_locked' => $this->questionnaireIdsLocked($project, $martProject),
            'data_donation_break' => $project->martDataDonationBreak(),
        ]);
    }

    /**
     * Number the project's questionnaires 1..N in their current ID order,
     * moving the "show after" links with them. Refused once a participant
     * has logged in.
     */
    public function reassignIds(Project $project)
    {
        $this->authorize('update', $project);

        $martProject = $project->martProject();
        abort_unless($martProject, 404);

        if ($this->questionnaireIdsLocked($project, $martProject)) {
            return $this->questionnaireIdsLockedResponse();
        }

        $schedules = MartSchedule::forProject($martProject->id)->orderBy('questionnaire_id')->get();
        $newIds = [];
        foreach ($schedules->values() as $index => $schedule) {
            $newIds[$schedule->questionnaire_id] = $index + 1;
        }

        DB::connection('mart')->transaction(function () use ($schedules, $newIds, $martProject) {
            // Negative first, so old and new numbers never meet in the unique index.
            foreach ($schedules as $schedule) {
                MartSchedule::whereKey($schedule->id)->update(['questionnaire_id' => -$schedule->id]);
            }
            foreach ($schedules as $schedule) {
                MartSchedule::whereKey($schedule->id)->update(['questionnaire_id' => $newIds[$schedule->questionnaire_id]]);
            }
            $this->moveShowAfterLinks($martProject, $newIds);
        });

        return response()->json([
            'success' => true,
            'questionnaires' => MartSchedule::forProject($martProject->id)->orderBy('questionnaire_id')->get(),
        ]);
    }

    /**
     * The read-only list of the project's questions with the values their
     * answers are stored as, for the project page. Anyone who can see the
     * project gets it, as with index(), which returns more.
     */
    public function codebook(Project $project)
    {
        $this->authorize('view', $project);

        if (! $project->isMartProject()) {
            abort(404);
        }

        return response()->json(['questionnaires' => MartCodebook::forProject($project)]);
    }

    /**
     * Store a new questionnaire for a project.
     * Now creates in MART database with separate question records
     */
    public function store(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'questionnaire_id' => ['required', 'integer', 'min:1', 'max:'.MartSchedule::MAX_QUESTIONNAIRE_ID, $this->questionnaireIdIsFree($project->martProject()?->id)],
            'name' => 'required|string|max:255',
            'introductory_text' => 'nullable|string',
            'type' => 'required|in:single,repeating',
            'start_date_time' => 'nullable|array',
            'end_date_time' => 'nullable|array',
            'start_on_first_login' => 'nullable|boolean',
            'start_hours_after_login' => 'nullable|integer|min:0|max:168',
            'use_dynamic_end_date' => 'nullable|boolean',
            'show_progress_bar' => 'boolean',
            'show_notifications' => 'boolean',
            'notification_text' => 'nullable|string',
            'is_ios_data_donation' => 'nullable|boolean',
            'is_android_data_donation' => 'nullable|boolean',
            'data_donation_break' => 'nullable|numeric|min:0',
            'daily_interval_duration' => 'nullable|integer|min:1|max:24',
            'min_break_between' => 'nullable|integer|min:0',
            'max_daily_submits' => 'nullable|integer|min:1',
            'max_total_submits' => 'nullable|integer|min:1',
            'daily_start_time' => 'nullable|string',
            'daily_end_time' => 'nullable|string',
            'quest_available_at' => 'nullable|in:startOfInterval,randomTimeWithinInterval',
            'show_after_repeating' => 'nullable|array',
            'show_after_repeating.repeatingQuestId' => 'nullable|integer',
            'show_after_repeating.showAfterAmount' => 'nullable|integer|min:1',
            'questions' => 'required|array',
            'questions.*' => [$this->rangeValuesHaveTwoOptions(), $this->fileUploadHasLimits(), $this->mediaUploadHasValidLimits(), $this->displaySelectionHasTwoOptions(), $this->posterUrlIsAUrl(), $this->randomPositionIsABoolean(), $this->configCountsAreWholeNumbers(), $this->jumpLeavesAnItem($request)],
            'questions.*.text' => 'required|string',
            'questions.*.image_url' => 'nullable|url|max:2048',
            'questions.*.video_url' => 'nullable|url|max:2048',
            'questions.*.type' => 'required|in:number,range,range values,text,textarea,one choice,multiple choice,display,photo,audio,video,file',
            'questions.*.mandatory' => 'required|boolean',
            'questions.*.config' => 'nullable|array',
            'questions.*.item_id' => 'nullable|integer|min:1|max:999|distinct',
        ], [...$this->itemIdMessages(), ...$this->questionnaireIdMessages()]);

        // Enforce mutual exclusivity: only one data donation type allowed
        $isIos = $validated['is_ios_data_donation'] ?? false;
        $isAndroid = $validated['is_android_data_donation'] ?? false;
        if ($isIos && $isAndroid) {
            return response()->json([
                'success' => false,
                'message' => __('A questionnaire can only be designated as iOS OR Android data donation, not both.'),
            ], 422);
        }

        // Get or create MART project
        $martProject = MartProject::firstOrCreate(['main_project_id' => $project->id]);

        // Calculate end_date_time if max_total_submits is provided for repeating questionnaires
        // Skip if start_on_first_login is true (dates will be calculated at participant's first login)
        $startOnFirstLogin = $validated['start_on_first_login'] ?? false;
        $useDynamicEndDate = $validated['use_dynamic_end_date'] ?? false;

        if ($validated['type'] === 'repeating' &&
            ! $startOnFirstLogin &&
            ! $useDynamicEndDate &&
            isset($validated['max_total_submits']) &&
            $validated['max_total_submits'] > 0 &&
            isset($validated['start_date_time']) &&
            isset($validated['daily_start_time']) &&
            isset($validated['daily_end_time']) &&
            isset($validated['daily_interval_duration']) &&
            isset($validated['max_daily_submits'])
        ) {
            $validated['end_date_time'] = \App\MartQuestionnaireSchedule::calculateEndDateTime(
                $validated['start_date_time'],
                $validated['daily_start_time'],
                $validated['daily_end_time'],
                $validated['daily_interval_duration'],
                $validated['max_daily_submits'],
                $validated['max_total_submits']
            );
        }

        $validated['questions'] = $this->withItemIds(array_values($validated['questions']));
        if ($this->exceedsMaxItemId($validated['questions'])) {
            return $this->noItemIdLeft();
        }

        DB::connection('mart')->beginTransaction();

        try {
            // Build timing and notification configs
            $timingConfig = [
                'start_date_time' => $validated['start_date_time'] ?? null,
                'end_date_time' => $validated['end_date_time'] ?? null,
                'start_on_first_login' => $validated['start_on_first_login'] ?? false,
                'start_hours_after_login' => $validated['start_hours_after_login'] ?? 0,
                'use_dynamic_end_date' => $validated['use_dynamic_end_date'] ?? false,
                'daily_interval_duration' => $validated['daily_interval_duration'] ?? null,
                'min_break_between' => $validated['min_break_between'] ?? null,
                'max_daily_submits' => $validated['max_daily_submits'] ?? null,
                'max_total_submits' => $validated['max_total_submits'] ?? null,
                'daily_start_time' => $validated['daily_start_time'] ?? null,
                'daily_end_time' => $validated['daily_end_time'] ?? null,
                'quest_available_at' => $validated['quest_available_at'] ?? null,
                'show_after_repeating' => $validated['show_after_repeating'] ?? null,
            ];

            $notificationConfig = [
                'show_progress_bar' => $validated['show_progress_bar'] ?? false,
                'show_notifications' => $validated['show_notifications'] ?? false,
                'notification_text' => $validated['notification_text'] ?? null,
            ];

            // Create schedule
            $schedule = MartSchedule::create([
                'mart_project_id' => $martProject->id,
                'questionnaire_id' => $validated['questionnaire_id'],
                'name' => $validated['name'],
                'introductory_text' => $validated['introductory_text'] ?? null,
                'type' => $validated['type'],
                'timing_config' => $timingConfig,
                'notification_config' => $notificationConfig,
                'is_ios_data_donation' => $validated['is_ios_data_donation'] ?? false,
                'is_android_data_donation' => $validated['is_android_data_donation'] ?? false,
            ]);

            // Create questions
            foreach ($validated['questions'] as $index => $questionData) {
                MartQuestion::create([
                    'schedule_id' => $schedule->id,
                    'item_id' => $questionData['item_id'],
                    'position' => $index + 1,
                    'text' => $questionData['text'],
                    'image_url' => $questionData['image_url'] ?? null,
                    'video_url' => $questionData['video_url'] ?? null,
                    'type' => $questionData['type'],
                    'config' => $questionData['config'] ?? [],
                    'is_mandatory' => $questionData['mandatory'],
                    'version' => 1,
                ]);
            }

            // The break is a project option; the editor sends it with a data
            // donation questionnaire.
            if (array_key_exists('data_donation_break', $validated)) {
                $project->setMartDataDonationBreak($validated['data_donation_break'] === null ? null : $validated['data_donation_break'] + 0);
            }

            DB::connection('mart')->commit();

            // Create notifications for existing users when new repeating schedule is added
            if ($schedule->type === 'repeating' && ($notificationConfig['show_notifications'] ?? false)) {
                $cases = $project->cases()->whereNotNull('user_id')->with('user')->get();
                foreach ($cases as $case) {
                    if ($case->user) {
                        $case->createNotificationsFromSchedules($case->user, collect([$schedule]));
                    }
                }
            }

            // Load questions for response
            $schedule->load('questions');

            return response()->json([
                'success' => true,
                'schedule' => $schedule,
            ]);
        } catch (\Exception $e) {
            DB::connection('mart')->rollBack();

            return response()->json([
                'success' => false,
                'message' => __('Failed to create questionnaire: :error', ['error' => $e->getMessage()]),
            ], 500);
        }
    }

    /**
     * Update questions for a questionnaire.
     * Now updates individual MartQuestion records with version tracking
     */
    public function updateQuestions(Request $request, MartSchedule $schedule)
    {
        // Get main project for authorization
        $martProject = $schedule->martProject;
        $mainProject = $martProject->mainProject();

        if (! $mainProject) {
            return response()->json([
                'success' => false,
                'message' => __('Main project not found'),
            ], 404);
        }

        $this->authorize('update', $mainProject);

        $validated = $request->validate([
            // Only a changed ID is checked: a questionnaire saved with its own
            // ID passes, whatever range older data used.
            'questionnaire_id' => \Illuminate\Validation\Rule::when(
                (string) $request->input('questionnaire_id', $schedule->questionnaire_id) !== (string) $schedule->questionnaire_id,
                ['nullable', 'integer', 'min:1', 'max:'.MartSchedule::MAX_QUESTIONNAIRE_ID, $this->questionnaireIdIsFree($martProject->id, $schedule->id)],
                ['nullable', 'integer'],
            ),
            'introductory_text' => 'nullable|string',
            'name' => 'nullable|string|max:255',
            'type' => 'nullable|in:single,repeating',
            'start_date_time' => 'nullable|array',
            'end_date_time' => 'nullable|array',
            'start_on_first_login' => 'nullable|boolean',
            'start_hours_after_login' => 'nullable|integer|min:0|max:168',
            'use_dynamic_end_date' => 'nullable|boolean',
            'show_progress_bar' => 'nullable|boolean',
            'show_notifications' => 'nullable|boolean',
            'notification_text' => 'nullable|string',
            'is_ios_data_donation' => 'nullable|boolean',
            'is_android_data_donation' => 'nullable|boolean',
            'data_donation_break' => 'nullable|numeric|min:0',
            'daily_interval_duration' => 'nullable|integer|min:1|max:24',
            'min_break_between' => 'nullable|integer|min:0',
            'max_daily_submits' => 'nullable|integer|min:1',
            'max_total_submits' => 'nullable|integer|min:1',
            'daily_start_time' => 'nullable|string',
            'daily_end_time' => 'nullable|string',
            'quest_available_at' => 'nullable|in:startOfInterval,randomTimeWithinInterval',
            'show_after_repeating' => 'nullable|array',
            'show_after_repeating.repeatingQuestId' => 'nullable|integer',
            'show_after_repeating.showAfterAmount' => 'nullable|integer|min:1',
            'questions' => 'required|array',
            'questions.*' => [$this->rangeValuesHaveTwoOptions(), $this->fileUploadHasLimits(), $this->mediaUploadHasValidLimits(), $this->displaySelectionHasTwoOptions(), $this->posterUrlIsAUrl(), $this->randomPositionIsABoolean(), $this->configCountsAreWholeNumbers(), $this->jumpLeavesAnItem($request)],
            'questions.*.uuid' => 'nullable|string',
            'questions.*.text' => 'required|string',
            'questions.*.image_url' => 'nullable|url|max:2048',
            'questions.*.video_url' => 'nullable|url|max:2048',
            'questions.*.type' => 'required|in:number,range,range values,text,textarea,one choice,multiple choice,display,photo,audio,video,file',
            'questions.*.mandatory' => 'required|boolean',
            'questions.*.config' => 'nullable|array',
            'questions.*.item_id' => 'nullable|integer|min:1|max:999|distinct',
        ], [...$this->itemIdMessages(), ...$this->questionnaireIdMessages()]);

        // Enforce mutual exclusivity: only one data donation type allowed
        $isIos = $validated['is_ios_data_donation'] ?? false;
        $isAndroid = $validated['is_android_data_donation'] ?? false;
        if ($isIos && $isAndroid) {
            return response()->json([
                'success' => false,
                'message' => __('A questionnaire can only be designated as iOS OR Android data donation, not both.'),
            ], 422);
        }

        $oldQuestionnaireId = $schedule->questionnaire_id;
        $newQuestionnaireId = isset($validated['questionnaire_id']) ? (int) $validated['questionnaire_id'] : $oldQuestionnaireId;
        if ($newQuestionnaireId !== $oldQuestionnaireId && $this->questionnaireIdsLocked($mainProject, $martProject)) {
            return $this->questionnaireIdsLockedResponse();
        }

        // Positions follow the order the questions arrive in. Without this, a
        // questions object with keys out of order would pass the guard below
        // in one order and be saved in another.
        $validated['questions'] = array_values($validated['questions']);

        // Stored item IDs by lower-case uuid: the column's collation ignores
        // case, so the save's lookups do too.
        $storedItemIds = $schedule->questions->mapWithKeys(fn (MartQuestion $question) => [strtolower($question->uuid) => $question->item_id])->all();

        // Checked before anything is written, so a refused request changes nothing.
        $hasEntries = $schedule->entries()->exists();
        if ($hasEntries && $this->changesSavedItemIds($validated['questions'], $storedItemIds)) {
            return response()->json([
                'success' => false,
                'message' => __('This questionnaire already has answers, so the IDs of its saved items can\'t change: the app files answers under them. You can still move items and add new ones.'),
            ], 422);
        }

        // With answers, a new item goes above every stored number: one at or
        // below it may belong to an item deleted in this save, and an old phone
        // would still file that item's answers under it.
        $highestStored = $hasEntries ? max([0, ...array_values($storedItemIds)]) : 0;
        foreach ($validated['questions'] as $question) {
            $isNew = ! array_key_exists(strtolower((string) ($question['uuid'] ?? '')), $storedItemIds);
            if ($isNew && isset($question['item_id']) && (int) $question['item_id'] <= $highestStored) {
                return response()->json([
                    'success' => false,
                    'message' => __('This questionnaire already has answers, so a new item needs an ID above :highest: a lower one may belong to a deleted item that has answers.', ['highest' => $highestStored]),
                ], 422);
            }
        }

        $validated['questions'] = $this->withItemIds($validated['questions'], $storedItemIds, $highestStored);
        if ($this->exceedsMaxItemId($validated['questions'])) {
            return $this->noItemIdLeft();
        }
        $itemIds = array_column($validated['questions'], 'item_id');
        if (count($itemIds) !== count(array_unique($itemIds))) {
            return response()->json([
                'success' => false,
                'message' => __('Two items have the same ID.'),
            ], 422);
        }

        DB::connection('mart')->beginTransaction();

        try {
            $contentBefore = $schedule->contentFingerprint();

            // Update schedule basic fields
            if (isset($validated['introductory_text'])) {
                $schedule->introductory_text = $validated['introductory_text'];
            }
            if (isset($validated['name'])) {
                $schedule->name = $validated['name'];
            }
            if (isset($validated['type'])) {
                $schedule->type = $validated['type'];
            }
            $schedule->questionnaire_id = $newQuestionnaireId;

            // Update timing config if any timing fields are provided.
            // NOTE: `show_after_repeating` must be in this list — without it,
            // the update path silently drops the field even though the store
            // path saves it (see BE.7 in Stefan's round-2 report: the option
            // wasn't persisting on edit).
            $timingFields = ['start_date_time', 'end_date_time', 'start_on_first_login', 'start_hours_after_login',
                'use_dynamic_end_date', 'daily_interval_duration', 'min_break_between', 'max_daily_submits',
                'max_total_submits', 'daily_start_time', 'daily_end_time', 'quest_available_at',
                'show_after_repeating'];

            $hasTimingUpdates = collect($timingFields)->contains(fn($field) => array_key_exists($field, $validated));

            if ($hasTimingUpdates) {
                $currentTiming = $schedule->timing_config ?? [];
                foreach ($timingFields as $field) {
                    if (array_key_exists($field, $validated)) {
                        $currentTiming[$field] = $validated[$field];
                    }
                }
                $schedule->timing_config = $currentTiming;
            }

            // Update notification config if any notification fields are provided
            $notifFields = ['show_progress_bar', 'show_notifications', 'notification_text'];
            $hasNotifUpdates = collect($notifFields)->contains(fn($field) => array_key_exists($field, $validated));

            if ($hasNotifUpdates) {
                $currentNotif = $schedule->notification_config ?? [];
                foreach ($notifFields as $field) {
                    if (array_key_exists($field, $validated)) {
                        $currentNotif[$field] = $validated[$field];
                    }
                }
                $schedule->notification_config = $currentNotif;
            }

            // Update data donation fields (mutually exclusive)
            if (array_key_exists('is_ios_data_donation', $validated)) {
                $schedule->is_ios_data_donation = $validated['is_ios_data_donation'];
            }
            if (array_key_exists('is_android_data_donation', $validated)) {
                $schedule->is_android_data_donation = $validated['is_android_data_donation'];
            }

            $schedule->save();
            if ($newQuestionnaireId !== $oldQuestionnaireId) {
                $this->moveShowAfterLinks($martProject, [$oldQuestionnaireId => $newQuestionnaireId]);
            }

            // Questions left out go first, so a new question can take a
            // deleted one's number.
            $keptUuids = array_values(array_filter(array_column($validated['questions'], 'uuid')));
            $schedule->questions()->whereNotIn('uuid', $keptUuids)->delete();

            // Clear every number that changes before writing the new ones, so
            // swapped numbers never meet in the unique index.
            foreach ($validated['questions'] as $questionData) {
                $uuid = strtolower((string) ($questionData['uuid'] ?? ''));
                if ($uuid !== '' && ($storedItemIds[$uuid] ?? null) !== $questionData['item_id']) {
                    MartQuestion::where('uuid', $uuid)->where('schedule_id', $schedule->id)->update(['item_id' => null]);
                }
            }

            foreach ($validated['questions'] as $index => $questionData) {
                if (!empty($questionData['uuid'])) {
                    // Update existing question
                    $question = MartQuestion::find($questionData['uuid']);

                    if (! $question || $question->schedule_id !== $schedule->id) {
                        throw new \Exception(__('Item :uuid not found in this questionnaire', ['uuid' => $questionData['uuid']]));
                    }

                    // Update question (automatically creates history and increments version)
                    $saved = $question->updateQuestion([
                        'text' => $questionData['text'],
                        'image_url' => $questionData['image_url'] ?? null,
                        'video_url' => $questionData['video_url'] ?? null,
                        'type' => $questionData['type'],
                        'config' => $questionData['config'] ?? [],
                        'is_mandatory' => $questionData['mandatory'],
                    ]);

                    if (!$saved) {
                        throw new \Exception(__('Failed to save item :uuid', ['uuid' => $questionData['uuid']]));
                    }

                    // Update number and position
                    $question->item_id = $questionData['item_id'];
                    $question->position = $index + 1;
                    $question->save();
                } else {
                    // Create new question
                    MartQuestion::create([
                        'schedule_id' => $schedule->id,
                        'item_id' => $questionData['item_id'],
                        'position' => $index + 1,
                        'text' => $questionData['text'],
                        'image_url' => $questionData['image_url'] ?? null,
                        'video_url' => $questionData['video_url'] ?? null,
                        'type' => $questionData['type'],
                        'config' => $questionData['config'] ?? [],
                        'is_mandatory' => $questionData['mandatory'],
                        'version' => 1,
                    ]);
                }
            }

            if ($schedule->fresh()->contentFingerprint() !== $contentBefore) {
                $schedule->increment('version');
            }

            if (array_key_exists('data_donation_break', $validated)) {
                $mainProject->setMartDataDonationBreak($validated['data_donation_break'] === null ? null : $validated['data_donation_break'] + 0);
            }

            DB::connection('mart')->commit();

            return response()->json([
                'success' => true,
                'schedule' => $schedule->fresh()->load('questions'),
            ]);
        } catch (\Exception $e) {
            DB::connection('mart')->rollBack();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Whether a saved question is sent with an item ID other than its stored
     * one. The app files answers under the item ID, so once there are
     * answers a phone with the old numbers would put them on the wrong
     * questions. A question sent without an ID keeps its own.
     */
    private function changesSavedItemIds(array $questions, array $storedItemIds): bool
    {
        foreach ($questions as $question) {
            $uuid = strtolower((string) ($question['uuid'] ?? ''));
            $sent = $question['item_id'] ?? null;
            if ($sent !== null && array_key_exists($uuid, $storedItemIds) && (int) $sent !== $storedItemIds[$uuid]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Gives every question an item ID: the one it is sent with, else its
     * stored one, else the highest in use (and at least $floor) + 1, in the
     * order they arrive.
     *
     * @param  array<string, int>  $storedItemIds  by lower-case uuid
     */
    private function withItemIds(array $questions, array $storedItemIds = [], int $floor = 0): array
    {
        foreach ($questions as &$question) {
            $uuid = strtolower((string) ($question['uuid'] ?? ''));
            $id = $question['item_id'] ?? $storedItemIds[$uuid] ?? null;
            $question['item_id'] = $id === null ? null : (int) $id;
        }
        unset($question);

        $next = max([$floor, ...array_filter(array_column($questions, 'item_id'))]) + 1;
        foreach ($questions as &$question) {
            $question['item_id'] ??= $next++;
        }

        return $questions;
    }

    /**
     * Whether a number withItemIds() gave out is above the highest item ID:
     * sent numbers are capped by validation, given ones are not.
     */
    private function exceedsMaxItemId(array $questions): bool
    {
        return max([0, ...array_column($questions, 'item_id')]) > MartQuestion::MAX_ITEM_ID;
    }

    private function noItemIdLeft(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => __('A new item would get an ID above 999. Give it a free ID from 1 to 999.'),
        ], 422);
    }

    /**
     * Whether questionnaire IDs are fixed: once a participant has logged in,
     * their phone files answers and notifications under them. Answers count
     * too, for cases created before logins were recorded.
     */
    private function questionnaireIdsLocked(Project $project, MartProject $martProject): bool
    {
        return $project->cases()->whereNotNull('first_login_at')->exists()
            || MartSchedule::forProject($martProject->id)->whereHas('entries')->exists();
    }

    private function questionnaireIdsLockedResponse(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => __('Participants have already logged in to this project, so its questionnaire IDs can\'t change: their phones file answers under them.'),
        ], 422);
    }

    /** A questionnaire ID no other questionnaire in the project has. */
    private function questionnaireIdIsFree(?int $martProjectId, ?int $exceptScheduleId = null): \Illuminate\Validation\Rules\Unique
    {
        return \Illuminate\Validation\Rule::unique('mart.mart_schedules', 'questionnaire_id')
            ->where('mart_project_id', $martProjectId ?? 0)
            ->ignore($exceptScheduleId);
    }

    /**
     * Point other questionnaires' "show after" setting at the new IDs,
     * given as old ID => new ID.
     */
    private function moveShowAfterLinks(MartProject $martProject, array $newIds): void
    {
        foreach (MartSchedule::forProject($martProject->id)->get() as $schedule) {
            $timing = $schedule->timing_config ?? [];
            $linked = $timing['show_after_repeating']['repeatingQuestId'] ?? null;
            if ($linked !== null && array_key_exists((int) $linked, $newIds)) {
                $timing['show_after_repeating']['repeatingQuestId'] = $newIds[(int) $linked];
                $schedule->timing_config = $timing;
                $schedule->save();
            }
        }
    }

    /** Validation messages for questionnaire IDs, in the editor's words. */
    private function questionnaireIdMessages(): array
    {
        $range = __('A questionnaire ID must be a whole number from 1 to 2147483.');

        return [
            'questionnaire_id.unique' => __('Another questionnaire in this project already has this ID.'),
            'questionnaire_id.integer' => $range,
            'questionnaire_id.min' => $range,
            'questionnaire_id.max' => $range,
        ];
    }

    /** Validation messages for item IDs, in the editor's words. */
    private function itemIdMessages(): array
    {
        return [
            'questions.*.item_id.distinct' => __('Two items have the same ID.'),
            'questions.*.item_id' => __('An item ID must be a whole number from 1 to 999.'),
        ];
    }

    /**
     * A range values question needs at least 2 options: the app reads the
     * first and last one without a check, and crashes on an empty list.
     *
     * The rule sits on the whole question, so it also catches a missing
     * config. A rule on questions.*.config.options would make validate()
     * drop every other config key.
     */
    private function rangeValuesHaveTwoOptions(): \Closure
    {
        return function (string $attribute, $question, \Closure $fail) {
            if (! is_array($question) || ($question['type'] ?? null) !== 'range values') {
                return;
            }

            $options = $question['config']['options'] ?? null;
            if (! is_array($options) || count($options) < 2) {
                $fail(__('A slider with labels needs at least 2 labels.'));
            }
        };
    }

    /**
     * A file upload question needs a size from 1 to 50 MB and at least one
     * format, each one the server takes. Otherwise the app lets the
     * participant pick a file the server refuses, and then stops the whole
     * submit with a message that is usually off screen.
     *
     * A blank format arrives as null (TrimStrings, ConvertEmptyStringsToNull)
     * and is refused too: the app would read no formats as any file. The
     * config is saved as sent; ScaleResource normalises it on the way out.
     *
     * On the whole question, like rangeValuesHaveTwoOptions(), so the other
     * config keys are kept.
     */
    private function fileUploadHasLimits(): \Closure
    {
        return function (string $attribute, $question, \Closure $fail) {
            if (! is_array($question) || ($question['type'] ?? null) !== 'file') {
                return;
            }

            $options = $question['config']['fileUploadOptions'] ?? null;
            $maxFileSize = $options['maxFileSize'] ?? null;
            $serverLimit = MartFile::MAX_FILE_SIZE / 1024 / 1024;
            if (! is_numeric($maxFileSize) || $maxFileSize < 1 || $maxFileSize > $serverLimit) {
                $fail(__('A file upload needs a maximum file size from 1 to :limit MB.', ['limit' => $serverLimit]));
            }

            $formats = $options['allowedFormats'] ?? null;
            if (! is_array($formats) || $formats === []) {
                $fail(__('A file upload needs at least one file format.'));

                return;
            }

            foreach ($formats as $format) {
                if (! in_array(MartFile::normaliseFileFormat($format), MartFile::FILE_UPLOAD_EXTENSIONS, true)) {
                    $fail(__('A file upload can only allow :formats.', ['formats' => implode(', ', MartFile::FILE_UPLOAD_EXTENSIONS)]));

                    return;
                }
            }
        };
    }

    /**
     * An audio or video upload's limits are optional. A set maximum file size
     * is from 1 to 50 MB, as the server refuses a larger file, and a set
     * maximum length is at least 1 second. configCountsAreWholeNumbers()
     * refuses a length that isn't a whole number.
     *
     * On the whole question, like rangeValuesHaveTwoOptions(), so the other
     * config keys are kept.
     */
    private function mediaUploadHasValidLimits(): \Closure
    {
        return function (string $attribute, $question, \Closure $fail) {
            $type = is_array($question) ? ($question['type'] ?? null) : null;
            if ($type !== 'audio' && $type !== 'video') {
                return;
            }

            $options = $question['config'][$type === 'audio' ? 'audioUploadOptions' : 'videoUploadOptions'] ?? null;
            if (! is_array($options)) {
                return;
            }

            $maxFileSize = $options['maxFileSize'] ?? null;
            $serverLimit = MartFile::MAX_FILE_SIZE / 1024 / 1024;
            if ($maxFileSize !== null && $maxFileSize !== ''
                && (! is_numeric($maxFileSize) || $maxFileSize < 1 || $maxFileSize > $serverLimit)) {
                $fail($type === 'audio'
                    ? __('An audio upload maximum file size must be between 1 and :limit MB.', ['limit' => $serverLimit])
                    : __('A video upload maximum file size must be between 1 and :limit MB.', ['limit' => $serverLimit]));
            }

            $maxLength = $options[$type === 'audio' ? 'maxAudioLength' : 'maxVideoLength'] ?? null;
            if (filter_var($maxLength, FILTER_VALIDATE_INT) !== false && $maxLength < 1) {
                $fail($type === 'audio'
                    ? __('Maximum audio length must be at least 1 second.')
                    : __('Maximum video length must be at least 1 second.'));
            }
        };
    }

    /**
     * A display item that shows answer options, disabled, shows them as
     * single or multiple choice, with at least 2 options, none of them blank.
     * The editor drops blank ones; ScaleResource would send one as an option
     * without text. Without a displaySelection it's plain text and passes.
     *
     * A blank option arrives as null (ConvertEmptyStringsToNull). On the
     * whole question, like rangeValuesHaveTwoOptions(), so the other config
     * keys are kept.
     */
    private function displaySelectionHasTwoOptions(): \Closure
    {
        return function (string $attribute, $question, \Closure $fail) {
            if (! is_array($question) || ($question['type'] ?? null) !== 'display') {
                return;
            }

            $config = $question['config'] ?? null;
            if (($config['displaySelection'] ?? null) === null) {
                return;
            }

            if (MartQuestion::displaySelectionType($config) === null) {
                $fail(__('Answering options on a text-only item are single or multiple choice.'));

                return;
            }

            $options = (array) ($config['options'] ?? []);
            $filledIn = array_filter($options, fn ($option) => is_string($option) && trim($option) !== '');
            if (count($options) < 2 || count($filledIn) !== count($options)) {
                $fail(__('Answering options on a text-only item need at least 2 answering options, none of them blank.'));
            }
        };
    }

    /**
     * The app shows config.posterUrl on a video until it plays, so it's
     * checked like image_url and video_url: a URL of at most 2048
     * characters, by the check the url rule uses. An empty field arrives as
     * null (ConvertEmptyStringsToNull) and passes; the API leaves it out.
     *
     * On the whole question, like rangeValuesHaveTwoOptions(), so the other
     * config keys are kept.
     */
    private function posterUrlIsAUrl(): \Closure
    {
        return function (string $attribute, $question, \Closure $fail) {
            if (! is_array($question) || ! is_array($question['config'] ?? null)) {
                return;
            }

            $posterUrl = $question['config']['posterUrl'] ?? null;
            if ($posterUrl === null) {
                return;
            }

            if (! is_string($posterUrl) || ! Str::isUrl($posterUrl) || mb_strlen($posterUrl) > 2048) {
                $fail(__('The poster image needs a valid URL of at most 2048 characters.'));
            }
        };
    }

    /**
     * config.randomPositionWithinQuestionnaire is saved as sent and reaches
     * the app as it is, so it has to be true or false. The boolean rule
     * would also take 1 and "1".
     *
     * On the whole question, like rangeValuesHaveTwoOptions(), so the other
     * config keys are kept.
     */
    private function randomPositionIsABoolean(): \Closure
    {
        return function (string $attribute, $question, \Closure $fail) {
            if (! is_array($question) || ! is_array($question['config'] ?? null)) {
                return;
            }

            $randomPosition = $question['config']['randomPositionWithinQuestionnaire'] ?? null;
            if ($randomPosition !== null && ! is_bool($randomPosition)) {
                $fail(__('Random position within questionnaire must be true or false.'));
            }
        };
    }

    /**
     * The config values the app reads as whole numbers: number and slider
     * limits, max digits, timer seconds, photo quality, audio and video
     * length, the jump and the randomization group. A whole-number string
     * passes, as the editor sends jumpCondition as one ("0"). Slider step
     * size, defaults and file sizes in MB can be decimals and aren't checked.
     *
     * On the whole question, like rangeValuesHaveTwoOptions(), so the other
     * config keys are kept.
     */
    private function configCountsAreWholeNumbers(): \Closure
    {
        return function (string $attribute, $question, \Closure $fail) {
            if (! is_array($question) || ! is_array($question['config'] ?? null)) {
                return;
            }

            $fields = [
                'min', 'max', 'maxDigits', 'timer.time',
                'photoUploadOptions.quality', 'audioUploadOptions.maxAudioLength', 'videoUploadOptions.maxVideoLength',
                'jump.jumpCondition', 'jump.jumpOver', 'randomizationGroupId',
            ];
            $number = (int) Str::afterLast($attribute, '.') + 1;

            foreach ($fields as $field) {
                $value = data_get($question['config'], $field);
                if ($value !== null && (is_bool($value) || filter_var($value, FILTER_VALIDATE_INT) === false)) {
                    $fail(__('Item :number: :field must be a whole number.', ['number' => $number, 'field' => $field]));
                }
            }
        };
    }

    /**
     * A jump may skip at most all items after the question but one: the app
     * shows an empty page when a jump skips every remaining item. The app
     * counts the items to skip by position, so the question's place is its
     * place in the order the questions arrive in, the order they are saved in.
     * A display item's jump is never sent, so it is not checked.
     *
     * On the whole question, like rangeValuesHaveTwoOptions(), so the other
     * config keys are kept.
     */
    private function jumpLeavesAnItem(Request $request): \Closure
    {
        return function (string $attribute, $question, \Closure $fail) use ($request) {
            $questions = $request->input('questions');
            if (! is_array($question) || ! is_array($questions) || ($question['type'] ?? null) === 'display') {
                return;
            }

            $jumpOver = filter_var(data_get($question, 'config.jump.jumpOver'), FILTER_VALIDATE_INT);
            if ($jumpOver === false) {
                return;
            }

            $position = array_search(Str::afterLast($attribute, '.'), array_map('strval', array_keys($questions)), true);
            if ($position === false) {
                return;
            }

            $itemsAfter = count($questions) - $position - 1;
            if ($jumpOver > $itemsAfter - 1) {
                $fail(__('Item :number: A jump must leave at least one item after it.', ['number' => $position + 1]));
            }
        };
    }

    /**
     * Get question version history for a questionnaire.
     * Now queries MartQuestionHistory for each question
     */
    public function history(MartSchedule $schedule)
    {
        // Get main project for authorization
        $martProject = $schedule->martProject;
        $mainProject = $martProject->mainProject();

        if (! $mainProject) {
            return response()->json([
                'success' => false,
                'message' => __('Main project not found'),
            ], 404);
        }

        $this->authorize('view', $mainProject);

        // Get questions with their history
        $questions = $schedule->questions()->with('history')->get();

        $historyData = $questions->map(function ($question) {
            return [
                'question_uuid' => $question->uuid,
                'question_text' => $question->text,
                'current_version' => $question->version,
                'history' => $question->history,
            ];
        });

        return response()->json([
            'success' => true,
            'questions' => $historyData,
        ]);
    }

    /**
     * Delete a questionnaire (schedule) and its questions.
     * Preserves MartQuestionHistory for data integrity.
     */
    public function destroy(MartSchedule $schedule)
    {
        // Get main project for authorization
        $martProject = $schedule->martProject;
        $mainProject = $martProject->mainProject();

        if (! $mainProject) {
            return response()->json([
                'success' => false,
                'message' => __('Main project not found'),
            ], 404);
        }

        $this->authorize('update', $mainProject);

        DB::connection('mart')->beginTransaction();

        try {
            // Delete per-case schedule overrides (if table exists)
            try {
                \App\Mart\MartCaseSchedule::where('schedule_id', $schedule->id)->delete();
            } catch (\Illuminate\Database\QueryException $e) {
                // Table may not exist in some environments, skip silently
                \Log::debug('MartCaseSchedule table not found, skipping deletion');
            }

            // Delete questions (MartQuestionHistory is preserved - it uses question_uuid, not foreign key)
            $schedule->questions()->delete();

            // Delete the schedule itself
            $schedule->delete();

            DB::connection('mart')->commit();

            return response()->json([
                'success' => true,
                'message' => __('Questionnaire deleted successfully'),
            ]);
        } catch (\Exception $e) {
            DB::connection('mart')->rollBack();

            \Log::error('Failed to delete questionnaire', [
                'schedule_id' => $schedule->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => __('Failed to delete questionnaire: :error', ['error' => $e->getMessage()]),
            ], 500);
        }
    }
}
