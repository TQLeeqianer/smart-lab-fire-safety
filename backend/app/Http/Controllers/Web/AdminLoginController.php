<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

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

        if (! Auth::attempt($credentials)) {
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

        return redirect()->intended(route($user->adminHomeRoute()));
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
