<?php

namespace Tests\Feature;

use App\Setting;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * /mart/login is the login page with the MART logo. It leads to the same
 * interface as /login, where MART is then preselected for a new project.
 */
class MartLoginPageTest extends TestCase
{
    private function logIn(array $extra = [], string $password = 'password123'): TestResponse
    {
        return $this->from('/mart/login')
            ->post('/login', ['email' => 'test@example.com', 'password' => $password] + $extra);
    }

    public function test_the_mart_login_page_shows_the_mart_logo(): void
    {
        $this->get('/mart/login')->assertOk()->assertSee('images/mart.svg', false);
    }

    public function test_the_mart_login_page_names_mart(): void
    {
        $this->get('/mart/login')->assertSee('Sign in to MART');
    }

    public function test_the_mart_login_page_is_translated(): void
    {
        $this->withHeader('Accept-Language', 'de-DE,de;q=0.9')
            ->get('/mart/login')
            ->assertSee('Anmelden bei MART');
    }

    public function test_the_normal_login_page_stays_metag(): void
    {
        $this->get('/login')
            ->assertSee('Sign in to Metag Analyze')
            ->assertDontSee('images/mart.svg', false);
    }

    /** On the main server the app lives under /metag, and only /mart/login is mapped to it. */
    public function test_the_form_posts_to_the_folder_the_app_lives_in(): void
    {
        config(['app.url' => 'https://www.example.org/metag']);

        $this->get('https://www.example.org/mart/login')
            ->assertSee('action="https://www.example.org/metag/login"', false);
    }

    /** A login page on another host than the form would lose the session. */
    public function test_the_form_stays_on_the_host_that_was_opened(): void
    {
        config(['app.url' => 'https://www.example.org/metag']);

        $this->get('https://example.org/mart/login')
            ->assertSee('action="https://example.org/metag/login"', false);
    }

    public function test_the_page_opens_when_apache_maps_only_that_address_to_the_app(): void
    {
        $this->withServerVariables([
            'SCRIPT_FILENAME' => '/var/www/html/metag/public/index.php',
            'SCRIPT_NAME' => '/mart/login',
            'PHP_SELF' => '/mart/login',
        ])->get('/mart/login')->assertOk()->assertSee('Sign in to MART');
    }

    public function test_a_wrong_password_leads_back_to_the_mart_login_page(): void
    {
        $this->logIn(['tool' => 'mart'], 'wrong')->assertRedirect('/mart/login');
    }

    public function test_logging_in_there_is_remembered(): void
    {
        $this->logIn(['tool' => 'mart'])->assertCookie('mart_login', '1');
    }

    public function test_the_normal_login_forgets_it(): void
    {
        $this->withCookie('mart_login', '1')->logIn()->assertCookieExpired('mart_login');
    }

    public function test_someone_already_logged_in_goes_to_their_projects(): void
    {
        config(['app.url' => 'https://www.example.org/metag']);

        $this->actingAs($this->user)
            ->get('https://www.example.org/mart/login')
            ->assertRedirect('https://www.example.org/metag/home')
            ->assertCookie('mart_login', '1');
    }

    public function test_mart_is_preselected_for_a_new_project_after_the_mart_login(): void
    {
        $this->actingAs($this->user)
            ->withCookie('mart_login', '1')
            ->get('/projects/new')
            ->assertViewHas('martPreselected', true);
    }

    public function test_mart_is_not_preselected_after_the_normal_login(): void
    {
        $this->actingAs($this->user)->get('/projects/new')->assertViewHas('martPreselected', false);
    }

    public function test_mart_is_not_preselected_while_it_is_switched_off(): void
    {
        Setting::set('mart_enabled', '0', $this->user->id);

        $this->actingAs($this->user)
            ->withCookie('mart_login', '1')
            ->get('/projects/new')
            ->assertViewHas('martPreselected', false);
    }
}
