<?php

namespace Tests\Feature\Api;

use App\Cases;
use App\Project;
use App\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Test MART 3-Screen Authentication Flow
 *
 * Tests the complete flow:
 * - Screen 1: Email check (+ optional password setup)
 * - Screen 2: Password check (returns tokens)
 * - Screen 3: Project access check (auto-creates case)
 *
 * Also tests flow validation (must complete screens in order)
 */
class MartAuthFlowTest extends TestCase
{

    protected $martProject;
    protected $nonMartProject;
    protected $projectOwner;
    protected $testUser;
    protected $testPassword = 'test-password-123';

    protected $projectPassword = 'study-password';

    protected function setUp(): void
    {
        parent::setUp();

        // Clear rate limiting cache before each test
        Cache::flush();

        // Disable throttle middleware for tests to avoid rate limiting conflicts
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        // Create project owner
        $this->projectOwner = User::factory()->create();

        // Create MART project
        $this->martProject = Project::factory()->create([
            'name' => 'Test MART Project',
            'created_by' => $this->projectOwner->id,
            'inputs' => json_encode([
                ['type' => 'mart', 'name' => 'MART Configuration', 'projectOptions' => ['projectPassword' => $this->projectPassword]],
            ]),
        ]);

        // Create non-MART project
        $this->nonMartProject = Project::factory()->create([
            'name' => 'Regular Project',
            'created_by' => $this->projectOwner->id,
            'inputs' => json_encode([
                ['type' => 'text', 'name' => 'Some Input'],
            ]),
        ]);

        // Create test user with verified email
        $this->testUser = User::factory()->create([
            'email' => 'testuser@example.com',
            'password' => bcrypt($this->testPassword),
            'email_verified_at' => now(),
        ]);
    }

    /**
     * ====================
     * SCREEN 1: EMAIL CHECK TESTS
     * ====================
     */

