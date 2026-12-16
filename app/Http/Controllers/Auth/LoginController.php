<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */
    use AuthenticatesUsers;

    /** Cookie set while the user's last login was through /mart/login. */
    public const MART_LOGIN_COOKIE = 'mart_login';

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout', 'showMartLoginForm');
    }

    /**
     * The login page with the MART logo, at /mart/login. It leads to the same
     * interface as /login; only the project form then starts with MART selected.
     */
    public function showMartLoginForm(Request $request): View|RedirectResponse
    {
        // The main server maps only this address to the app, which lives under
        // /metag: every link has to lead there, on the host that was opened.
        $folder = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
        URL::forceRootUrl($request->getSchemeAndHttpHost() . $folder);

        if (Auth::check()) {
            $this->rememberLoginPage(true);

            return redirect('/home');
        }

        return view('auth.login', ['mart' => true]);
    }

    private function rememberLoginPage(bool $mart): void
    {
        Cookie::queue($mart
            ? Cookie::forever(self::MART_LOGIN_COOKIE, '1')
            : Cookie::forget(self::MART_LOGIN_COOKIE));
    }

    /**
     * Handle a login request to the application.
     *
     * @return RedirectResponse|Response|JsonResponse
     *
     * @throws ValidationException
     */
    public function login(Request $request)
    {
        // Validate the email, password, and altoken
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        // Optionally, verify the altoken with your server or Altcha's server here
        // This is where you would make an HTTP request to verify the altoken
        // and throw ValidationException if the token is invalid

        // Attempt to log the user in
        if (Auth::attempt($request->only('email', 'password'), $request->filled('remember'))) {
            // Authentication passed...
            $this->rememberLoginPage($request->input('tool') === 'mart');

            return redirect()->intended($this->redirectPath());
        }

        // If the login attempt was unsuccessful, throw a validation exception
        // This will redirect the user back to the login form with error messages
        throw ValidationException::withMessages([
            'email' => [trans('auth.failed')],
        ]);
    }
}
