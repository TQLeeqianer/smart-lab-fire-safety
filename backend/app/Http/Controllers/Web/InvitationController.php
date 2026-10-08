<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\AccountActivationEmailService;
use App\Services\ActivityLogger;
use App\Services\WhatsAppAccountNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class InvitationController extends Controller
{
    public function create(string $token): View
    {
        return view('auth.accept-invitation', ['token' => $token, 'invitation' => $this->invitation($token)]);
    }

    public function store(
        Request $request,
        string $token,
        ActivityLogger $activityLogger,
        AccountActivationEmailService $activationEmail,
        WhatsAppAccountNotificationService $whatsApp,
    ): RedirectResponse {
        $invitation = $this->invitation($token);
        $data = $request->validate(['password' => ['required', 'confirmed', 'min:8']]);
        $user = User::query()->create([
            'name' => $invitation->full_name,
            'full_name' => $invitation->full_name,
            'email' => $invitation->email,
            'phone_number' => $invitation->phone_number,
            'role_id' => $invitation->role_id,
            'password' => Hash::make($data['password']),
            'user_status' => 'Active',
        ]);
        $invitation->update(['accepted_at' => now()]);
        $activityLogger->record('invitation.accepted', $invitation, [
            'role_id' => $invitation->role_id,
            'user_id' => $user->id,
        ], $user);
        $activationEmail->send($user);
        $whatsApp->sendActivated($user);

        if ($invitation->role()->where('role_name', 'System Administrator')->exists()) {
            return redirect()->route('admin.login')->with('status', 'Account activated. You can now sign in.');
        }

        return redirect()->route('invitation.complete');
    }

    private function invitation(string $token): UserInvitation
    {
        return UserInvitation::query()->where('token_hash', hash('sha256', $token))->whereNull('accepted_at')->where('expires_at', '>', now())->firstOrFail();
    }
}
