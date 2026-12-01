<?php

namespace Tests\Feature;

use App\Project;
use App\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * A MART project's password, which participants enter in the app after the
 * project ID (check-access). Researchers set it when they create the project
 * and in Project Settings. The MART connection is rolled back too.
 */
class MartProjectPasswordTest extends TestCase
{
    private const PASSWORD = 'Spring-Study';

    private Project $martProject;

    private User $participant;

    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $this->martProject = $this->martProjectWithPassword(self::PASSWORD);
        $this->participant = User::factory()->create([
            'email' => 'participant@example.com',
            'password' => bcrypt('participant-password'),
            'email_verified_at' => now(),
        ]);
    }

    /** @test */
    public function the_right_password_opens_the_project()
    {
        $this->checkAccess($this->martProject->id, self::PASSWORD)->assertOk();
    }

    /** @test */
    public function a_wrong_password_is_refused()
    {
        $this->checkAccess($this->martProject->id, 'wrong')
            ->assertStatus(403)
            ->assertJson(['step' => 'project_credentials_invalid']);
    }

    /** @test */
    public function a_wrong_password_creates_no_case()
    {
        $this->checkAccess($this->martProject->id, 'wrong');

        $this->assertDatabaseMissing('cases', ['project_id' => $this->martProject->id, 'user_id' => $this->participant->id]);
    }

    /** @test */
    public function the_password_is_case_sensitive()
    {
        $this->checkAccess($this->martProject->id, strtolower(self::PASSWORD))->assertStatus(403);
    }

    /** @test */
    public function spaces_around_the_sent_password_are_ignored()
    {
        $this->checkAccess($this->martProject->id, '  '.self::PASSWORD.' ')->assertOk();
    }

    /** @test */
    public function an_unknown_project_id_gets_the_same_answer_as_a_wrong_password()
    {
        $this->assertSame(
            $this->checkAccess($this->martProject->id, 'wrong')->json(),
            $this->checkAccess(999999999, self::PASSWORD)->json(),
        );
    }

    /** @test */
    public function an_unknown_project_id_is_refused_with_403()
    {
        $this->checkAccess(999999999, self::PASSWORD)->assertStatus(403);
    }

    /** @test */
    public function a_metag_project_gets_the_same_answer_as_a_wrong_password()
    {
        $this->assertSame(
            $this->checkAccess($this->martProject->id, 'wrong')->json(),
            $this->checkAccess($this->project->id, self::PASSWORD)->json(),
        );
    }

    /** @test */
    public function a_project_without_a_password_is_refused()
    {
        $project = $this->martProjectWithPassword(null);

        $this->checkAccess($project->id, 'anything')->assertStatus(403);
    }

    /** @test */
    public function a_login_without_the_password_field_is_a_422()
    {
        $this->passScreensOneAndTwo();

        $this->postJson('/api/mobile/auth/check-access', [
            'email' => $this->participant->email,
            'projectId' => $this->martProject->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['projectPassword']);
    }

    /** @test */
    public function the_structure_never_contains_the_password()
    {
        $this->checkAccess($this->martProject->id, self::PASSWORD)->assertOk();

        $body = $this->actingAs($this->participant, 'api')
            ->getJson("/api/mobile/projects/{$this->martProject->id}/structure")
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString(self::PASSWORD, $body);
    }

    /** @test */
    public function a_new_mart_project_needs_a_password()
    {
        $this->actingAs($this->user)
            ->postJson('/projects', ['name' => 'Study', 'description' => 'A study', 'isMart' => true])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['projectPassword']);
    }

    /** @test */
    public function a_new_mart_project_stores_its_password_trimmed()
    {
        $id = $this->actingAs($this->user)
            ->postJson('/projects', ['name' => 'Study', 'description' => 'A study', 'isMart' => true, 'projectPassword' => ' secret '])
            ->assertStatus(201)
            ->json('id');

        $this->assertSame('secret', Project::find($id)->martProjectPassword());
    }

    /** @test */
    public function a_new_metag_project_needs_no_password()
    {
        $this->actingAs($this->user)
            ->postJson('/projects', ['name' => 'Diary', 'description' => 'A diary', 'inputs' => '[]'])
            ->assertStatus(201);
    }

    /** @test */
    public function saving_settings_without_a_password_is_refused()
    {
        $this->saveSettings($this->martConfigWith(null))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['projectPassword']);
    }

    /** @test */
    public function saving_settings_with_a_blank_password_is_refused()
    {
        $this->saveSettings($this->martConfigWith('   '))->assertStatus(422);
    }

    /** @test */
    public function saving_settings_stores_the_password_trimmed()
    {
        $this->saveSettings($this->martConfigWith(' new-one '))->assertOk();

        $this->assertSame('new-one', $this->martProject->fresh()->martProjectPassword());
    }

    /** @test */
    public function a_rename_without_inputs_keeps_the_password()
    {
        $this->actingAs($this->user)
            ->patchJson("/projects/{$this->martProject->id}", ['name' => 'Renamed', 'description' => 'Still a study'])
            ->assertOk();

        $this->assertSame(self::PASSWORD, $this->martProject->fresh()->martProjectPassword());
    }

    /** @test */
    public function a_duplicate_keeps_the_password()
    {
        $this->actingAs($this->user)->get("/projects/{$this->martProject->id}/duplicate");

        $copy = Project::where('id', '!=', $this->martProject->id)->latest('id')->first();

        $this->assertSame(self::PASSWORD, $copy->martProjectPassword());
    }

    private function martProjectWithPassword(?string $password): Project
    {
        $project = Project::factory()->create([
            'created_by' => $this->user->id,
            'inputs' => json_encode([$this->martConfigWith($password)]),
        ]);
        \App\Mart\MartProject::create(['main_project_id' => $project->id]);

        return $project;
    }

    private function martConfigWith(?string $password): array
    {
        $config = ['type' => 'mart', 'name' => 'MART Configuration', 'answers' => [], 'projectOptions' => []];
        if ($password !== null) {
            $config['projectOptions']['projectPassword'] = $password;
        }

        return $config;
    }

    private function saveSettings(array $martConfig)
    {
        return $this->actingAs($this->user)->patchJson("/projects/{$this->martProject->id}", [
            'name' => 'Study',
            'description' => 'A study',
            'inputs' => json_encode([$martConfig]),
        ]);
    }

    private function passScreensOneAndTwo(): void
    {
        $this->postJson('/api/mobile/auth/check-email', ['email' => $this->participant->email]);
        $this->postJson('/api/mobile/auth/check-password', ['email' => $this->participant->email, 'password' => 'participant-password']);
    }

    private function checkAccess(int $projectId, string $password)
    {
        $this->passScreensOneAndTwo();

        return $this->postJson('/api/mobile/auth/check-access', [
            'email' => $this->participant->email,
            'projectId' => $projectId,
            'projectPassword' => $password,
        ]);
    }
}
