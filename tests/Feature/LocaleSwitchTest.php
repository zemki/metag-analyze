<?php

namespace Tests\Feature;

use App\Role;
use App\User;
use Tests\TestCase;

/**
 * The researcher interface comes in the languages listed in
 * config('app.locales'). A user's choice is saved on the account; before
 * login the browser language decides.
 */
class LocaleSwitchTest extends TestCase
{
    public function test_a_user_can_switch_to_german(): void
    {
        $this->actingAs($this->user)->post('/locale', ['locale' => 'de']);

        $this->assertSame('de', $this->user->fresh()->locale);
    }

    public function test_switching_sends_the_user_back(): void
    {
        $this->actingAs($this->user)
            ->from('/projects')
            ->post('/locale', ['locale' => 'de'])
            ->assertRedirect('/projects');
    }

    public function test_switching_never_sends_the_user_to_another_site(): void
    {
        $this->actingAs($this->user)
            ->from('https://evil.example/phish')
            ->post('/locale', ['locale' => 'de'])
            ->assertRedirect(url('/'));
    }

    public function test_an_unknown_locale_is_refused(): void
    {
        $this->actingAs($this->user)->postJson('/locale', ['locale' => 'fr'])->assertStatus(422);
    }

    public function test_a_guest_cannot_switch(): void
    {
        $this->postJson('/locale', ['locale' => 'de'])->assertUnauthorized();
    }

    public function test_pages_use_the_saved_locale(): void
    {
        $this->user->forceFill(['locale' => 'de'])->save();

        $this->actingAs($this->user)->get('/projects')->assertSee('<html lang="de">', false);
    }

    public function test_the_saved_locale_wins_over_the_browser_language(): void
    {
        $this->user->forceFill(['locale' => 'en'])->save();

        $this->actingAs($this->user)
            ->withHeader('Accept-Language', 'de-DE,de;q=0.9')
            ->get('/projects')
            ->assertSee('<html lang="en">', false);
    }

    public function test_a_guest_gets_the_browser_language(): void
    {
        $this->withHeader('Accept-Language', 'de-DE,de;q=0.9,en;q=0.8')
            ->get('/login')
            ->assertSee('<html lang="de">', false);
    }

    public function test_a_browser_language_that_is_not_offered_falls_back_to_english(): void
    {
        $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9')
            ->get('/login')
            ->assertSee('<html lang="en">', false);
    }

    public function test_the_admin_panel_uses_the_saved_locale(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin'], ['description' => 'Admin']);
        $admin = User::factory()->create(['locale' => 'de']);
        $admin->roles()->sync([$role->id]);

        $this->actingAs($admin)->get('/admin')->assertSee('lang="de"', false);
    }

    public function test_the_navbar_offers_the_switch(): void
    {
        $this->actingAs($this->user)->get('/projects')->assertSee('action="'.url('/locale').'"', false);
    }
}
