<?php

namespace Tests\Feature;

use App\Cases;
use App\Enums\CaseStatus;
use Tests\TestCase;

/**
 * Case status is derived from the `duration` string rather than a column, so
 * these pin the three MART states against the two key spellings that string
 * uses in practice.
 *
 * The pending cases are the regression guard: Cases::firstDay() coalesced its
 * `firstDay:` lookup to a `startDay:` fallback with `??`, but
 * Helper::get_string_between() returns an empty string when the key is absent
 * and never null, so the fallback was unreachable. Every case written with
 * `startDay:` reported no first day, and getStatus() could not call it pending.
 *
 * Ported from Helge's mart-web tests.
 */
class CaseStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->project->update(['inputs' => json_encode([['type' => 'mart']])]);
    }

    private function caseWithDuration(string $duration): Cases
    {
        return Cases::factory()->create([
            'project_id' => $this->project->id,
            'user_id' => $this->user->id,
            'duration' => $duration,
        ]);
    }

    /** @test */
    public function a_case_whose_last_day_has_passed_is_completed()
    {
        $case = $this->caseWithDuration(
            'startDay:' . now()->subDays(60)->format('d.m.Y') . '|lastDay:' . now()->subDays(30)->format('d.m.Y')
        );

        $this->assertSame(CaseStatus::COMPLETED, $case->getStatus());
    }

    /** @test */
    public function a_case_starting_in_the_future_is_pending_with_start_day()
    {
        $case = $this->caseWithDuration(
            'startDay:' . now()->addDays(30)->format('d.m.Y') . '|lastDay:' . now()->addDays(90)->format('d.m.Y')
        );

        $this->assertSame(CaseStatus::PENDING, $case->getStatus());
    }

    /** @test */
    public function a_case_starting_in_the_future_is_pending_with_first_day()
    {
        $case = $this->caseWithDuration(
            'firstDay:' . now()->addDays(30)->format('d.m.Y') . '|lastDay:' . now()->addDays(90)->format('d.m.Y')
        );

        $this->assertSame(CaseStatus::PENDING, $case->getStatus());
    }

    /** @test */
    public function a_case_inside_its_window_is_active()
    {
        $case = $this->caseWithDuration(
            'startDay:' . now()->subDays(10)->format('d.m.Y') . '|lastDay:' . now()->addDays(10)->format('d.m.Y')
        );

        $this->assertSame(CaseStatus::ACTIVE, $case->getStatus());
    }

    /** @test */
    public function first_day_falls_back_to_the_start_day_spelling()
    {
        $case = $this->caseWithDuration('startDay:01.03.2026|lastDay:01.04.2026');

        $this->assertSame('01.03.2026', $case->firstDay());
    }

    /**
     * A MART case gets no last day, so the first login is what starts it.
     */
    private function martCase(bool $loggedIn): Cases
    {
        $case = $this->caseWithDuration('startDay:' . now()->format('d.m.Y') . '|');
        $case->first_login_at = $loggedIn ? now() : null;
        $case->save();

        return $case;
    }

    /** @test */
    public function a_mart_case_before_the_first_login_is_pending()
    {
        $this->assertSame(CaseStatus::PENDING, $this->martCase(false)->getStatus());
    }

    /** @test */
    public function a_mart_case_after_the_first_login_is_active()
    {
        $this->assertSame(CaseStatus::ACTIVE, $this->martCase(true)->getStatus());
    }

    /** @test */
    public function an_active_mart_case_can_be_opened()
    {
        $this->assertTrue($this->martCase(true)->isAccessible());
    }

    /** @test */
    public function a_pending_mart_case_cannot_be_opened()
    {
        $this->assertFalse($this->martCase(false)->isAccessible());
    }

    /** @test */
    public function a_metag_case_without_a_last_day_stays_pending()
    {
        $this->project->update(['inputs' => '[]']);
        $case = $this->caseWithDuration('startDay:' . now()->format('d.m.Y') . '|');
        $case->first_login_at = now();
        $case->save();

        $this->assertSame(CaseStatus::PENDING, $case->fresh()->getStatus());
    }

    /** @test */
    public function the_case_list_shows_a_started_mart_case_as_active()
    {
        Cases::whereKey($this->case->id)->delete();
        $this->martCase(true);

        $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/cases")
            ->assertOk()
            ->assertJsonPath('data.0.status', 'active');
    }

    /** @test */
    public function the_case_list_lets_a_started_mart_case_be_opened()
    {
        Cases::whereKey($this->case->id)->delete();
        $this->martCase(true);

        $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/cases")
            ->assertJsonPath('data.0.consultable', true);
    }

    /** @test */
    public function the_active_filter_finds_started_mart_cases()
    {
        Cases::whereKey($this->case->id)->delete();
        $started = $this->martCase(true);
        $this->martCase(false);

        $ids = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/cases?status=active")
            ->json('data.*.id');

        $this->assertSame([$started->id], $ids);
    }

    /** @test */
    public function the_pending_filter_finds_mart_cases_without_a_login()
    {
        Cases::whereKey($this->case->id)->delete();
        $this->martCase(true);
        $waiting = $this->martCase(false);

        $ids = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/cases?status=pending")
            ->json('data.*.id');

        $this->assertSame([$waiting->id], $ids);
    }

    /** @test */
    public function mart_cases_are_never_backend_cases()
    {
        $case = $this->caseWithDuration('value:0|startDay:01.03.2026|lastDay:01.04.2026');

        $this->assertFalse($case->isBackend());
    }
}
