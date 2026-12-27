<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePermission;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Throwable;

class AdminLoginController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        // The home-screen app opens here; someone still signed in goes straight to their own page.
        $user = $request->user();
        if ($user && $user->user_status === 'Active' && $user->hasPermission('admin.access')) {
            return redirect()->route($user->adminHomeRoute());
        }

        return view('auth.admin-login');
    }

    public function store(Request $request, ActivityLogger $activityLogger): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // "Keep me signed in" outlives the session, so a phone does not ask for the password again every two hours.
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            // Wrong passwords on a real account are kept so its owner and the administrators can see someone guessing.
            if ($account = User::query()->where('email', $credentials['email'])->first()) {
                $activityLogger->record('auth.login_failed', $account, ['email' => $credentials['email']]);
            }

            return back()->withErrors(['email' => 'Invalid email address or password.'])->onlyInput('email');
        }

        $user = $request->user()->load('role');
        if ($user->user_status !== 'Active' || ! $user->hasPermission('admin.access')) {
            Auth::logout();
            $activityLogger->record('auth.login_denied', $user, ['email' => $credentials['email']], $user);

            return back()->withErrors(['email' => 'Administrator access is required.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $user->update(['last_login_at' => now()]);
        $activityLogger->record('auth.admin_login', $user, [], $user);

        return redirect()->to($this->pageAfterLogin($request, $user));
    }

    /**
     * Back to the page that asked for the login, but only if this person may open it. Otherwise their own first page:
     * a student who first tapped a dashboard or alert link would land on a 403 page, and the home-screen app has no
     * back button to leave it.
     */
    private function pageAfterLogin(Request $request, User $user): string
    {
        $home = route($user->adminHomeRoute());
        $wanted = $request->session()->pull('url.intended');
        if (! is_string($wanted) || $wanted === '' || parse_url($wanted, PHP_URL_HOST) !== $request->getHost()) {
            return $home;
        }

        try {
            $route = Route::getRoutes()->match(Request::create($wanted));
        } catch (Throwable) {
            return $home;
        }

        foreach (Route::gatherRouteMiddleware($route) as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, EnsurePermission::class.':')) {
                continue;
            }
            if (! $user->hasPermission(substr($middleware, strlen(EnsurePermission::class) + 1))) {
                return $home;
            }
        }

        return $wanted;
    }

    public function destroy(Request $request, ActivityLogger $activityLogger): RedirectResponse
    {
        $user = $request->user();
        $activityLogger->record('auth.admin_logout', $user, [], $user);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
