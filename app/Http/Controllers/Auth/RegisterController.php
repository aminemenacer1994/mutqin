<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Services\Analytics\SignupAnalytics;
use App\Services\Auth\TeacherBetaAccountService;
use App\Services\Organisations\AccountRegistrationService;
use App\Support\AdminEmails;
use App\Support\Analytics\Acquisition;
use App\Support\AuthRedirect;
use App\Support\BillingIntent;
use App\Support\EmailVerification;
use App\Support\Registration\RegistrationProfile;
use App\Support\TeacherBeta;
use App\Support\Theme;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use RegistersUsers {
        register as frameworkRegister;
    }

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        private readonly AccountRegistrationService $accounts
    ) {
        $this->middleware('guest');
    }

    /**
     * Where to redirect users after registration (role-aware).
     */
    protected function redirectTo(): string
    {
        return AuthRedirect::path($this->guard()->user(), justRegistered: true);
    }

    public function register(Request $request)
    {
        return $this->frameworkRegister($request);
    }

    public function showRegistrationForm(): View
    {
        BillingIntent::rememberFromRequest(request());
        Acquisition::remember(request());

        return view('auth.register');
    }

    /**
     * Get a validator for an incoming registration request.
     *
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        $data = RegistrationProfile::normalize($data);

        if (TeacherBeta::enforced()) {
            $data['account_role'] = AccountRole::Teacher->value;
        }

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'unique:users',
                Rule::unique('users', 'pending_email'),
                Rule::notIn(AdminEmails::reserved()),
            ],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            ...RegistrationProfile::rules($data),
        ], [
            'email.not_in' => 'This email address is reserved.',
            ...RegistrationProfile::messages(),
        ]);

        $validator->after(function ($validator): void {
            if (TeacherBeta::enforced() && ! TeacherBeta::hasRegistrationCapacity()) {
                $validator->errors()->add('email', __('ui.teacher_beta_full'));
            }
        });

        return $validator;
    }

    /**
     * Create a new user instance after a valid registration.
     *
     * @return User
     */
    protected function create(array $data)
    {
        $data = RegistrationProfile::normalize($data);

        if (TeacherBeta::enforced()) {
            $data['account_role'] = AccountRole::Teacher->value;
        }

        return DB::transaction(function () use ($data) {
            if (TeacherBeta::enforced() && ! TeacherBeta::hasRegistrationCapacity()) {
                throw ValidationException::withMessages([
                    'email' => __('ui.teacher_beta_full'),
                ]);
            }

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'password_set_at' => now(),
                'theme' => Theme::DEFAULT_PREFERENCE,
            ]);

            $this->accounts->apply($user, RegistrationProfile::validated($data));

            if (TeacherBeta::enforced()) {
                $user = app(TeacherBetaAccountService::class)->provisionSelfRegisteredTeacher($user->fresh());
            }

            if (! EmailVerification::required() || EmailVerification::bypassesForDemo(
                (string) $data['email'],
                isset($data['password']) && is_string($data['password']) ? $data['password'] : null,
            )) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            return $user;
        });
    }

    protected function registered(Request $request, $user)
    {
        if ($user instanceof User) {
            $user->touchLastLogin();
            AdminDashboardService::invalidateCaches();
            app(SignupAnalytics::class)->capture($user, $request, 'email');
        }

        // Match login/Google: login event id powers Welcome Back vs onboarding,
        // and just_registered must survive verification → /memorisation.
        $request->session()->put('mutqin_login_event_id', (string) Str::uuid());
        // Persist until /memorisation consumes it so a dashboard stopover does not drop the flag.
        $request->session()->put('mutqin_just_registered', true);
        $request->session()->put('mutqin_register_method', 'email');
        if ($request->input('intent') === 'first') {
            $request->session()->put('mutqin_start_first_session', true);
        }
        // Existing-user Welcome Back must not win over first-run onboarding.
        $request->session()->forget('mutqin_just_logged_in');
        $request->session()->forget('mutqin_login_method');

        // Force light on every surface for brand-new accounts (session + cookie).
        $theme = Theme::DEFAULT_PREFERENCE;
        if ($user instanceof User && $user->theme !== $theme) {
            $user->forceFill(['theme' => $theme])->save();
        }
        $request->session()->put('mutqin_theme', $theme);
        cookie()->queue(cookie(Theme::COOKIE, $theme, 60 * 24 * 365, null, null, false, false, false, 'lax'));

        return redirect()->to(AuthRedirect::to($user, justRegistered: true));
    }
}
