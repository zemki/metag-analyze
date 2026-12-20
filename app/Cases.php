<?php

namespace App;

use App\Enums\CaseStatus;
use App\Helpers\Helper;
use App\Mart\MartCaseSchedule;
use App\Mart\MartEntry;
use App\Mart\MartEntryAnswers;
use App\Mart\MartSchedule;
use App\Notifications\researcherNotificationToUser;
use App\Setting;
use Carbon\Carbon;
use File;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use JetBrains\PhpStorm\Pure;
use Throwable;

/**
 * Case, is a reserved keyword in most programming languages, that's why we use Cases
 */
class Cases extends Model
{
    use HasFactory;

    protected const string VALUE = 'value';

    protected const string PR_INPUTS = 'pr_inputs';

    protected const string ENTRIES = 'entries';

    protected const string TITLE = 'title';

    protected const string AVAILABLE = 'available';

    protected const string INPUTS = 'inputs';

    protected const string MULTIPLE_CHOICE = 'multiple choice';

    protected const string ONE_CHOICE = 'one choice';

    protected const string SCALE = 'scale';

    protected $table = 'cases';

    protected $appends = ['entries_count'];

    protected $guarded = [];

    protected $casts = [
        'first_login_at' => 'datetime',
        'qr_token_generated_at' => 'datetime',
        'qr_token_revoked_at' => 'datetime',
    ];

    /**
     * Set by loadMartEntriesCounts() or loadMartEntries(). Null means the count
     * comes from `entries`, so MeTag cases never look at MART.
     */
    private ?int $martEntriesCount = null;

    public static function boot()
    {
        parent::boot();
        static::deleting(function ($case) {
            $owner = $case->project->created_by === auth()->user()->id;
            if ($owner) {
                foreach ($case->entries as $entry) {
                    $entry->delete();
                }

                foreach ($case->plannedNotifications() as $notification) {
                    $notification->delete();
                }

                foreach ($case->files as $file) {
                    File::delete($file->path);
                    $file->delete();
                }
            }
        });
    }

    public static function getMediaValues(Cases $case): array
    {
        $mediaValues = [];
        $mediaEntries = $case->entries()
            ->join('media', 'entries.media_id', '=', 'media.id')
            ->get()
            ->map
            ->only(['name', 'begin', 'end'])
            ->flatten()
            ->chunk(3)
            ->toArray();
        $availableMedia = $case->entries()
            ->leftJoin('media', 'entries.media_id', '=', 'media.id')
            ->pluck('media.name')->unique()->toArray();
        foreach (array_map('array_values', $mediaEntries) as $media) {
            array_push($mediaValues, [self::VALUE => $media[0], 'start' => $media[1], 'end' => $media[2]]);
        }

        return [$mediaValues, $availableMedia];
    }

    public function entries()
    {
        return $this->hasMany(Entry::class, 'case_id', 'id');
    }

    public static function getInputValues(Cases $case, &$data): array
    {
        $entries = $case->entries()
            ->join('cases', 'entries.case_id', '=', 'cases.id')
            ->join('projects', 'cases.project_id', '=', 'projects.id')
            ->select('entries.inputs', 'entries.begin', 'entries.end', 'projects.inputs as pr_inputs')
            ->get()
            ->toArray();
        $inputType = function ($value) {
            return $value->type;
        };
        $availableInputs = array_map($inputType, json_decode($entries[0][self::PR_INPUTS]));
        $inputValues = [];
        foreach ($entries as $entry) {
            $inputs = json_decode($entry[self::INPUTS], true);
            $project_inputs = json_decode($entry[self::PR_INPUTS], true);
            foreach ($inputs as $key => $index) {
                if ($key == 'firstValue') {
                    continue;
                }
                foreach ($project_inputs as $project_input) {
                    if ($key === 'file') {
                        $project_input['name'] = 'file';
                    }

                    if ($project_input['name'] === $key) {
                        array_push($inputValues, [self::VALUE => $index, 'type' => $project_input['type'], 'name' => $key, 'start' => $entry['begin'], 'end' => $entry['end']]);
                    }
                }
            }
        }
        $availableOptions = json_decode($entries[0][self::PR_INPUTS]);
        foreach ($availableOptions as $availableOption) {
            $availableOptions[$availableOption->type] = $availableOption;
        }

        foreach ($availableInputs as $availableInput) {
            self::formatInputValues($data, $availableInput, $availableOptions, $inputValues);
            foreach ($inputValues as $inputValue) {
                $inputIsUsedInEntries = $inputValue['type'] == $availableInput && $inputValue != null;
                if ($inputIsUsedInEntries) {
                    if ($inputValue['type'] === 'audio recording') {
                        $inputValue['value'] = 'File';
                    }
                    array_push($data['entries']['inputs'][$availableInput], $inputValue);
                }
            }
        }

        return [$availableInputs, $data];
    }

