<?php

namespace App\Http\Resources\Mart;

use App\Mart\MartSchedule;
use App\Project;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectOptionsResource extends JsonResource
{
    protected $martConfig;

    protected $schedules;

    protected $caseId;

    public function __construct($resource, $martConfig = null, $schedules = null, $caseId = null)
    {
        parent::__construct($resource);
        $this->martConfig = $martConfig;
        $this->schedules = $schedules;
        $this->caseId = $caseId;
    }

    public function toArray($request)
    {
        // Get questionnaire schedules if not provided
        if ($this->schedules === null) {
            $martProject = $this->martProject();
            if ($martProject) {
                $this->schedules = MartSchedule::forProject($martProject->id)->get();
            } else {
                $this->schedules = collect();
            }
        }

        // Separate schedules by type.
        //
        // Data-donation questionnaires (`is_ios_data_donation` or
        // `is_android_data_donation`) have no schedule of their own: the app
        // shows one after a regular single or repeating questionnaire. They
        // surface through `projectOptions.iOSDataDonationQuestionnaire`
        // / `androidDataDonationQuestionnaire` and the top-level
        // `questionnaires` catalog, but they must NOT appear in
        // `singleQuestionnaires` (the mobile's scheduler input), or the
        // scheduler will try to plan them like a normal single
        // questionnaire.
        $singleQuestionnaires = [];
        $repeatingQuestionnaires = [];

        if ($this->schedules) {
            foreach ($this->schedules as $schedule) {
                if ($schedule->is_ios_data_donation || $schedule->is_android_data_donation) {
                    continue;
                }
                if ($schedule->isSingle()) {
                    $singleQuestionnaires[] = $schedule->toMobileFormat($this->caseId);
                } else {
                    $repeatingQuestionnaires[] = $schedule->toMobileFormat($this->caseId);
                }
            }
        }

        if ($this->martConfig) {
            // MART project - use MART configuration with schedules. A project
            // created without an availability window has no projectOptions
            // yet; it still gets the MART shape with the defaults below.
            $projectOptions = $this->martConfig['projectOptions'] ?? [];

            // Convert date/time format
            $startDateTime = null;
            $endDateTime = null;

            if (isset($projectOptions['startDateAndTime'])) {
                $startDate = $projectOptions['startDateAndTime']['date'];
                $startTime = $projectOptions['startDateAndTime']['time'] ?? '00:00';
                $startDateTime = date('Y-m-d\TH:i:s\Z', strtotime("$startDate $startTime"));
            }

            if (isset($projectOptions['endDateAndTime'])) {
                $endDate = $projectOptions['endDateAndTime']['date'];
                $endTime = $projectOptions['endDateAndTime']['time'] ?? '23:59';
                $endDateTime = date('Y-m-d\TH:i:s\Z', strtotime("$endDate $endTime"));
            }

            return [
                'projectId' => $this->id,
                'projectName' => $this->name,
                'options' => [
                    ...$this->appLanguage($projectOptions),
                    // Per spec: always emit usable start/end so the mobile never
                    // has to handle null. When the researcher hasn't set anything:
                    // start defaults to "now"; end defaults to ~10 years from now
                    // (effectively "indefinitely" while still being a comparable
                    // timestamp on the mobile side).
                    'startDateAndTime' => [
                        'date' => $this->formatDateForMobile(
                            $projectOptions['startDateAndTime']['date'] ?? now()->format('Y-m-d')
                        ),
                        'time' => $projectOptions['startDateAndTime']['time']
                            ?? now()->format('H:i'),
                    ],
                    'endDateAndTime' => [
                        'date' => $this->formatDateForMobile(
                            $projectOptions['endDateAndTime']['date'] ?? now()->addYears(10)->format('Y-m-d')
                        ),
                        'time' => $projectOptions['endDateAndTime']['time'] ?? '23:59',
                    ],
                    'collectDeviceInfos' => $projectOptions['collectDeviceInfos'] ?? true,
                    'iOSDataDonationQuestionnaire' => $this->getIOSDataCollectionQuestionnaireId(),
                    'androidDataDonationQuestionnaire' => $this->getAndroidDataCollectionQuestionnaireId(),
                    'collectAndroidStats' => $projectOptions['collectAndroidStats'] ?? false,
                    'initialHoursOfAndroidStats' => $projectOptions['initialHoursOfAndroidStats'] ?? 24,
                    'overlapAndroidStatsHours' => $projectOptions['overlapAndroidStatsHours'] ?? 2,
                    ...$this->minimumBreaks($projectOptions),
                    'pages' => $this->pages()->pluck('id')->toArray(),
                    'pagesToShowInMenu' => $this->pages()->where('show_in_menu', true)->orderBy('sort_order')->pluck('id')->toArray(),
                    'pagesToShowOnFirstAppStart' => $this->pages()->where('show_on_first_app_start', true)->orderBy('sort_order')->pluck('id')->toArray(),
                    'successPage' => $this->getPageIdByType('success'),
                    'androidStatsPermissionPage' => $this->getPageIdByType('android_stats_permission'),
                    'androidNotificationPermissionPage' => $this->getPageIdByType('android_notification_permission'),
                    'iOSNotificationPermissionPage' => $this->getPageIdByType('ios_notification_permission'),
                    // Add questionnaire schedules
                    'singleQuestionnaires' => $singleQuestionnaires,
                    'repeatingQuestionnaires' => $repeatingQuestionnaires,
                ],
            ];
        } else {
            // Standard MetaG project - backward compatibility
            $startDay = null;
            $endDay = null;

            if (isset($this->cases) && $this->cases->count() > 0) {
                $case = $this->cases->first();
                $startDay = $case->startDay();
                $endDay = $case->lastDay();
            }

            return [
                'projectId' => $this->id,
                'projectName' => $this->name,
                'options' => [
                    'startDate' => $startDay ? date('Y-m-d\TH:i:s\Z', strtotime($startDay)) : null,
                    'endDate' => $endDay ? date('Y-m-d\TH:i:s\Z', strtotime($endDay)) : null,
                    'startTime' => null,
                    'endTime' => null,
                    'breakBetweenQuestionSheets' => 0,
                    'relatedQuestionSheets' => [
                        [
                            'sheetId' => 1,
                            'type' => 'initial',
                        ],
                    ],
                    'useNotifications' => true,
                ],
            ];
        }
    }

    /**
     * The app's default UI language. Sent only when a supported one is stored:
     * without the key the app picks its own.
     */
    private function appLanguage(array $projectOptions): array
    {
        $language = $projectOptions['language'] ?? null;

        return is_string($language) && in_array($language, Project::MART_LANGUAGES, true)
            ? ['language' => $language]
            : [];
    }

    /**
     * The two minimum breaks, in hours. The app applies a break only when its
     * key is present, so a key without a usable value is left out. `+ 0`
     * keeps 6 an integer and 1.5 a decimal.
     */
    private function minimumBreaks(array $projectOptions): array
    {
        $breaks = [];

        foreach (['minBreakBetweenDataDonationQuestionnaires', 'minBreakBetweenAndroidStats'] as $key) {
            $value = $projectOptions[$key] ?? null;
            if (is_numeric($value) && $value >= 0) {
                $breaks[$key] = $value + 0;
            }
        }

        return $breaks;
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

    /**
     * Get the iOS data donation questionnaire ID for this project.
     * Returns the questionnaire ID marked as iOS data donation questionnaire.
     *
     * @return int|null
     */
    private function getIOSDataCollectionQuestionnaireId()
    {
        $martProject = $this->martProject();
        if (! $martProject) {
            return null;
        }

        // Find the questionnaire marked as iOS data donation
        $schedule = MartSchedule::forProject($martProject->id)
            ->where('is_ios_data_donation', true)
            ->first();

        return $schedule ? $schedule->questionnaire_id : null;
    }

    /**
     * Get the Android data donation questionnaire ID for this project.
     * Returns the questionnaire ID marked as Android data donation questionnaire.
     *
     * @return int|null
     */
    private function getAndroidDataCollectionQuestionnaireId()
    {
        $martProject = $this->martProject();
        if (! $martProject) {
            return null;
        }

        // Find the questionnaire marked as Android data donation
        $schedule = MartSchedule::forProject($martProject->id)
            ->where('is_android_data_donation', true)
            ->first();

        return $schedule ? $schedule->questionnaire_id : null;
    }

    /**
     * Get a page ID by its type for this project.
     *
     * @param string $pageType One of: 'success', 'android_stats_permission',
     *                         'android_notification_permission', 'ios_notification_permission'
     * @return int|null
     */
    private function getPageIdByType(string $pageType): ?int
    {
        $martProject = $this->martProject();
        if (!$martProject) {
            return null;
        }

        $page = $martProject->pages()->where('page_type', $pageType)->first();
        return $page ? $page->id : null;
    }
}
