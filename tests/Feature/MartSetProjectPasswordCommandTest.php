<?php

namespace Tests\Feature;

use App\Project;
use Tests\TestCase;

/**
 * mart:set-project-password gives MART projects a project password, for
 * staging after the password became required. It never runs in production.
 */
class MartSetProjectPasswordCommandTest extends TestCase
{
    private function martProject(?string $password = null): Project
    {
        $options = $password === null ? [] : ['projectPassword' => $password];

        return Project::factory()->create([
            'created_by' => $this->user->id,
            'inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'answers' => [], 'projectOptions' => $options]]),
        ]);
    }

    /** @test */
    public function it_sets_the_password_on_a_project_without_one()
    {
        $project = $this->martProject();

        $this->artisan('mart:set-project-password', ['password' => '123'])->assertSuccessful();

        $this->assertSame('123', $project->fresh()->martProjectPassword());
    }

    /** @test */
    public function it_keeps_a_password_a_project_already_has()
    {
        $project = $this->martProject('spring');

        $this->artisan('mart:set-project-password', ['password' => '123'])->assertSuccessful();

        $this->assertSame('spring', $project->fresh()->martProjectPassword());
    }

    /** @test */
    public function with_all_it_replaces_existing_passwords()
    {
        $project = $this->martProject('spring');

        $this->artisan('mart:set-project-password', ['password' => '123', '--all' => true])->assertSuccessful();

        $this->assertSame('123', $project->fresh()->martProjectPassword());
    }

    /** @test */
    public function it_keeps_the_other_project_options()
    {
        $project = Project::factory()->create([
            'created_by' => $this->user->id,
            'inputs' => json_encode([['type' => 'mart', 'name' => 'MART Configuration', 'projectOptions' => ['collectAndroidStats' => true]]]),
        ]);

        $this->artisan('mart:set-project-password', ['password' => '123']);

        $this->assertTrue(json_decode($project->fresh()->inputs, true)[0]['projectOptions']['collectAndroidStats']);
    }

    /** @test */
    public function it_leaves_metag_projects_alone()
    {
        $this->artisan('mart:set-project-password', ['password' => '123']);

        $this->assertSame('[]', $this->project->fresh()->inputs);
    }

    /** @test */
    public function it_refuses_a_blank_password()
    {
        $this->martProject();

        $this->artisan('mart:set-project-password', ['password' => '  '])->assertFailed();
    }

    /** @test */
    public function it_refuses_to_run_in_production()
    {
        $project = $this->martProject();
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('mart:set-project-password', ['password' => '123'])->assertFailed();

        $this->assertNull($project->fresh()->martProjectPassword());
    }
}