    /**
     * Provide the available values for the default additional inputs
     */
    private static function formatInputValues(&$data, $availableInput, $availableOptions, array $inputValues): void
    {
        $data[self::ENTRIES][self::INPUTS][$availableInput] = [];
        $data[self::ENTRIES][self::INPUTS][$availableInput][self::TITLE] = $availableInput;
        if ($availableInput === self::MULTIPLE_CHOICE) {
            $data[self::ENTRIES][self::INPUTS][$availableInput][self::TITLE] = $availableInput;
            $data[self::ENTRIES][self::INPUTS][$availableInput][self::AVAILABLE] = $availableOptions[self::MULTIPLE_CHOICE]->answers;
            $data[self::ENTRIES][self::INPUTS][$availableInput][self::TITLE] = $availableOptions[self::MULTIPLE_CHOICE]->name;
        } elseif ($availableInput === self::ONE_CHOICE) {
            $data[self::ENTRIES][self::INPUTS][$availableInput][self::AVAILABLE] = $availableOptions[self::ONE_CHOICE]->answers;
            $data[self::ENTRIES][self::INPUTS][$availableInput][self::TITLE] = $availableOptions[self::ONE_CHOICE]->name;
        } elseif ($availableInput === self::SCALE) {
            $data[self::ENTRIES][self::INPUTS][$availableInput][self::AVAILABLE] = ['0', '1', '2', '3', '4', '5'];
            $data[self::ENTRIES][self::INPUTS][$availableInput][self::TITLE] = $availableOptions[self::SCALE]->name;
        } elseif ($availableInput === 'text') {
            $data[self::ENTRIES][self::INPUTS][$availableInput][self::AVAILABLE] = [];
            $data[self::ENTRIES][self::INPUTS][$availableInput][self::TITLE] = $availableOptions['text']->name;
            // loop through the values you already have and make it part of the 'available'
            foreach ($inputValues as $inputValue) {
                if ($inputValue['type'] === 'text') {
                    array_push($data[self::ENTRIES][self::INPUTS][$availableInput][self::AVAILABLE], $inputValue[self::VALUE]);
                }
            }
        } elseif ($availableInput === 'audio recording') {
            $data[self::ENTRIES][self::INPUTS][$availableInput][self::AVAILABLE] = ['File', 'No File'];
            $data[self::ENTRIES][self::INPUTS][$availableInput][self::TITLE] = $availableOptions['audio recording']->name;
        }
    }

    /**
     * calcilate the duration of the case
     *
     * @return false|string
     */
    public static function calculateDuration(?int $datetime, $caseDuration)
    {
        // Default to current timestamp if datetime is not provided (e.g., QR code login)
        $datetime = $datetime ?? time();

        $sub = substr($caseDuration, strpos($caseDuration, ':') + strlen(':'), strlen($caseDuration));
        $realDuration = (int) substr($sub, 0, strpos($sub, '|'));

        return date('d.m.Y', $datetime + $realDuration * 3600);
    }

    /**
     * @return BelongsTo
     */
    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return string
     */
    public function path()
    {
        return "/cases/{$this->id}";
    }

    /**
     * show grouped entries graph path
     *
     * @return string
     */
    public function groupedEntriesPath()
    {
        return "/groupedcases/{$this->id}";
    }

    /**
     * show distinct entries graph path
     *
     * @return string
     */
    public function distinctpath()
    {
        return "/distinctcases/{$this->id}";
    }

    /**
     * assign a user to this case
     * this will be the user that fills the entries
     *
     * @param  $user  user to assign to the case
     * @return User
     */
    public function addUser($user)
    {
        if (is_array($user)) {
            $user = User::firstOrCreate($user);
        }
        $this->user()->associate($user);
        $this->save();

        // Auto-create planned notifications for MART projects with repeating questionnaires
        $this->createAutoNotificationsForMartProject($user);

        return $user;
    }

