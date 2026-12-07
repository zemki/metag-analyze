<?php

namespace Tests\Feature;

use App\Mail\VerificationEmail;
use App\Project;
use App\Role;
use App\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Sharing a project: only its owner or an admin invites and removes people,
 * and no account token leaves the server.
 */
class ProjectInviteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** @test */
    public function the_owner_can_invite_a_new_researcher()
    {
        $project = $this->ownedProject();

        $this->actingAs($this->user)
            ->postJson('/projects/invite', ['email' => 'new.person@example.org', 'project' => $project->id])
            ->assertOk();

        $this->assertTrue($project->invited()->where('email', 'new.person@example.org')->exists());
    }

    /** @test */
    public function a_new_invitee_gets_the_set_password_mail()
    {
        $project = $this->ownedProject();

        $this->actingAs($this->user)
            ->postJson('/projects/invite', ['email' => 'new.person@example.org', 'project' => $project->id]);

        Mail::assertSent(VerificationEmail::class, fn ($mail) => $mail->hasTo('new.person@example.org'));
    }

    /** @test */
    public function a_researcher_cannot_add_themselves_to_someone_elses_project()
    {
        $project = $this->ownedProject();
        $stranger = $this->researcher();

        $this->actingAs($stranger)
            ->postJson('/projects/invite', ['email' => $stranger->email, 'project' => $project->id])
            ->assertForbidden();

        $this->assertFalse($project->invited()->whereKey($stranger->id)->exists());
    }

    /** @test */
    public function an_invited_member_cannot_invite_others()
    {
        $project = $this->ownedProject();
        $member = $this->memberOf($project);

        $this->actingAs($member)
            ->postJson('/projects/invite', ['email' => 'friend@example.org', 'project' => $project->id])
            ->assertForbidden();
    }

    /** @test */
    public function an_admin_can_invite_to_any_project()
    {
        $project = $this->ownedProject();
        $admin = $this->researcher();
        $admin->roles()->attach(Role::firstOrCreate(['name' => 'admin'], ['description' => 'admin']));

        $this->actingAs($admin)
            ->postJson('/projects/invite', ['email' => 'new.person@example.org', 'project' => $project->id])
            ->assertOk();
    }

    /** @test */
    public function an_invite_to_a_missing_project_is_a_validation_error()
    {
        $this->actingAs($this->user)
            ->postJson('/projects/invite', ['email' => 'new.person@example.org', 'project' => 999999])
            ->assertStatus(422);
    }

    /** @test */
    public function an_invite_needs_a_valid_email()
    {
        $this->actingAs($this->user)
            ->postJson('/projects/invite', ['email' => 'not-an-email', 'project' => $this->ownedProject()->id])
            ->assertStatus(422);
    }

    /** @test */
    public function the_owner_cannot_invite_themselves()
    {
        $project = $this->ownedProject();

        $this->actingAs($this->user)
            ->postJson('/projects/invite', ['email' => $this->user->email, 'project' => $project->id])
            ->assertStatus(422);
    }

    /** @test */
    public function the_invite_response_carries_no_tokens()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/projects/invite', ['email' => 'new.person@example.org', 'project' => $this->ownedProject()->id]);

        $this->assertSame(['email', 'id', 'pending'], collect($response->json('user'))->keys()->sort()->values()->all());
    }

    /** @test */
    public function the_project_page_lists_members_without_tokens()
    {
        $project = $this->ownedProject();
        $member = $this->memberOf($project);
        $member->forceFill(['password_token' => 'secret-set-password-token'])->save();

        $this->actingAs($this->user)
            ->get("/projects/{$project->id}")
            ->assertOk()
            ->assertSee($member->email)
            ->assertDontSee('secret-set-password-token');
    }

    /** @test */
    public function the_mail_text_cannot_be_chosen_by_the_request()
    {
        $this->actingAs($this->user)->postJson('/projects/invite', [
            'email' => 'new.person@example.org',
            'project' => $this->ownedProject()->id,
            'emailtext' => '<a href="https://evil.example">Click</a>',
        ]);

        Mail::assertSent(VerificationEmail::class, fn ($mail) => ! str_contains($mail->render(), 'evil.example'));
    }

    /** @test */
    public function inviting_an_unverified_participant_keeps_their_role()
    {
        $userRole = Role::firstOrCreate(['name' => 'user'], ['description' => 'user']);
        $participant = User::factory()->create(['email_verified_at' => null]);
        $participant->roles()->sync([$userRole->id]);

        $this->actingAs($this->user)
            ->postJson('/projects/invite', ['email' => $participant->email, 'project' => $this->ownedProject()->id])
            ->assertOk();

        $this->assertTrue($participant->roles()->whereKey($userRole->id)->exists());
    }

    /** @test */
    public function the_owner_can_remove_a_member()
    {
        $project = $this->ownedProject();
        $member = $this->memberOf($project);

        $this->actingAs($this->user)
            ->postJson("/projects/invite/{$member->id}", ['email' => $member->email, 'project' => $project->id])
            ->assertOk();

        $this->assertFalse($project->invited()->whereKey($member->id)->exists());
    }

    /** @test */
    public function a_member_cannot_remove_another_member()
    {
        $project = $this->ownedProject();
        $member = $this->memberOf($project);
        $other = $this->memberOf($project);

        $this->actingAs($member)
            ->postJson("/projects/invite/{$other->id}", ['email' => $other->email, 'project' => $project->id])
            ->assertForbidden();

        $this->assertTrue($project->invited()->whereKey($other->id)->exists());
    }

    /** @test */
    public function an_invited_mart_project_is_marked_mart_in_the_members_project_list()
    {
        $project = Project::factory()->create(['created_by' => $this->user->id, 'inputs' => '[{"type":"mart"}]']);
        $member = $this->memberOf($project);

        $this->actingAs($member)->get('/projects')
            ->assertViewHas('projects', fn ($projects) => $projects->firstWhere('id', $project->id)['is_mart_project'] === true);
    }

    /** @test */
    public function the_owners_project_list_shows_who_is_invited()
    {
        $project = $this->ownedProject();
        $member = $this->memberOf($project);

        $this->actingAs($this->user)->get('/projects')
            ->assertViewHas('projects', fn ($projects) => $projects->firstWhere('id', $project->id)['members']
                === [['id' => $member->id, 'email' => $member->email, 'pending' => false]]);
    }

    /** @test */
    public function the_project_list_query_count_does_not_grow_with_projects()
    {
        $this->projectWithCases($this->user, '[]');
        $this->projectWithCases($this->user, '[{"type":"mart"}]');
        $this->user->invites()->attach($this->projectWithCases($this->researcher(), '[]')->id);
        $few = $this->queriesForProjectList();

        foreach (['[]', '[{"type":"mart"}]', '[]'] as $inputs) {
            $this->projectWithCases($this->user, $inputs);
            $this->user->invites()->attach($this->projectWithCases($this->researcher(), $inputs)->id);
        }

        $this->assertSame($few, $this->queriesForProjectList());
    }

    private function projectWithCases(User $owner, string $inputs): Project
    {
        $project = Project::factory()->create(['created_by' => $owner->id, 'inputs' => $inputs]);
        foreach (range(1, 2) as $i) {
            $case = $project->cases()->create(['name' => "case{$project->id}-{$i}", 'duration' => 'value:1', 'user_id' => $this->user->id]);
            \App\Entry::factory()->create(['case_id' => $case->id]);
        }

        return $project;
    }

    private function queriesForProjectList(): int
    {
        $this->actingAs($this->user)->get('/projects'); // warm up session and auth queries
        \DB::connection('mysql')->flushQueryLog();
        \DB::connection('mart')->flushQueryLog();
        \DB::connection('mysql')->enableQueryLog();
        \DB::connection('mart')->enableQueryLog();

        $this->actingAs($this->user)->get('/projects')->assertOk();

        return count(\DB::connection('mysql')->getQueryLog()) + count(\DB::connection('mart')->getQueryLog());
    }

    private function ownedProject(): Project
    {
        return Project::factory()->create(['created_by' => $this->user->id, 'inputs' => '[]']);
    }

    private function researcher(): User
    {
        return User::factory()->researcher()->create(['email_verified_at' => now()]);
    }

    private function memberOf(Project $project): User
    {
        $member = $this->researcher();
        $member->invites()->attach($project->id);

        return $member;
    }
}
