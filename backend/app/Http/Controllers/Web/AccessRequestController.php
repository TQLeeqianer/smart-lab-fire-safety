<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AccessRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccessRequestController extends Controller
{
    public function create(): View
    {
        return view('auth.request-access');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone_number' => ['required', 'string', 'max:30'],
            'staff_id' => ['required', 'string', 'max:50'],
            'department' => ['nullable', 'string', 'max:120'],
        ]);

        $identity = [
            'email' => Str::lower(trim($data['email'])),
            'phone' => $this->normalizePhone($data['phone_number']),
            'staff_id' => Str::upper(preg_replace('/[^A-Za-z0-9]+/', '', $data['staff_id'])),
        ];

        $existingUser = User::query()->get()->contains(function (User $user) use ($identity): bool {
            return Str::lower(trim($user->email)) === $identity['email']
                || $this->normalizePhone((string) $user->phone_number) === $identity['phone']
                || Str::upper(preg_replace('/[^A-Za-z0-9]+/', '', (string) $user->staff_id)) === $identity['staff_id'];
        });
        $existingRequest = AccessRequest::query()
            ->where(function ($query) use ($identity): void {
                $query->where('email_normalized', $identity['email'])
                    ->orWhere('phone_normalized', $identity['phone'])
                    ->orWhere('staff_id_normalized', $identity['staff_id']);
            })
            ->where(function ($query): void {
                $query->where('status', 'Pending')
                    ->orWhere(fn ($rejected) => $rejected->where('status', 'Rejected')->where('cooldown_until', '>', now()));
            })
            ->exists();

        if ($existingUser || $existingRequest) {
            throw ValidationException::withMessages([
                'identity' => 'An account or active access request already uses these details.',
            ]);
        }

        AccessRequest::query()->create([
            'full_name' => trim($data['full_name']),
            'email' => $identity['email'],
            'email_normalized' => $identity['email'],
            'phone_number' => trim($data['phone_number']),
            'phone_normalized' => $identity['phone'],
            'staff_id' => trim($data['staff_id']),
            'staff_id_normalized' => $identity['staff_id'],
            'department' => isset($data['department']) ? trim($data['department']) : null,
            'request_ip_hash' => hash('sha256', (string) $request->ip()),
        ]);

        return redirect('/request-access/submitted');
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        return str_starts_with($digits, '0') ? '60'.substr($digits, 1) : $digits;
    }
}