    /**
     * Create automatic planned notifications for MART projects with repeating questionnaires
     */
    private function createAutoNotificationsForMartProject($user)
    {
        $project = $this->project;

        if (! $project->isMartProject()) {
            return;
        }

        // First, try to use new questionnaire schedules system from MART database
        $martProject = $project->martProject();
        if ($martProject) {
            $schedules = \App\Mart\MartSchedule::forProject($martProject->id)->get();
            if ($schedules->isNotEmpty()) {
                $this->createNotificationsFromSchedules($user, $schedules);

                return;
            }
        }

        // Fallback to legacy notification config for backward compatibility
        $inputs = json_decode($project->inputs, true);

        if (! $inputs || ! is_array($inputs)) {
            return;
        }

        // Find MART configuration
        $martConfig = null;
        foreach ($inputs as $input) {
            if (isset($input['type']) && $input['type'] === 'mart') {
                $martConfig = $input;
                break;
            }
        }

        if (! $martConfig || ! isset($martConfig['projectOptions'])) {
            return;
        }

        $options = $martConfig['projectOptions'];

        // Check if this is a repeating questionnaire with notification config (legacy)
        if (isset($options['questionnaireType']) &&
            $options['questionnaireType'] === 'repeating' &&
            isset($options['notificationConfig']) &&
            $options['notificationConfig']['enabled']) {

            $notificationConfig = $options['notificationConfig'];

            // Create the planning string in the format expected by the system
            $frequency = $this->mapFrequencyToText($notificationConfig['frequency']);
            $planningText = $frequency . ' at 09:00'; // Default time, can be customized

            // Create planned notification (legacy format)
            $user->notify(new researcherNotificationToUser([
                'title' => 'Study Reminder',
                'message' => $notificationConfig['text'] ?? 'You have a new questionnaire available',
                'case' => ['id' => $this->id],
                'planning' => $planningText,
            ]));
        }
    }

