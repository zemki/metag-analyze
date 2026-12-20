<?php

namespace App\Mart;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MartSchedule extends Model
{
    /**
     * The connection name for the model.
     */
    protected $connection = 'mart';

    /**
     * The table associated with the model.
     */
    protected $table = 'mart_schedules';

    /**
     * The attributes that are mass assignable.
     */
    /**
     * The highest questionnaire ID: scaleId is questionnaireId * 1000 + item
     * ID, and must stay a 32-bit integer.
     */
    public const MAX_QUESTIONNAIRE_ID = 2147483;

    protected $fillable = [
        'mart_project_id',
        'questionnaire_id',
        'version',
        'name',
        'introductory_text',
        'type',
        'timing_config',
        'notification_config',
        'is_ios_data_donation',
        'is_android_data_donation',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'version' => 'integer',
        'timing_config' => 'array',
        'notification_config' => 'array',
        'is_ios_data_donation' => 'boolean',
        'is_android_data_donation' => 'boolean',
    ];

    /**
     * What participants see of this questionnaire: its name, introductory
     * text and items in order. A save that changes it raises `version`;
     * timing and notification settings don't count.
     */
    public function contentFingerprint(): string
    {
        $items = $this->questions()->orderBy('position')->get()
            ->map(fn (MartQuestion $question) => [
                $question->item_id,
                $question->text,
                $question->type,
                self::sortedKeys($question->config ?? []),
                (bool) $question->is_mandatory,
                $question->image_url,
                $question->video_url,
            ])
            ->all();

        return hash('sha256', json_encode([$this->name, $this->introductory_text, $items]));
    }

    /**
     * Config keys in a fixed order, so the same settings saved in another
     * order count as unchanged.
     */
    private static function sortedKeys(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($item) => is_array($item) ? self::sortedKeys($item) : $item, $value);
    }

    /**
     * Get the MART project that owns this schedule.
     */
    public function martProject(): BelongsTo
    {
        return $this->belongsTo(MartProject::class, 'mart_project_id');
    }

    /**
     * Get the questions for this schedule.
     */
    public function questions(): HasMany
    {
        return $this->hasMany(MartQuestion::class, 'schedule_id')->orderBy('position');
    }

    /**
     * Get the entries for this schedule.
     */
    public function entries(): HasMany
    {
        return $this->hasMany(MartEntry::class, 'schedule_id');
    }

    /**
     * Scope to get schedules for a specific MART project.
     */
    public function scopeForProject($query, $martProjectId)
    {
        return $query->where('mart_project_id', $martProjectId);
    }

    /**
     * Scope to get single type schedules.
     */
    public function scopeSingle($query)
    {
        return $query->where('type', 'single');
    }

    /**
     * Scope to get repeating type schedules.
     */
    public function scopeRepeating($query)
    {
        return $query->where('type', 'repeating');
    }

    /**
     * Check if this is a single questionnaire.
     */
    public function isSingle(): bool
    {
        return $this->type === 'single';
    }

    /**
     * Check if this is a repeating questionnaire.
     */
    public function isRepeating(): bool
    {
        return $this->type === 'repeating';
    }

    /**
     * Convert schedule to mobile format according to martTypes.ts
     *
     * @param int|null $caseId Optional case ID to get per-case date overrides
     */
    public function toMobileFormat(?int $caseId = null): array
    {
        $timingConfig = $this->timing_config ?? [];
        $notificationConfig = $this->notification_config ?? [];

        // Check for per-case overrides if caseId is provided
        $overrides = [];
        if ($caseId) {
            $caseSchedule = MartCaseSchedule::getForCase($caseId, $this->id);
            if ($caseSchedule) {
                $overrides = $caseSchedule->timing_overrides ?? [];
            }
        }

        // Use override dates if available, otherwise use schedule defaults
        $startDateTime = $overrides['start_date_time'] ?? ($timingConfig['start_date_time'] ?? null);
        $endDateTime = $overrides['end_date_time'] ?? ($timingConfig['end_date_time'] ?? null);

        // Base format for all questionnaires
        $format = [
            'questionnaireId' => $this->questionnaire_id,
            'type' => $this->type,
            'startDateAndTime' => [
                'date' => $this->formatDateForMobile($startDateTime['date'] ?? null),
                'time' => $startDateTime['time'] ?? '00:00',
            ],
            'showProgressBar' => $notificationConfig['show_progress_bar'] ?? false,
            'showNotifications' => $notificationConfig['show_notifications'] ?? false,
            'notificationText' => $notificationConfig['notification_text'] ?? null,
        ];

        // Add repeating-specific fields
        if ($this->isRepeating()) {
            $format['endDateAndTime'] = [
                'date' => $this->formatDateForMobile($endDateTime['date'] ?? null),
                'time' => $endDateTime['time'] ?? '23:59',
            ];
            $format['minBreakBetweenQuestionnaire'] = $timingConfig['min_break_between'] ?? 180;
            $format['dailyIntervalDuration'] = $timingConfig['daily_interval_duration'] ?? 4;
            $format['maxDailySubmits'] = $timingConfig['max_daily_submits'] ?? 6;
            $format['dailyStartTime'] = $timingConfig['daily_start_time'] ?? '09:00';
            $format['dailyEndTime'] = $timingConfig['daily_end_time'] ?? '21:00';
            $format['questAvailableAt'] = $timingConfig['quest_available_at'] ?? 'startOfInterval';
        }

        // Add showAfterRepeating for single questionnaires if set
        if ($this->isSingle() && isset($timingConfig['show_after_repeating'])) {
            $format['showAfterRepeatingQ'] = $timingConfig['show_after_repeating'];
        }

        return $format;
    }

    /**
     * A stored {date, time} pair as a wall-clock moment in the app time zone.
     * The date is YYYY-MM-DD or DD.MM.YYYY, the time HH:MM; a missing time
     * is $defaultTime. Null when there is no valid date.
     */
    public static function dateTimeFrom(mixed $value, string $defaultTime = '23:59'): ?Carbon
    {
        $date = is_array($value) ? ($value['date'] ?? null) : null;
        if (! is_string($date)) {
            return null;
        }

        $time = $value['time'] ?? null;
        if (! is_string($time) || ! preg_match('/^\d{1,2}:\d{2}$/', $time)) {
            $time = $defaultTime;
        }

        foreach (['Y-m-d', 'd.m.Y'] as $format) {
            if (Carbon::canBeCreatedFromFormat($date, $format)) {
                [$hour, $minute] = explode(':', $time);

                return Carbon::createFromFormat($format, $date)->setTime((int) $hour, (int) $minute);
            }
        }

        return null;
    }

    /**
     * Format date from YYYY-MM-DD to DD.MM.YYYY for mobile
     */
    private function formatDateForMobile($date)
    {
        if (! $date) {
            return null;
        }

        // If already in DD.MM.YYYY format, return as is
        if (preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $date)) {
            return $date;
        }

        // Convert from YYYY-MM-DD to DD.MM.YYYY
        $timestamp = strtotime($date);
        if ($timestamp) {
            return date('d.m.Y', $timestamp);
        }

        return $date;
    }
}