<?php

namespace Tests\Feature;

use App\Cases;
use App\Mart\MartProject;
use App\Project;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Tests\TestCase;

/**
 * The project page of a MART project: the project password next to the
 * project ID, each participant's first login and planned end in the case
 * list, and the MART logo in the navbar. MeTag projects stay as they were.
 */
class MartProjectOverviewTest extends TestCase
{
    private const PASSWORD = 'Spring-Study';

    private const MART_LOGO = 'images/mart.svg';

    protected function connectionsToTransact()
    {
        return ['mysql', 'mart'];
    }

    private function makeProjectMart(array $projectOptions = []): void
    {
        $this->project->update(['inputs' => json_encode([[
            'type' => 'mart',
            'name' => 'MART Configuration',
            'answers' => [],
            'projectOptions' => ['projectPassword' => self::PASSWORD] + $projectOptions,
        ]])]);
        MartProject::firstOrCreate(['main_project_id' => $this->project->id]);
    }

    private function participant(array $attributes = []): Cases
    {
        return Cases::factory()->create($attributes + [
            'project_id' => $this->project->id,
            'user_id' => User::factory()->create()->id,
            'name' => 'P1A2B3C',
            'duration' => 'startDay:01.01.2025|',
        ]);
    }

    private function listedCase(string $name = 'P1A2B3C'): array
    {
        $rows = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/cases")
            ->assertOk()
            ->json('data');

        return collect($rows)->firstWhere('name', $name);
    }

    /** @test */
    public function a_mart_project_page_sends_the_project_password()
    {
        $this->makeProjectMart();

        $this->actingAs($this->user)->get("/projects/{$this->project->id}")
            ->assertViewHas('projectPassword', self::PASSWORD);
    }

    /** @test */
    public function a_metag_project_page_sends_no_project_password()
    {
        $response = $this->actingAs($this->user)->get("/projects/{$this->project->id}");

        $this->assertNull($response->viewData('projectPassword'));
    }

    /** @test */
    public function someone_without_access_gets_no_project_password()
    {
        $this->makeProjectMart();
        $outsider = User::factory()->researcher()->create(['email_verified_at' => now()]);

        $this->actingAs($outsider)->get("/projects/{$this->project->id}")
            ->assertForbidden()
            ->assertDontSee(self::PASSWORD);
    }

    /** @test */
    public function the_case_list_does_not_send_the_project_password()
    {
        $this->makeProjectMart();
        $this->participant();

        $this->actingAs($this->user)->getJson("/projects/{$this->project->id}/cases")
            ->assertOk()
            ->assertDontSee(self::PASSWORD);
    }

    /** @test */
    public function the_case_list_sends_when_a_participant_first_logged_in()
    {
        $this->makeProjectMart();
        $loginAt = now()->subDays(2)->startOfMinute();
        $this->participant(['first_login_at' => $loginAt]);

        $this->assertSame(
            $loginAt->copy()->utc()->format('Y-m-d\TH:i'),
            substr($this->listedCase()['first_login_at'], 0, 16)
        );
    }

    /** @test */
    public function the_case_list_sends_no_first_login_for_a_participant_who_has_not_logged_in()
    {
        $this->makeProjectMart();
        $this->participant();

        $this->assertNull($this->listedCase()['first_login_at']);
    }

    /** @test */
    public function the_case_list_sorts_by_first_login()
    {
        $this->makeProjectMart();
        $this->participant(['name' => 'PLATE1', 'first_login_at' => now()->subDay()]);
        $this->participant(['name' => 'PEARLY', 'first_login_at' => now()->subDays(5)]);

        $names = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/cases?sort_by=first_login_at&sort_order=asc")
            ->json('data.*.name');

        $this->assertSame(['PEARLY', 'PLATE1'], array_values(array_intersect($names, ['PEARLY', 'PLATE1'])));
    }

    /** @test */
    public function the_case_list_sends_the_planned_end_of_a_mart_participant()
    {
        $this->makeProjectMart(['endDateAndTime' => ['date' => '2027-03-31', 'time' => '18:00']]);
        $this->participant();

        $this->assertSame('2027-03-31 18:00', $this->listedCase()['planned_end']);
    }

    /** @test */
    public function the_case_list_has_no_planned_end_for_a_metag_case()
    {
        $this->assertArrayNotHasKey('planned_end', $this->listedCase($this->case->name));
    }

    /** @test */
    public function the_navbar_shows_the_mart_logo_on_a_mart_project_page()
    {
        $this->makeProjectMart();

        $this->actingAs($this->user)->get("/projects/{$this->project->id}")
            ->assertSee(self::MART_LOGO, false)
            ->assertSee('MART Logo');
    }

    /** @test */
    public function the_navbar_shows_the_metag_logo_on_a_metag_project_page()
    {
        $this->actingAs($this->user)->get("/projects/{$this->project->id}")
            ->assertSee('MeSort Logo')
            ->assertDontSee(self::MART_LOGO, false);
    }

    /** @test */
    public function the_navbar_keeps_the_metag_logo_on_a_metag_project_page_after_the_mart_login()
    {
        $this->actingAs($this->user)->withCookie('mart_login', '1')->get("/projects/{$this->project->id}")
            ->assertSee('MeSort Logo')
            ->assertDontSee(self::MART_LOGO, false);
    }

    /** @test */
    public function the_navbar_shows_the_mart_logo_after_the_mart_login()
    {
        $this->actingAs($this->user)->withCookie('mart_login', '1')->get('/projects')
            ->assertSee(self::MART_LOGO, false);
    }

    /** @test */
    public function the_navbar_shows_the_metag_logo_after_the_normal_login()
    {
        $this->actingAs($this->user)->get('/projects')
            ->assertSee('MeSort Logo')
            ->assertDontSee(self::MART_LOGO, false);
    }

    /** @test */
    public function a_page_about_a_project_id_resolves_that_project()
    {
        $this->assertTrue($this->project->is(Project::forRequest($this->requestWith('project', (string) $this->project->id))));
    }

    /** @test */
    public function a_page_about_a_case_resolves_the_cases_project()
    {
        $this->assertTrue($this->project->is(Project::forRequest($this->requestWith('case', $this->case))));
    }

    /** @test */
    public function a_page_about_a_case_id_resolves_the_cases_project()
    {
        $this->assertTrue($this->project->is(Project::forRequest($this->requestWith('case', (string) $this->case->id))));
    }

    /** @test */
    public function a_page_about_no_project_resolves_none()
    {
        $this->assertNull(Project::forRequest(Request::create('/projects')));
    }

    private function requestWith(string $parameter, $value): Request
    {
        $uri = "/x/{{$parameter}}";
        $request = Request::create('/x/1');
        $route = new Route('GET', $uri, fn () => null);
        $route->bind($request);
        $route->setParameter($parameter, $value);
        $request->setRouteResolver(fn () => $route);

        return $request;
    }
}