    /**
     * Create notifications from new questionnaire schedules system
     */
    public function createNotificationsFromSchedules($user, $schedules)
    {
        foreach ($schedules as $schedule) {
            $notificationConfig = $schedule->notification_config ?? [];
            $timingConfig = $schedule->timing_config ?? [];

            if ($schedule->type === 'repeating' && ($notificationConfig['show_notifications'] ?? false)) {
                // Create the planning string in the format expected by the system
                $planningText = 'Every day at '.($timingConfig['daily_start_time'] ?? '09:00');

                // Create planned notification with questionnaire ID.
                // Guarded by try-catch because this runs inside a loop over the schedules of
                // a case being created and one failure should not stop the
                // remaining schedules, nor cancel the case itself
                try {
                    $user->notify(new researcherNotificationToUser([
                        'title' => $schedule->name ?? 'Study Reminder',
                        'message' => $notificationConfig['notification_text'] ?? 'You have a new questionnaire available',
                        'case' => ['id' => $this->id],
                        'questionnaire_id' => $schedule->questionnaire_id,
                        'planning' => $planningText,
                    ]));
                } catch (Throwable $e) {
                    Log::error('Failed to create a planned notification for a case schedule', [
                        'case_id' => $this->id,
                        'schedule_id' => $schedule->id ?? null,
                        'user_id' => $user->id ?? null,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * Map frequency values to text format expected by notification system
     */
    private function mapFrequencyToText($frequency)
    {
        $mapping = [
            'daily' => 'Every day',
            'every-2-days' => 'Every 2 days',
            'every-3-days' => 'Every 3 days',
            'weekly' => 'Every week',
        ];

        return $mapping[$frequency] ?? 'Every day';
    }

    /**
     * @return BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * edit the case only if has no entries
     */
    public function isEditable(): bool
    {
        return ! $this->entries()->count() > 0;
    }

    /**
     * Check whether right now is past the time of the last day
     *
     * @return bool
     */
    public function isConsultable()
    {
        $timestampLastDay = strtotime($this->lastDay());
        $now = strtotime(date('Y-m-d H:i:s'));

        return $timestampLastDay < $now;
    }

    /**
     * write the duration from the database value to a readable format
     */
    public function lastDay(): string
    {
        return Helper::get_string_between($this->duration, 'lastDay:', '|');
    }

    /**
     * @return bool
     */
    public function notYetStarted()
    {
        $now = strtotime(date('Y-m-d H:i:s'));
        $timestampFirstDay = strtotime($this->firstDay());

        return $this->lastDay() == '' || ($now < $timestampFirstDay);
    }

    /**
     * Get the first day of the case, when the user started by login the app
     */
    #[Pure]
    public function firstDay(): string
    {
        // `?:`, not `??`: get_string_between() returns an empty string when the
        // key is absent, never null, so a null-coalesce never reached the
        // startDay fallback.
        return Helper::get_string_between($this->duration, 'firstDay:', '|')
            ?: Helper::get_string_between($this->duration, 'startDay:', '|');
    }

    /**
     * Get the start day of the case, when the day is manually set
     */
    #[Pure]
    public function startDay(): string
    {
        return Helper::get_string_between($this->duration, 'startDay:', '|');
    }

    /**
     * A backend case is a case where you can fill entries only in the backend
     */
    #[Pure]
    public function isBackend(): bool
    {
        // For MART projects, cases are never considered "backend"
        // since they're designed for mobile app usage
        if ($this->project && $this->project->isMartProject()) {
            return false;
        }

        return Helper::get_string_between($this->duration, 'value:', '|') == 0;
    }

    public function notifications(): array|DatabaseNotificationCollection
    {
        return $this->user->notifications->sortByDesc('created_at')->where('data.case', $this->id)->where('data.planning', false);
    }

    public function plannedNotifications()
    {

        return Notification::whereJsonDoesntContain('data->planning', false)
            ->where('data->case', $this->id)
            ->get();

    }

    /**
     * Get the comments for the blog post.
     */
    public function files()
    {
        return $this->hasMany(Files::class, 'case_id');
    }

    /**
     * Get the current status of this case
     */
    public function getStatus(): CaseStatus
    {
        // Backend cases (standard projects only)
        if ($this->isBackend()) {
            return CaseStatus::BACKEND;
        }

        $now = strtotime(date('Y-m-d H:i:s'));
        $lastDay = $this->lastDay();
        $firstDay = $this->firstDay();

        if ($firstDay && $now < strtotime($firstDay)) {
            return CaseStatus::PENDING;
        }

        // A MART case has no lastDay: the participant's first login in the
        // app starts it. Other cases without one haven't started.
        if (empty($lastDay)) {
            return $this->first_login_at && $this->project?->isMartProject()
                ? CaseStatus::ACTIVE
                : CaseStatus::PENDING;
        }

        // If past lastDay, it's completed
        if ($now > strtotime($lastDay)) {
            return CaseStatus::COMPLETED;
        }

        // Otherwise it's active
        return CaseStatus::ACTIVE;
    }

    /**
     * Whether the case's entries can be opened: active and completed cases,
     * in MeTag and MART projects alike.
     */
    public function isAccessible(): bool
    {
        $status = $this->getStatus();

        return $status === CaseStatus::ACTIVE || $status === CaseStatus::COMPLETED;
    }

    /**
     * Accessor for entries_count, which is the count of entries
     *
     * @return int
     */
    public function getEntriesCountAttribute()
    {
        return $this->martEntriesCount ?? $this->entries()->count();
    }

    /**
     * Count the submissions of these MART cases in one query, so a list doesn't
     * query MART per case.
     */
    public static function loadMartEntriesCounts(Collection $cases): void
    {
        if ($cases->isEmpty()) {
            return;
        }

        $counts = MartEntry::whereIn('case_id', $cases->pluck('id'))
            ->selectRaw('case_id, count(*) as total')
            ->groupBy('case_id')
            ->pluck('total', 'case_id');

        foreach ($cases as $case) {
            $case->martEntriesCount = (int) ($counts[$case->id] ?? 0);
        }
    }

    /**
     * The planned end of each of these MART cases, keyed by case id: the latest
     * of the project's end and the end of each repeating questionnaire for that
     * participant (their own end, written at first login, else the
     * questionnaire's). Null when none of them is known, or when a questionnaire
     * with a login-dependent end has no end for the participant yet. All times are
     * wall-clock values in the app time zone. Two MART queries for the whole list.
     *
     * @return array<int, Carbon|null>
     */
    public static function plannedEnds(Project $project, Collection $cases): array
    {
        $martProject = $project->martProject();
        $schedules = $martProject
            ? MartSchedule::forProject($martProject->id)->repeating()->get(['id', 'timing_config'])
            : collect();
        $overrides = $schedules->isEmpty() || $cases->isEmpty()
            ? collect()
            : MartCaseSchedule::whereIn('case_id', $cases->pluck('id'))
                ->whereIn('schedule_id', $schedules->pluck('id'))
                ->get(['case_id', 'schedule_id', 'timing_overrides'])
                ->groupBy('case_id');
        $projectEnd = $project->martEndDateTime();

        $ends = [];
        foreach ($cases as $case) {
            $own = collect($overrides[$case->id] ?? [])->keyBy('schedule_id');
            $candidates = [$projectEnd];
            $unknown = false;
            foreach ($schedules as $schedule) {
                // A dynamic end depends on the participant's first login, so
                // before it the whole planned end is unknown.
                $timing = $schedule->timing_config ?? [];
                $ownEnd = $own->get($schedule->id)?->timing_overrides['end_date_time'] ?? null;
                if ($ownEnd === null && ($timing['use_dynamic_end_date'] ?? false)) {
                    $unknown = true;
                    break;
                }
                $candidates[] = MartSchedule::dateTimeFrom($ownEnd ?? ($timing['end_date_time'] ?? null));
            }
            $ends[$case->id] = $unknown ? null : collect($candidates)->filter()->max();
        }

        return $ends;
    }

    /**
     * Give these MART cases their submissions as `entries`, in one query.
     *
     * The rows are unsaved Entry models in the shape the case page reads. Their
     * ids are mart_entries ids, so they must never reach the entries routes:
     * EntryController refuses MART cases and the case page shows them in
     * MartEntryTable, which has no Edit or Delete. The mart_* keys carry the
     * questionnaire, the app's duration and the readable answers.
     */
    public static function loadMartEntries(Collection $cases): void
    {
        if ($cases->isEmpty()) {
            return;
        }

        $submissions = MartEntry::whereIn('case_id', $cases->pluck('id'))
            ->orderBy('id')
            ->get(['id', 'case_id', 'schedule_id', 'started_at', 'completed_at', 'duration_ms', 'created_at']);
        $answers = MartEntryAnswers::forEntries($submissions);
        $questionnaires = MartSchedule::whereIn('id', $submissions->pluck('schedule_id')->unique())->pluck('name', 'id');
        $submissions = $submissions->groupBy('case_id');

        foreach ($cases as $case) {
            $rows = collect($submissions[$case->id] ?? [])->map(fn (MartEntry $submission) => (new Entry)->forceFill([
                'id' => $submission->id,
                'case_id' => $case->id,
                'media_id' => null,
                'begin' => $submission->started_at->format('Y-m-d H:i:s'),
                'end' => $submission->completed_at->format('Y-m-d H:i:s'),
                'inputs' => '[]',
                'created_at' => $submission->created_at,
                'mart_questionnaire' => $questionnaires[$submission->schedule_id] ?? '',
                'mart_duration_ms' => $submission->duration_ms,
                'mart_answers' => $answers[$submission->id] ?? [],
            ]));

            $case->setRelation('entries', $rows);
            $case->martEntriesCount = $rows->count();
        }
    }

    /**
     * Check if case has a valid (non-revoked) QR token
     *
     * @return bool
     */
    public function hasValidQRToken(): bool
    {
        return !is_null($this->qr_token_uuid)
            && is_null($this->qr_token_revoked_at);
    }

    /**
     * Revoke the QR token
     *
     * @param string|null $reason
     * @return void
     */
    public function revokeQRToken(string $reason = null): void
    {
        $this->update([
            'qr_token_revoked_at' => now(),
            'qr_token_revoked_reason' => $reason ?? 'Revoked'
        ]);
    }

    /**
     * Check if case can generate QR code (API v2, non-MART, has user)
     *
     * @return bool
     */
    public function canGenerateQRCode(): bool
    {
        // Must have assigned user
        if (!$this->user_id || !$this->user) {
            return false;
        }

        // Must not be MART project
        if ($this->project->isMartProject()) {
            return false;
        }

        // Must be API v2 project
        $cutoffDate = Setting::get('api_v2_cutoff_date');
        if ($cutoffDate && $this->project->created_at < $cutoffDate) {
            return false;
        }

        return true;
    }
}
