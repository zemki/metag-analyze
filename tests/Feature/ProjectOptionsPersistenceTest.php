<?php

namespace Tests\Feature;

use App\Http\Controllers\MartApiController;
use App\Mart\MartProject;
use App\Project;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Pins MART project options, both ends: the controller must persist what the
 * form submits, an edit that omits the settings must not blank them, and the
 * mobile API must serve what is stored.
 *
 * Adapted from Helge's mart-web tests. There the options are project columns;
 * here they live in the 'mart' entry of projects.inputs.
 */
class ProjectOptionsPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->user);
    }

    private function martConfig(Project $project): array
    {
        return collect(json_decode($project->fresh()->inputs, true))
            ->firstWhere('type', 'mart');
    }

    private function makeMartProject(array $projectOptions): void
    {
        $this->project->update(['inputs' => json_encode([[
            'type' => 'mart',
            'name' => 'MART Configuration',
            'answers' => [],
            'projectOptions' => $projectOptions,
        ]])]);
        MartProject::firstOrCreate(['main_project_id' => $this->project->id]);
    }

    /**
     * Build the mobile-facing structure payload for the project.
     */
    private function structureOptions(Project $project): array
    {
        $resource = (new MartApiController)->getProjectStructure($this->structureRequest($project), $project->fresh());

        return json_decode(json_encode($resource->toArray(null)), true)['projectOptions']['options'];
    }

    /** @test */
    public function creating_a_mart_project_persists_its_availability_window()
    {
        $this->postJson('/projects', [
            'name' => 'New MART Study',
            'description' => 'created through the UI',
            'isMart' => true,
            'projectPassword' => 'study-password',
            'startDate' => '2026-03-01',
            'startTime' => '08:30',
            'endDate' => '2026-09-30',
            'endTime' => '20:15',
        ])->assertCreated();

        $project = Project::where('name', 'New MART Study')->firstOrFail();

        $this->assertSame([
            'projectPassword' => 'study-password',
            'startDateAndTime' => ['date' => '2026-03-01', 'time' => '08:30'],
            'endDateAndTime' => ['date' => '2026-09-30', 'time' => '20:15'],
        ], $this->martConfig($project)['projectOptions']);
    }

    /** @test */
    public function a_mart_project_created_without_options_serves_the_mart_defaults()
    {
        $this->postJson('/projects', [
            'name' => 'Bare Study',
            'description' => 'no options submitted',
            'isMart' => true,
            'projectPassword' => 'study-password',
        ])->assertCreated();

        $options = $this->structureOptions(Project::where('name', 'Bare Study')->firstOrFail());

        // The MART shape with its documented defaults, not the MeTag one.
        $this->assertArrayHasKey('singleQuestionnaires', $options);
        $this->assertTrue($options['collectDeviceInfos']);
        $this->assertFalse($options['collectAndroidStats']);
        $this->assertSame(24, $options['initialHoursOfAndroidStats']);
        $this->assertSame(2, $options['overlapAndroidStatsHours']);
    }

    /** @test */
    public function editing_the_options_reaches_the_project()
    {
        $this->makeMartProject([
            'startDateAndTime' => ['date' => '2020-01-01', 'time' => '01:00'],
        ]);

        $this->patchJson('/projects/' . $this->project->id, [
            'name' => $this->project->name,
            'description' => $this->project->description,
            'inputs' => json_encode([[
                'type' => 'mart',
                'name' => 'MART Configuration',
                'projectOptions' => [
                    'projectPassword' => 'study-password',
                    'startDateAndTime' => ['date' => '2027-05-05', 'time' => '07:45'],
                    'endDateAndTime' => ['date' => '2027-06-06', 'time' => '19:30'],
                    'collectAndroidStats' => true,
                    'initialHoursOfAndroidStats' => 480,
                    'minBreakBetweenAndroidStats' => 4,
                ],
            ]]),
        ])->assertSuccessful();

        $options = $this->martConfig($this->project)['projectOptions'];

        $this->assertSame(['date' => '2027-05-05', 'time' => '07:45'], $options['startDateAndTime']);
        $this->assertSame(['date' => '2027-06-06', 'time' => '19:30'], $options['endDateAndTime']);
        $this->assertTrue($options['collectAndroidStats']);
        $this->assertSame(480, $options['initialHoursOfAndroidStats']);
        $this->assertSame(4, $options['minBreakBetweenAndroidStats']);

        $served = $this->structureOptions($this->project);

        $this->assertSame(4, $served['minBreakBetweenAndroidStats']);
    }

    /** @test */
    public function an_edit_without_inputs_leaves_the_mart_config_intact()
    {
        $this->makeMartProject([
            'startDateAndTime' => ['date' => '2026-03-01', 'time' => '08:30'],
            'initialHoursOfAndroidStats' => 72,
        ]);

        $this->patchJson('/projects/' . $this->project->id, [
            'name' => 'Renamed',
            'description' => $this->project->description,
        ])->assertSuccessful();

        $this->assertSame('Renamed', $this->project->fresh()->name);
        $this->assertTrue($this->project->fresh()->isMartProject());
        $this->assertSame(72, $this->martConfig($this->project)['projectOptions']['initialHoursOfAndroidStats']);
    }

    /** @test */
    public function the_mobile_api_serves_the_stored_options()
    {
        $this->makeMartProject([
            'startDateAndTime' => ['date' => '2025-03-20', 'time' => '06:00'],
            'endDateAndTime' => ['date' => '2026-12-21', 'time' => '22:00'],
            'collectDeviceInfos' => true,
            'collectAndroidStats' => true,
            'initialHoursOfAndroidStats' => 720,
            'overlapAndroidStatsHours' => 3,
            'minBreakBetweenDataDonationQuestionnaires' => 1,
            'minBreakBetweenAndroidStats' => 6,
        ]);

        $options = $this->structureOptions($this->project);

        $this->assertSame('20.03.2025', $options['startDateAndTime']['date']);
        $this->assertSame('06:00', $options['startDateAndTime']['time']);
        $this->assertSame('21.12.2026', $options['endDateAndTime']['date']);
        $this->assertSame('22:00', $options['endDateAndTime']['time']);
        $this->assertTrue($options['collectDeviceInfos']);
        $this->assertTrue($options['collectAndroidStats']);
        $this->assertSame(720, $options['initialHoursOfAndroidStats']);
        $this->assertSame(3, $options['overlapAndroidStatsHours']);
        $this->assertSame(1, $options['minBreakBetweenDataDonationQuestionnaires']);
        $this->assertSame(6, $options['minBreakBetweenAndroidStats']);
    }

    /**
     * The project settings' "Collect Device Infos" switch, saved off, reaches
     * the app as false.
     *
     * @test
     */
    public function device_infos_switched_off_reach_the_app_as_false()
    {
        $this->makeMartProject([]);

        $this->patchJson('/projects/' . $this->project->id, [
            'name' => $this->project->name,
            'description' => $this->project->description,
            'inputs' => json_encode([[
                'type' => 'mart',
                'name' => 'MART Configuration',
                'projectOptions' => ['projectPassword' => 'study-password', 'collectDeviceInfos' => false],
            ]]),
        ])->assertSuccessful();

        $this->assertFalse($this->structureOptions($this->project)['collectDeviceInfos']);
    }

    /**
     * The app applies a minimum break only when its key is present, so a
     * project without one must not send the key at all.
     *
     * @test
     */
    public function minimum_breaks_that_were_never_set_are_left_out_of_the_payload()
    {
        $this->makeMartProject(['collectAndroidStats' => true]);

        $options = $this->structureOptions($this->project);

        $this->assertArrayNotHasKey('minBreakBetweenDataDonationQuestionnaires', $options);
        $this->assertArrayNotHasKey('minBreakBetweenAndroidStats', $options);
    }

    /** @test */
    public function blank_minimum_breaks_are_left_out_of_the_payload()
    {
        $this->makeMartProject([
            'minBreakBetweenDataDonationQuestionnaires' => null,
            'minBreakBetweenAndroidStats' => '',
        ]);

        $options = $this->structureOptions($this->project);

        $this->assertArrayNotHasKey('minBreakBetweenDataDonationQuestionnaires', $options);
        $this->assertArrayNotHasKey('minBreakBetweenAndroidStats', $options);
    }

    /** @test */
    public function negative_or_non_numeric_minimum_breaks_are_left_out_of_the_payload()
    {
        $this->makeMartProject([
            'minBreakBetweenDataDonationQuestionnaires' => -1,
            'minBreakBetweenAndroidStats' => 'six',
        ]);

        $options = $this->structureOptions($this->project);

        $this->assertArrayNotHasKey('minBreakBetweenDataDonationQuestionnaires', $options);
        $this->assertArrayNotHasKey('minBreakBetweenAndroidStats', $options);
    }

    /** @test */
    public function a_zero_minimum_break_is_sent_as_zero()
    {
        $this->makeMartProject(['minBreakBetweenAndroidStats' => 0]);

        $this->assertSame(0, $this->structureOptions($this->project)['minBreakBetweenAndroidStats']);
    }

    /** @test */
    public function a_decimal_minimum_break_stays_a_decimal()
    {
        $this->makeMartProject([
            'minBreakBetweenDataDonationQuestionnaires' => 1.5,
            'minBreakBetweenAndroidStats' => 0.25,
        ]);

        $options = $this->structureOptions($this->project);

        $this->assertSame(1.5, $options['minBreakBetweenDataDonationQuestionnaires']);
        $this->assertSame(0.25, $options['minBreakBetweenAndroidStats']);
    }

    /** @test */
    public function a_minimum_break_stored_as_a_string_is_sent_as_a_number()
    {
        $this->makeMartProject([
            'minBreakBetweenDataDonationQuestionnaires' => '1.5',
            'minBreakBetweenAndroidStats' => '6',
        ]);

        $options = $this->structureOptions($this->project);

        $this->assertSame(1.5, $options['minBreakBetweenDataDonationQuestionnaires']);
        $this->assertSame(6, $options['minBreakBetweenAndroidStats']);
    }

    private function createMartProjectWith(array $fields): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/projects', [
            'name' => 'Language Study',
            'description' => 'created through the UI',
            'isMart' => true,
            'projectPassword' => 'study-password',
            ...$fields,
        ]);
    }

    private function createdLanguageStudy(): Project
    {
        return Project::where('name', 'Language Study')->firstOrFail();
    }

    private function updateLanguage(mixed $language): \Illuminate\Testing\TestResponse
    {
        return $this->patchJson('/projects/' . $this->project->id, [
            'name' => $this->project->name,
            'description' => $this->project->description,
            'inputs' => json_encode([[
                'type' => 'mart',
                'name' => 'MART Configuration',
                'projectOptions' => ['projectPassword' => 'study-password', 'language' => $language],
            ]]),
        ]);
    }

    /** @test */
    public function creating_a_mart_project_persists_its_app_language()
    {
        $this->createMartProjectWith(['language' => 'en'])->assertCreated();

        $this->assertSame('en', $this->martConfig($this->createdLanguageStudy())['projectOptions']['language']);
    }

    /** @test */
    public function the_app_language_chosen_on_creation_is_served()
    {
        $this->createMartProjectWith(['language' => 'en'])->assertCreated();

        $this->assertSame('en', $this->structureOptions($this->createdLanguageStudy())['language']);
    }

    public static function unsetLanguages(): array
    {
        return [
            'omitted' => [[]],
            'empty string' => [['language' => '']],
            'null' => [['language' => null]],
        ];
    }

    /**
     * @test
     *
     * @dataProvider unsetLanguages
     */
    public function a_mart_project_created_without_an_app_language_stores_none(array $fields)
    {
        $this->createMartProjectWith($fields)->assertCreated();

        $this->assertArrayNotHasKey('language', $this->martConfig($this->createdLanguageStudy())['projectOptions']);
    }

    /**
     * @test
     *
     * @dataProvider unsetLanguages
     */
    public function a_mart_project_created_without_an_app_language_serves_none(array $fields)
    {
        $this->createMartProjectWith($fields)->assertCreated();

        $this->assertArrayNotHasKey('language', $this->structureOptions($this->createdLanguageStudy()));
    }

    /** @test */
    public function creating_a_mart_project_refuses_an_unsupported_app_language()
    {
        $this->createMartProjectWith(['language' => 'fr'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('language');
    }

    public static function supportedLanguages(): array
    {
        return [['de'], ['en'], ['es']];
    }

    /**
     * @test
     *
     * @dataProvider supportedLanguages
     */
    public function editing_the_app_language_reaches_the_project(string $language)
    {
        $this->makeMartProject([]);

        $this->updateLanguage($language)->assertSuccessful();

        $this->assertSame($language, $this->martConfig($this->project)['projectOptions']['language']);
    }

    /**
     * @test
     *
     * @dataProvider supportedLanguages
     */
    public function an_edited_app_language_is_served(string $language)
    {
        $this->makeMartProject([]);

        $this->updateLanguage($language)->assertSuccessful();

        $this->assertSame($language, $this->structureOptions($this->project)['language']);
    }

    public static function blankLanguages(): array
    {
        return [
            'empty string' => [''],
            'null' => [null],
        ];
    }

    /**
     * @test
     *
     * @dataProvider blankLanguages
     */
    public function clearing_the_app_language_removes_the_stored_key(?string $blank)
    {
        $this->makeMartProject(['language' => 'en']);

        $this->updateLanguage($blank)->assertSuccessful();

        $this->assertArrayNotHasKey('language', $this->martConfig($this->project)['projectOptions']);
    }

    /**
     * @test
     *
     * @dataProvider blankLanguages
     */
    public function a_cleared_app_language_is_not_served(?string $blank)
    {
        $this->makeMartProject(['language' => 'en']);

        $this->updateLanguage($blank)->assertSuccessful();

        $this->assertArrayNotHasKey('language', $this->structureOptions($this->project));
    }

    public static function unsupportedLanguages(): array
    {
        return [
            'unsupported locale' => ['fr'],
            'whitespace' => [' '],
            'not a string' => [123],
        ];
    }

    /**
     * @test
     *
     * @dataProvider unsupportedLanguages
     */
    public function editing_refuses_an_unsupported_app_language(mixed $language)
    {
        $this->makeMartProject(['language' => 'en']);

        $this->updateLanguage($language)
            ->assertStatus(422)
            ->assertJsonValidationErrors('language');
    }

    public static function unusableStoredLanguages(): array
    {
        return [
            'unsupported' => ['fr'],
            'not a string' => [123],
        ];
    }

    /**
     * @test
     *
     * @dataProvider unusableStoredLanguages
     */
    public function an_unusable_stored_app_language_is_not_served(mixed $stored)
    {
        $this->makeMartProject(['language' => $stored]);

        $this->assertArrayNotHasKey('language', $this->structureOptions($this->project));
    }
}
