<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\PasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Forgot your password?": ask for a link by email, then choose a new password from that link. */
class PasswordResetController extends Controller
{
    public const SENT_MESSAGE = 'If that email belongs to an active SafeLab account, a link to set a new password is on its way. Check your inbox and spam folder.';

    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request, PasswordResetService $passwordReset): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $passwordReset->request(trim($data['email']));

        // Same answer whether or not the account exists, so the form cannot be used to find out who works here.
        return back()->with('status', self::SENT_MESSAGE)->withInput(['email' => $data['email']]);
    }

    public function edit(Request $request, string $token, PasswordResetService $passwordReset): View
    {
        $email = trim((string) $request->query('email', ''));

        return view('auth.reset-password', [
            'token' => $token,
            'email' => $email,
            'minutes' => PasswordResetService::minutes(),
            // An old or used link says so straight away instead of after the new password is typed.
            'expired' => $email !== '' && ! $passwordReset->isValid($email, $token),
        ]);
    }

    public function update(Request $request, PasswordResetService $passwordReset): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', 'min:8'],
        ]);
        $user = $passwordReset->reset(trim($data['email']), $data['token'], $data['password']);
        if (! $user) {
            return back()->withErrors(['email' => 'This link is not valid any more. It may have expired or been used already. Ask for a new one.'])->onlyInput('email');
        }

        if ($user->hasPermission('admin.access')) {
            return redirect()->route('admin.login')->with('status', 'Password changed. Sign in with your new password.')->withInput(['email' => $user->email]);
        }

        return redirect()->route('password.done');
    }
}
