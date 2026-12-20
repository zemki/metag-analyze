<?php

namespace Tests\Feature;

use App\Mart\MartProject;
use App\Mart\MartSchedule;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The questionnaire count fields and the item values the app reads as whole
 * numbers take whole numbers only, on create and on update.
 */
class MartQuestionnaireIntegerFieldsTest extends TestCase
{
    protected $martProject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project->update([
            'inputs' => json_encode([
                ['type' => 'mart', 'name' => 'MART Configuration'],
            ]),
        ]);

        // MART DB doesn't roll back between tests.
        $this->martProject = MartProject::firstOrCreate(['main_project_id' => $this->project->id]);
    }

    private function repeatingPayload(array $overrides = []): array
    {
        return array_merge([
            'questionnaire_id' => random_int(100000, 999999),
            'name' => 'Integer counts',
            'type' => 'repeating',
            'start_on_first_login' => true,
            'use_dynamic_end_date' => true,
            'daily_start_time' => '09:00',
            'daily_end_time' => '21:00',
            'daily_interval_duration' => 4,
            'min_break_between' => 30,
            'max_daily_submits' => 3,
            'max_total_submits' => 21,
            'show_progress_bar' => true,
            'show_notifications' => false,
            'questions' => [
                ['text' => 'Test question', 'type' => 'text', 'mandatory' => true],
            ],
        ], $overrides);
    }

    public static function decimalCounts(): array
    {
        return [
            'max daily submits' => ['max_daily_submits', 2.5],
            'max total submits' => ['max_total_submits', 10.5],
            'interval duration' => ['daily_interval_duration', 1.5],
            'minimum break' => ['min_break_between', 0.5],
            'hours after login' => ['start_hours_after_login', 1.5],
        ];
    }

    #[DataProvider('decimalCounts')]
    public function test_store_refuses_a_decimal_count(string $field, float $value): void
    {
        $this->actingAs($this->user);

        $response = $this->postJson("/projects/{$this->project->id}/questionnaires", $this->repeatingPayload([$field => $value]));

        $response->assertStatus(422)->assertJsonValidationErrors($field);
    }

    #[DataProvider('decimalCounts')]
    public function test_update_refuses_a_decimal_count(string $field, float $value): void
    {
        $this->actingAs($this->user);

        $schedule = MartSchedule::create([
            'mart_project_id' => $this->martProject->id,
            'questionnaire_id' => random_int(100000, 999999),
            'name' => 'Repeating Questionnaire',
            'type' => 'repeating',
            'timing_config' => ['start_on_first_login' => true],
            'notification_config' => ['show_notifications' => false],
        ]);

        $response = $this->putJson("/questionnaires/{$schedule->id}/questions", [
            $field => $value,
            'questions' => [
                ['text' => 'Test question', 'type' => 'text', 'mandatory' => true],
            ],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors($field);
    }

    public function test_store_refuses_a_decimal_show_after_amount(): void
    {
        $this->actingAs($this->user);

        $response = $this->postJson("/projects/{$this->project->id}/questionnaires", [
            'questionnaire_id' => random_int(100000, 999999),
            'name' => 'Single after repeating',
            'type' => 'single',
            'start_on_first_login' => true,
            'show_progress_bar' => true,
            'show_notifications' => false,
            'show_after_repeating' => ['repeatingQuestId' => 1, 'showAfterAmount' => 2.5],
            'questions' => [
                ['text' => 'Test question', 'type' => 'text', 'mandatory' => true],
            ],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('show_after_repeating.showAfterAmount');
    }

    public function test_store_accepts_whole_number_counts(): void
    {
        $this->actingAs($this->user);

        $response = $this->postJson("/projects/{$this->project->id}/questionnaires", $this->repeatingPayload());

        $response->assertStatus(200)->assertJson(['success' => true]);
    }

    private function item(string $type, array $config): array
    {
        return ['text' => 'Test question', 'type' => $type, 'mandatory' => true, 'config' => $config];
    }

    private function repeatingSchedule(): MartSchedule
    {
        return MartSchedule::create([
            'mart_project_id' => $this->martProject->id,
            'questionnaire_id' => random_int(100000, 999999),
            'name' => 'Repeating Questionnaire',
            'type' => 'repeating',
            'timing_config' => ['start_on_first_login' => true],
            'notification_config' => ['show_notifications' => false],
        ]);
    }

    public static function decimalItemValues(): array
    {
        $choices = ['Yes', 'No'];

        return [
            'number min' => ['number', ['min' => 0.5, 'max' => 10]],
            'number max' => ['number', ['min' => 0, 'max' => 10.5]],
            'max digits' => ['number', ['maxDigits' => 2.5]],
            'slider min' => ['range', ['min' => 0.5, 'max' => 10, 'step' => 1]],
            'slider max' => ['range', ['min' => 0, 'max' => 9.5, 'step' => 1]],
            'timer seconds' => ['text', ['timer' => ['time' => 1.5, 'showCountdown' => true]]],
            'photo quality' => ['photo', ['photoUploadOptions' => ['quality' => 50.5]]],
            'audio length' => ['audio', ['audioUploadOptions' => ['maxAudioLength' => 30.5]]],
            'video length' => ['video', ['videoUploadOptions' => ['maxVideoLength' => 30.5]]],
            'jump condition' => ['one choice', ['options' => $choices, 'jump' => ['jumpCondition' => '0.5', 'jumpOver' => 1]]],
            'jump over' => ['one choice', ['options' => $choices, 'jump' => ['jumpCondition' => '0', 'jumpOver' => 1.5]]],
            'randomization group' => ['text', ['randomizationGroupId' => 1.5]],
        ];
    }

    #[DataProvider('decimalItemValues')]
    public function test_store_refuses_a_decimal_item_value(string $type, array $config): void
    {
        $this->actingAs($this->user);

        $response = $this->postJson("/projects/{$this->project->id}/questionnaires", $this->repeatingPayload([
            'questions' => [$this->item($type, $config), $this->item('text', []), $this->item('text', []), $this->item('text', [])],
        ]));

        $response->assertStatus(422)->assertJsonValidationErrors('questions.0');
    }

    #[DataProvider('decimalItemValues')]
    public function test_update_refuses_a_decimal_item_value(string $type, array $config): void
    {
        $this->actingAs($this->user);

        $response = $this->putJson("/questionnaires/{$this->repeatingSchedule()->id}/questions", [
            'questions' => [$this->item($type, $config), $this->item('text', []), $this->item('text', []), $this->item('text', [])],
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('questions.0');
    }

    public function test_store_accepts_whole_number_item_values(): void
    {
        $this->actingAs($this->user);

        $response = $this->postJson("/projects/{$this->project->id}/questionnaires", $this->repeatingPayload([
            'questions' => [
                $this->item('number', ['min' => 0, 'max' => 100, 'maxDigits' => 3, 'timer' => ['time' => 30, 'showCountdown' => true]]),
                $this->item('range', ['min' => -5, 'max' => 5, 'step' => 1]),
                $this->item('one choice', ['options' => ['Yes', 'No'], 'jump' => ['jumpCondition' => '0', 'jumpOver' => 1], 'randomizationGroupId' => 2]),
                $this->item('photo', ['photoUploadOptions' => ['quality' => 90]]),
                $this->item('audio', ['audioUploadOptions' => ['maxAudioLength' => 60]]),
                $this->item('video', ['videoUploadOptions' => ['maxVideoLength' => 30]]),
            ],
        ]));

        $response->assertStatus(200)->assertJson(['success' => true]);
    }

    public function test_update_accepts_whole_number_item_values(): void
    {
        $this->actingAs($this->user);

        $response = $this->putJson("/questionnaires/{$this->repeatingSchedule()->id}/questions", [
            'questions' => [
                $this->item('one choice', ['options' => ['Yes', 'No'], 'jump' => ['jumpCondition' => '1', 'jumpOver' => 2]]),
                $this->item('range', ['min' => 0, 'max' => 10, 'step' => 1, 'timer' => ['time' => 20, 'showCountdown' => false]]),
                $this->item('text', []),
                $this->item('text', []),
            ],
        ]);

        $response->assertStatus(200);
    }

    public function test_store_still_accepts_decimal_step_default_and_file_sizes(): void
    {
        $this->actingAs($this->user);

        $response = $this->postJson("/projects/{$this->project->id}/questionnaires", $this->repeatingPayload([
            'questions' => [
                $this->item('range', ['min' => 0, 'max' => 10, 'step' => 0.5, 'defaultValue' => 2.5]),
                $this->item('number', ['min' => 0, 'max' => 10, 'defaultValue' => 1.5]),
                $this->item('audio', ['audioUploadOptions' => ['maxFileSize' => 2.5]]),
                $this->item('video', ['videoUploadOptions' => ['maxFileSize' => 7.5]]),
                $this->item('file', ['fileUploadOptions' => ['maxFileSize' => 2.5, 'allowedFormats' => ['.pdf']]]),
            ],
        ]));

        $response->assertStatus(200)->assertJson(['success' => true]);
    }
}
