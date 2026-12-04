<?php

namespace App\Http\Controllers;

use App\Cases;
use App\Helpers\Helper;
use App\Mail\VerificationEmail;
use App\Project;
use App\Role;
use App\Setting;
use App\User;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

/**
 * MART Authentication Controller
 *
 * Handles 3-screen authentication flow for MART mobile apps:
 * - Screen 1: Email Check (+ optional password setup request)
 * - Screen 2: Password Check (returns tokens)
 * - Screen 3: Project Access Check (auto-creates case)
 *
 * Flow validation uses cache to ensure screens are completed in order.
 */
class MartAuthController extends Controller
{
    /**
     * How long Screen 1's email check stays valid for the next screen. Long
     * enough for a participant to look up a password or set one up.
     */
    private const EMAIL_CHECK_MINUTES = 10;

    /**
     * Screen 1: Check if email exists
     *
     * First step of the 3-screen auth flow. Checks if the email is registered.
     * Stores result in cache for 10 minutes (required by Screen 2).
     *
     * @unauthenticated
     *
     * @return JsonResponse
     *
     * @throws \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException
     */
    public function checkEmail(\App\Http\Requests\MartEmailCheckRequest $request)
    {
        // Validation happens automatically via MartEmailCheckRequest
        $email = strtolower(trim($request->email));

        // Add random delay to prevent timing attacks
        usleep(random_int(50000, 150000)); // 50-150ms

        // Look up the user including soft-deleted rows so admin-deleted users
        // are reported as "doesn't exist" (and can re-register cleanly).
        $user = User::withTrashed()->where('email', $email)->first();
        $exists = $user && ! $user->trashed();
        $verified = $exists && (bool) $user->email_verified_at;

        // Store in cache for the next screen (Screen 1b or 2)
        $cacheKey = 'email_check:'.md5($email.$request->ip());
        Cache::put($cacheKey, [
            'email' => $email,
            'checked_at' => now(),
        ], now()->addMinutes(self::EMAIL_CHECK_MINUTES));

        // Return response matching frontend TypeScript type
        return response()->json([
            'email' => $email,
            'emailExists' => $exists,
            'emailVerified' => $verified,
        ], 200);
    }

    /**
     * Screen 1b: Send password setup email
     *
     * For new users after check-email returns emailExists: false.
     * Requires an email check within the last 10 minutes.
     *
     * @unauthenticated
     *
     * @return JsonResponse
     *
     * @throws \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException
     */
    public function sendPasswordSetup(Request $request)
    {
        // 1. Validate input
        $request->validate([
            'email' => 'required|email|max:255',
        ]);

        $email = strtolower(trim($request->email));

        // 2. Check if email was checked recently (within 10 minutes)
        $cacheKey = 'email_check:'.md5($email.$request->ip());
        $emailCheck = Cache::get($cacheKey);

        if (! $emailCheck) {
            return response()->json([
                'error' => 'Flow validation failed',
                'message' => 'Please check your email first',
                'step' => 'email_check_required',
            ], 403);
        }

        // 3. Look up user including soft-deleted rows so admin-deleted users
        //    can re-register without colliding with the UNIQUE email index.
        //    Block only ACTIVE (non-trashed) verified users from re-registering.
        //    Trashed users stay trashed here; the actual restore() happens in
        //    Auth\VerificationController::newpassword once the user proves email
        //    ownership by clicking the link and submitting the password form.
        $user = User::withTrashed()->where('email', $email)->first();
        if ($user && ! $user->trashed() && $user->email_verified_at) {
            return response()->json([
                'error' => 'Email already registered',
                'message' => 'This email is already registered and verified. Please login.',
            ], 400);
        }

        // 4. Create user if doesn't exist OR regenerate token if exists but not verified
        if (! $user) {
            $user = new User;
            $user->email = $email;
            $user->password = Crypt::encryptString(Helper::random_str(30));
            $user->save();

            // Assign user role
            $role = Role::where('name', '=', 'user')->first();
            $user->roles()->sync($role);

            $userStatus = 'new';
        } else {
            $userStatus = 'existing_unverified';
        }

        // 5. Generate new password token
        $user->password_token = Crypt::encryptString(Helper::random_str(30));
        $user->save();

        // 6. Send verification email
        try {
            Mail::to($user->email)->send(
                new VerificationEmail($user, config('utilities.martEmailText'), 'MART')
            );
        } catch (Exception $e) {
            \Log::error('Failed to send password setup email', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to send email',
                'message' => 'Unable to send password setup email. Please try again later.',
            ], 500);
        }

