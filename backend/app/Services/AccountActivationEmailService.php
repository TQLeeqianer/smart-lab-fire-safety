<?php

namespace App\Services;

use App\Mail\AccountActivatedMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AccountActivationEmailService
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function send(User $user): void
    {
        $user->loadMissing('role');

        try {
            Mail::to($user->email)->send(new AccountActivatedMail(
                recipientName: $user->full_name ?: $user->name,
                roleName: $user->role?->role_name ?? 'SafeLab User',
            ));
        } catch (Throwable $exception) {
            report($exception);
            $this->activityLogger->record('account.activation_email_failed', $user, [
                'mailer' => config('mail.default'),
            ], $user);

            return;
        }

        $isPreview = in_array(config('mail.default'), ['array', 'log'], true);
        $this->activityLogger->record(
            $isPreview ? 'account.activation_email_previewed' : 'account.activation_email_sent',
            $user,
            ['mailer' => config('mail.default')],
            $user,
        );
    }
}
