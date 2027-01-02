<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\EnsureDemoLoginAccount;
use App\Support\AuthRedirect;
use App\Support\DemoAccounts;
use App\Support\TeacherBeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class DemoLoginController extends Controller
{
    public function __construct()
    {
        $this->middleware('guest');
        $this->middleware('throttle:10,1');
    }

    public function __invoke(Request $request, EnsureDemoLoginAccount $ensureDemoLoginAccount): RedirectResponse
    {
        if (TeacherBeta::enforced($request) || ! DemoAccounts::routeEnabled()) {
            abort(404);
        }

        $user = $ensureDemoLoginAccount->ensure();

        Auth::login($user, true);
        $user->touchLastLogin();
        $request->session()->regenerate();
        $request->session()->put('mutqin_login_event_id', (string) Str::uuid());
        $request->session()->put('mutqin_login_method', 'demo');
        $request->session()->put('mutqin_just_logged_in', true);

        $request->session()->forget('url.intended');

        return redirect()->to(AuthRedirect::to($user));
    }
}