        // 7. Return success response
        return response()->json([
            'success' => true,
            'message' => 'Password setup email sent successfully. Please check your inbox.',
        ], 200);
    }

    /**
     * Screen 2: Check password
     *
     * Validates email was checked in Screen 1 (within 10 minutes).
     * Returns bearerToken (30-day) and refreshToken (7-day).
     *
     * @unauthenticated
     *
     * @return JsonResponse
     *
     * @throws \Illuminate\Auth\AuthenticationException
     * @throws \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException
     */
    public function checkPassword(Request $request)
    {
        // 1. Validate input
        $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string',
        ]);

        $email = strtolower(trim($request->email));

        // 2. Check if email was checked recently (within 10 minutes)
        $emailCheckKey = 'email_check:'.md5($email.$request->ip());
        $emailCheck = Cache::get($emailCheckKey);

        if (! $emailCheck) {
            return response()->json([
                'error' => 'Flow validation failed',
                'message' => 'Please check your email first',
                'step' => 'email_check_required',
            ], 403);
        }

        // 3. Attempt authentication
        $credentials = [
            'email' => $email,
            'password' => $request->password,
        ];

        if (! auth()->attempt($credentials)) {
            // Track failed login attempts
            if ($user = User::where('email', $email)->first()) {
                $user->increment('failed_login_attempts');

                $maxAttempts = Setting::get('mart_max_login_attempts', config('auth.max_login_attempts', 10));
                if ($user->failed_login_attempts >= $maxAttempts) {
                    $lockoutDuration = Setting::get('mart_lockout_duration', config('auth.lockout_duration', 30));
                    $user->lockout_until = now()->addMinutes($lockoutDuration);
                    $user->save();
                }
            }

            return response()->json([
                'error' => 'Authentication failed',
                'message' => 'Invalid email or password',
            ], 401);
        }

        // 4. Authentication successful - get user
        $user = auth()->user();

        // Reset failed login attempts
        $user->forceFill([
            'failed_login_attempts' => 0,
            'lockout_until' => null,
        ])->save();

        // 5. Generate access token (bearer token)
        $accessToken = Helper::random_str(60, '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ');
        $user->forceFill([
            'api_token' => hash('sha256', $accessToken),
            'token_expires_at' => now()->addDays(config('auth.token_expiration_days', 30)),
        ])->save();

        // 6. Generate refresh token
        $refreshToken = Helper::random_str(60, '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ');
        $user->forceFill([
            'refresh_token' => hash('sha256', $refreshToken),
            'refresh_token_expires_at' => now()->addDays(7), // 7 days for refresh token
        ])->save();

        // 7. Store password check in cache for 5 minutes (used by Screen 3)
        $passwordCheckKey = 'password_check:'.md5($email.$request->ip());
        Cache::put($passwordCheckKey, [
            'email' => $email,
            'user_id' => $user->id,
            'authenticated_at' => now(),
        ], now()->addMinutes(5));

        // 8. Return tokens matching frontend TypeScript type
        return response()->json([
            'email' => $email,
            'bearerToken' => $accessToken,
            'refreshToken' => $refreshToken,
        ], 200);
    }

    /**
     * Screen 3: Check project access
     *
     * Validates password was checked in Screen 2 (within 5 minutes), then the
     * project ID and the project password the researcher set. A wrong
     * password, an unknown ID and a project that is not MART all get the same
     * 403 (`step: project_credentials_invalid`), so nobody learns which
     * project IDs exist. The password is case-sensitive; spaces around it
     * are ignored.
     * Auto-creates a participant case and returns participantId and caseId.
     *
     * @unauthenticated
     *
     * @return JsonResponse
     *
     * @throws \Illuminate\Auth\AuthenticationException
     * @throws \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException
     */
    public function checkAccess(Request $request)
    {
        // 1. Validate input
        $request->validate([
            'email' => 'required|email|max:255',
            'projectId' => 'required|integer',
            'projectPassword' => 'required|string|max:255',
        ]);

        $email = strtolower(trim($request->email));
        $projectId = (int) $request->projectId;

        // 2. Check if password was checked recently (within 5 minutes)
        $passwordCheckKey = 'password_check:'.md5($email.$request->ip());
        $passwordCheck = Cache::get($passwordCheckKey);

        if (! $passwordCheck) {
            return response()->json([
                'error' => 'Flow validation failed',
                'message' => 'Please login first',
                'step' => 'password_check_required',
            ], 403);
        }

        // 3. Get user
        $user = User::where('email', $email)->first();
        if (! $user) {
            return response()->json([
                'error' => 'User not found',
                'message' => 'User does not exist',
            ], 404);
        }

        // 4. The project must be a MART project whose password matches
        $project = Project::find($projectId);
        $expected = $project?->isMartProject() ? $project->martProjectPassword() : null;
        if ($expected === null || ! hash_equals($expected, trim((string) $request->projectPassword))) {
            return response()->json([
                'error' => 'Invalid project credentials',
                'message' => 'Project ID or project password is wrong',
                'step' => 'project_credentials_invalid',
            ], 403);
        }

        // 5. Check if user has a case in this project
        $case = Cases::where('user_id', $user->id)
            ->where('project_id', $projectId)
            ->first();

        // 6. Auto-create case if doesn't exist
        if (! $case) {
            $case = Cases::create([
                'name' => 'P'.strtoupper(substr(md5(uniqid()), 0, 6)), // Short participant ID (e.g., P1A2B3C)
                'user_id' => $user->id,
                'project_id' => $projectId,
                'duration' => 'startDay:'.now()->format('d.m.Y').'|',
                'created_at' => now(),
            ]);

        }

        // 7. Set first_login_at and calculate dynamic dates if not already set
        if (! $case->first_login_at) {
            $case->first_login_at = now();
            $case->save();

            // Calculate dynamic start/end dates for questionnaires with "start on login"
            \App\Mart\MartCaseSchedule::calculateForCase($case);
        }

        // 8. Return success response with participant info
        return response()->json([
            'projectId' => $projectId,
            'participantIsAllowed' => true,
            'participantId' => $case->name,
            'caseId' => $case->id,
        ], 200);
    }

    /**
     * Refresh access token
     *
     * Token rotation: send refreshToken in request body (not as header).
     * Returns new bearerToken and refreshToken, invalidating the old ones.
     *
     * @unauthenticated
     *
     * @return JsonResponse
     *
     * @throws \Illuminate\Auth\AuthenticationException
     * @throws \Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException
     */
    public function refreshToken(Request $request)
    {
        // 1. Validate input
        $request->validate([
            'refreshToken' => 'required|string',
        ]);

        $refreshToken = $request->refreshToken;
        $hashedRefreshToken = hash('sha256', $refreshToken);

        // 2. Find user with this refresh token
        $user = User::where('refresh_token', $hashedRefreshToken)->first();

        if (! $user) {
            return response()->json([
                'error' => 'Invalid refresh token',
                'message' => 'Refresh token not found or already used',
            ], 401);
        }

        // 3. Check if refresh token is expired
        if ($user->refresh_token_expires_at && $user->refresh_token_expires_at < now()) {
            // Clear expired token
            $user->forceFill([
                'refresh_token' => null,
                'refresh_token_expires_at' => null,
            ])->save();

            return response()->json([
                'error' => 'Refresh token expired',
                'message' => 'Please login again',
            ], 401);
        }

        // 4. Generate new access token
        $newAccessToken = Helper::random_str(60, '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ');
        $user->forceFill([
            'api_token' => hash('sha256', $newAccessToken),
            'token_expires_at' => now()->addDays(config('auth.token_expiration_days', 30)),
        ])->save();

        // 5. Generate new refresh token (token rotation)
        $newRefreshToken = Helper::random_str(60, '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ');
        $user->forceFill([
            'refresh_token' => hash('sha256', $newRefreshToken),
            'refresh_token_expires_at' => now()->addDays(7),
        ])->save();

        // 6. Return new tokens
        return response()->json([
            'bearerToken' => $newAccessToken,
            'refreshToken' => $newRefreshToken,
        ], 200);
    }
}