    /** @test */
    public function it_checks_existing_email_in_screen_1()
    {
        $response = $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'email' => 'testuser@example.com',
                'emailExists' => true,
            ]);

        // Verify cache was set
        $cacheKey = 'email_check:'.md5('testuser@example.com'.'127.0.0.1');
        $this->assertTrue(Cache::has($cacheKey));
    }

    /** @test */
    public function it_checks_non_existing_email_in_screen_1()
    {
        $response = $this->postJson('/api/mart/check-email', [
            'email' => 'newuser@example.com',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'email' => 'newuser@example.com',
                'emailExists' => false,
            ]);
    }

    /** @test */
    public function it_validates_email_format_in_screen_1()
    {
        $response = $this->postJson('/api/mart/check-email', [
            'email' => 'invalid-email',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    /** @test */
    public function it_sends_password_setup_email_for_new_user()
    {
        Mail::fake();

        // First, check email
        $this->postJson('/api/mart/check-email', [
            'email' => 'newuser@example.com',
        ]);

        // Then send password setup
        $response = $this->postJson('/api/mart/send-password-setup', [
            'email' => 'newuser@example.com',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        // Verify user was created
        $this->assertDatabaseHas('users', [
            'email' => 'newuser@example.com',
        ]);

        // Verify email was sent
        Mail::assertSent(\App\Mail\VerificationEmail::class);
    }

    /** @test */
    public function it_rejects_password_setup_without_email_check()
    {
        $response = $this->postJson('/api/mart/send-password-setup', [
            'email' => 'newuser@example.com',
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'error' => 'Flow validation failed',
                'step' => 'email_check_required',
            ]);
    }

    /** @test */
    public function it_rejects_password_setup_for_verified_user()
    {
        // Check email first
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        // Try to send password setup for verified user
        $response = $this->postJson('/api/mart/send-password-setup', [
            'email' => 'testuser@example.com',
        ]);

        $response->assertStatus(400)
            ->assertJson([
                'error' => 'Email already registered',
            ]);
    }

    /**
     * ====================
     * SCREEN 2: PASSWORD CHECK TESTS
     * ====================
     */

    /** @test */
    public function it_authenticates_user_and_returns_tokens_in_screen_2()
    {
        // Screen 1: Check email
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        // Screen 2: Check password
        $response = $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'email',
                'bearerToken',
                'refreshToken',
            ])
            ->assertJson([
                'email' => 'testuser@example.com',
            ]);

        // Verify tokens were stored in database
        $user = User::where('email', 'testuser@example.com')->first();
        $this->assertNotNull($user->api_token);
        $this->assertNotNull($user->refresh_token);
        $this->assertNotNull($user->token_expires_at);
        $this->assertNotNull($user->refresh_token_expires_at);

        // Verify password check cache was set
        $cacheKey = 'password_check:'.md5('testuser@example.com'.'127.0.0.1');
        $this->assertTrue(Cache::has($cacheKey));
    }

    /** @test */
    public function it_rejects_password_check_without_email_check()
    {
        $response = $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'error' => 'Flow validation failed',
                'step' => 'email_check_required',
            ]);
    }

    /** @test */
    public function it_rejects_invalid_password_in_screen_2()
    {
        // Screen 1: Check email
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        // Screen 2: Try with wrong password
        $response = $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'error' => 'Authentication failed',
            ]);
    }

    /**
     * ====================
     * SCREEN 3: PROJECT ACCESS TESTS
     * ====================
     */

    /** @test */
    public function it_validates_project_access_and_auto_creates_case_in_screen_3()
    {
        // Complete Screen 1 and Screen 2
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        // Verify user has no case in this project yet
        $this->assertDatabaseMissing('cases', [
            'user_id' => $this->testUser->id,
            'project_id' => $this->martProject->id,
        ]);

        // Screen 3: Check project access
        $response = $this->postJson('/api/mart/check-access', [
            'email' => 'testuser@example.com',
            'projectId' => $this->martProject->id,
            'projectPassword' => $this->projectPassword,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'projectId' => $this->martProject->id,
                'participantIsAllowed' => true,
            ]);

        // Verify case was auto-created
        $this->assertDatabaseHas('cases', [
            'user_id' => $this->testUser->id,
            'project_id' => $this->martProject->id,
        ]);
    }

    /** @test */
    public function it_allows_access_when_case_already_exists()
    {
        // Create case first
        Cases::create([
            'name' => 'EXISTING_CASE',
            'user_id' => $this->testUser->id,
            'project_id' => $this->martProject->id,
            'duration' => 'startDay:'.now()->format('d.m.Y').'|',
        ]);

        // Complete Screen 1 and Screen 2
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        // Screen 3: Check project access
        $response = $this->postJson('/api/mart/check-access', [
            'email' => 'testuser@example.com',
            'projectId' => $this->martProject->id,
            'projectPassword' => $this->projectPassword,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'participantIsAllowed' => true,
            ]);

        // Verify only one case exists (no duplicate created)
        $caseCount = Cases::where('user_id', $this->testUser->id)
            ->where('project_id', $this->martProject->id)
            ->count();
        $this->assertEquals(1, $caseCount);
    }

    /** @test */
    public function it_rejects_project_access_check_without_password_check()
    {
        $response = $this->postJson('/api/mart/check-access', [
            'email' => 'testuser@example.com',
            'projectId' => $this->martProject->id,
            'projectPassword' => $this->projectPassword,
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'error' => 'Flow validation failed',
                'step' => 'password_check_required',
            ]);
    }

    /** @test */
    public function it_rejects_non_mart_project_in_screen_3()
    {
        // Complete Screen 1 and Screen 2
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        // Screen 3: Try with non-MART project
        $response = $this->postJson('/api/mart/check-access', [
            'email' => 'testuser@example.com',
            'projectId' => $this->nonMartProject->id,
            'projectPassword' => $this->projectPassword,
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'step' => 'project_credentials_invalid',
            ]);
    }

    /**
     * ====================
     * REFRESH TOKEN TESTS
     * ====================
     */

    /** @test */
    public function it_refreshes_tokens_with_valid_refresh_token()
    {
        // Complete Screen 1 and Screen 2 to get tokens
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $loginResponse = $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        $refreshToken = $loginResponse->json('refreshToken');

        // Refresh tokens
        $response = $this->postJson('/api/mart/refresh', [
            'refreshToken' => $refreshToken,
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'bearerToken',
                'refreshToken',
            ]);

        // Verify new tokens are different
        $this->assertNotEquals($refreshToken, $response->json('refreshToken'));

        // Verify old refresh token no longer works (token rotation)
        $secondRefresh = $this->postJson('/api/mart/refresh', [
            'refreshToken' => $refreshToken,
        ]);

        $secondRefresh->assertStatus(401);
    }

    /** @test */
    public function it_rejects_invalid_refresh_token()
    {
        $response = $this->postJson('/api/mart/refresh', [
            'refreshToken' => 'invalid-token-123',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'error' => 'Invalid refresh token',
            ]);
    }

    /**
     * ====================
     * COMPLETE FLOW TEST
     * ====================
     */

    /** @test */
    public function it_completes_entire_3_screen_flow_successfully()
    {
        // === SCREEN 1: Email Check ===
        $screen1 = $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $screen1->assertStatus(200)
            ->assertJson([
                'emailExists' => true,
            ]);

        // === SCREEN 2: Password Check ===
        $screen2 = $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        $screen2->assertStatus(200)
            ->assertJsonStructure([
                'email',
                'bearerToken',
                'refreshToken',
            ]);

        $bearerToken = $screen2->json('bearerToken');

        // === SCREEN 3: Project Access ===
        $screen3 = $this->postJson('/api/mart/check-access', [
            'email' => 'testuser@example.com',
            'projectId' => $this->martProject->id,
            'projectPassword' => $this->projectPassword,
        ]);

        $screen3->assertStatus(200)
            ->assertJson([
                'participantIsAllowed' => true,
            ]);

        // Verify case was auto-created
        $this->assertDatabaseHas('cases', [
            'user_id' => $this->testUser->id,
            'project_id' => $this->martProject->id,
        ]);

        // Verify user can now use the bearer token for authenticated requests
        $this->assertNotEmpty($bearerToken);
    }

    /**
     * ====================
     * CACHE EXPIRATION TESTS
     * ====================
     */

    /** @test */
    public function it_rejects_password_check_if_email_check_expired()
    {
        // Check email
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        // Clear cache to simulate expiration
        $cacheKey = 'email_check:'.md5('testuser@example.com'.'127.0.0.1');
        Cache::forget($cacheKey);

        // Try password check
        $response = $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'step' => 'email_check_required',
            ]);
    }

    /**
     * A participant may need a while between the two screens, for example to
     * look up the password, so the email check lasts 10 minutes.
     *
     * @test
     */
    public function it_accepts_password_check_up_to_10_minutes_after_email_check()
    {
        $this->postJson('/api/mart/check-email', ['email' => 'testuser@example.com']);

        $this->travel(9)->minutes();

        $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ])->assertStatus(200);
    }

    /** @test */
    public function it_rejects_password_check_more_than_10_minutes_after_email_check()
    {
        $this->postJson('/api/mart/check-email', ['email' => 'testuser@example.com']);

        $this->travel(11)->minutes();

        $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ])->assertStatus(403)->assertJson(['step' => 'email_check_required']);
    }

    /** @test */
    public function it_rejects_project_access_if_password_check_expired()
    {
        // Complete Screen 1 and Screen 2
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        // Clear password check cache to simulate expiration
        $cacheKey = 'password_check:'.md5('testuser@example.com'.'127.0.0.1');
        Cache::forget($cacheKey);

        // Try project access
        $response = $this->postJson('/api/mart/check-access', [
            'email' => 'testuser@example.com',
            'projectId' => $this->martProject->id,
            'projectPassword' => $this->projectPassword,
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'step' => 'password_check_required',
            ]);
    }

    /**
     * ====================
     * CASE CREATION DETAIL TESTS
     * ====================
     */

    /** @test */
    public function it_creates_case_with_short_participant_id_format()
    {
        // Complete auth flow
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        $response = $this->postJson('/api/mart/check-access', [
            'email' => 'testuser@example.com',
            'projectId' => $this->martProject->id,
            'projectPassword' => $this->projectPassword,
        ]);

        $response->assertStatus(200);

        // Verify participantId and caseId are returned
        $response->assertJsonStructure([
            'projectId',
            'participantIsAllowed',
            'participantId',
            'caseId',
        ]);

        $participantId = $response->json('participantId');
        $caseId = $response->json('caseId');

        // Verify participantId format is P + 6 hex chars (e.g., P1A2B3C)
        $this->assertMatchesRegularExpression('/^P[A-F0-9]{6}$/', $participantId);

        // Verify case exists with correct data
        $case = Cases::find($caseId);
        $this->assertNotNull($case);
        $this->assertEquals($participantId, $case->name);
        $this->assertEquals($this->testUser->id, $case->user_id);
        $this->assertEquals($this->martProject->id, $case->project_id);
    }

    /** @test */
    public function it_sets_first_login_at_when_case_is_created()
    {
        // Complete auth flow
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        $response = $this->postJson('/api/mart/check-access', [
            'email' => 'testuser@example.com',
            'projectId' => $this->martProject->id,
            'projectPassword' => $this->projectPassword,
        ]);

        $response->assertStatus(200);

        // Get the created case
        $caseId = $response->json('caseId');
        $case = Cases::find($caseId);

        // Verify first_login_at is set
        $this->assertNotNull($case->first_login_at);
        $this->assertInstanceOf(\Carbon\Carbon::class, $case->first_login_at);

        // Verify it's approximately now (within 5 seconds)
        $this->assertTrue(
            $case->first_login_at->diffInSeconds(now()) < 5,
            'first_login_at should be set to approximately current time'
        );
    }

    /** @test */
    public function it_does_not_update_first_login_at_on_subsequent_logins()
    {
        // Create case with existing first_login_at
        $existingLoginTime = now()->subDays(5);
        $case = Cases::create([
            'name' => 'P123456',
            'user_id' => $this->testUser->id,
            'project_id' => $this->martProject->id,
            'duration' => 'startDay:'.now()->format('d.m.Y').'|',
            'first_login_at' => $existingLoginTime,
        ]);

        // Complete auth flow
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        $response = $this->postJson('/api/mart/check-access', [
            'email' => 'testuser@example.com',
            'projectId' => $this->martProject->id,
            'projectPassword' => $this->projectPassword,
        ]);

        $response->assertStatus(200);

        // Verify first_login_at was NOT updated
        $case->refresh();
        $this->assertEquals(
            $existingLoginTime->format('Y-m-d H:i:s'),
            $case->first_login_at->format('Y-m-d H:i:s'),
            'first_login_at should not change on subsequent logins'
        );
    }

    /** @test */
    public function it_returns_existing_case_participant_id_on_subsequent_logins()
    {
        // Create case first
        $existingCase = Cases::create([
            'name' => 'PABCDEF',
            'user_id' => $this->testUser->id,
            'project_id' => $this->martProject->id,
            'duration' => 'startDay:'.now()->format('d.m.Y').'|',
            'first_login_at' => now()->subDays(5),
        ]);

        // Complete auth flow
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $this->postJson('/api/mart/check-password', [
            'email' => 'testuser@example.com',
            'password' => $this->testPassword,
        ]);

        $response = $this->postJson('/api/mart/check-access', [
            'email' => 'testuser@example.com',
            'projectId' => $this->martProject->id,
            'projectPassword' => $this->projectPassword,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'participantId' => 'PABCDEF',
                'caseId' => $existingCase->id,
            ]);
    }

    /**
     * ====================
     * SOFT-DELETE / RE-REGISTRATION TESTS
     * ====================
     */

    /** @test */
    public function it_allows_re_registration_after_admin_soft_deletes_a_user()
    {
        Mail::fake();

        // Admin soft-deletes the user
        $this->testUser->delete();
        $this->assertSoftDeleted('users', ['id' => $this->testUser->id]);

        // Re-registration: check-email then send-password-setup
        $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);

        $response = $this->postJson('/api/mart/send-password-setup', [
            'email' => 'testuser@example.com',
        ]);

        $response->assertStatus(200)->assertJson(['success' => true]);

        // The trashed user is found, and their password_token is regenerated.
        // The row stays soft-deleted at this stage; restore happens at verification.
        $this->assertSoftDeleted('users', ['id' => $this->testUser->id]);
        Mail::assertSent(\App\Mail\VerificationEmail::class);
    }

    /** @test */
    public function it_restores_the_user_when_they_set_their_new_password_after_re_invitation()
    {
        Mail::fake();

        // Soft-delete and trigger re-invitation
        $this->testUser->delete();
        $this->postJson('/api/mart/check-email', ['email' => 'testuser@example.com']);
        $this->postJson('/api/mart/send-password-setup', ['email' => 'testuser@example.com']);

        // Read the freshly generated password_token from the trashed row
        $user = User::withTrashed()->where('email', 'testuser@example.com')->first();
        $this->assertNotNull($user->password_token);

        // Simulate the user clicking the email link and submitting the password form
        $response = $this->post('/password/new', [
            'token' => $user->password_token,
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ]);

        $response->assertRedirect('/');

        // After verification: row is restored, email_verified_at is set
        $user->refresh();
        $this->assertFalse($user->trashed());
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->password_token);
    }

    /** @test */
    public function it_still_blocks_re_registration_for_active_verified_users()
    {
        // testUser in setUp is already verified and not trashed
        $this->postJson('/api/mart/check-email', ['email' => 'testuser@example.com']);

        $response = $this->postJson('/api/mart/send-password-setup', [
            'email' => 'testuser@example.com',
        ]);

        $response->assertStatus(400)
            ->assertJson(['error' => 'Email already registered']);
    }

    /** @test */
    public function it_returns_email_verified_flag_in_check_email()
    {
        // Verified active user
        $response = $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);
        $response->assertJson(['emailExists' => true, 'emailVerified' => true]);

        // Unverified user
        User::factory()->create([
            'email' => 'unverified@example.com',
            'email_verified_at' => null,
        ]);
        $response = $this->postJson('/api/mart/check-email', [
            'email' => 'unverified@example.com',
        ]);
        $response->assertJson(['emailExists' => true, 'emailVerified' => false]);

        // Brand-new email
        $response = $this->postJson('/api/mart/check-email', [
            'email' => 'nobody@example.com',
        ]);
        $response->assertJson(['emailExists' => false, 'emailVerified' => false]);

        // Soft-deleted user is reported as "doesn't exist"
        $this->testUser->delete();
        $response = $this->postJson('/api/mart/check-email', [
            'email' => 'testuser@example.com',
        ]);
        $response->assertJson(['emailExists' => false, 'emailVerified' => false]);
    }
}
