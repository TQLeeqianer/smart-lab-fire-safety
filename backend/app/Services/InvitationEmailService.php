<?php

namespace App\Services;

use App\Mail\UserInvitationMail;
use App\Models\UserInvitation;
use Illuminate\Support\Facades\Mail;
use Throwable;

class InvitationEmailService
{
    public const SENT = 'sent';

    public const PREVIEW = 'preview';

    public const FAILED = 'failed';

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function send(UserInvitation $invitation, string $activationUrl): string
    {
        $invitation->loadMissing('role');

        try {
            Mail::to($invitation->email)->send(new UserInvitationMail(
                recipientName: $invitation->full_name,
                roleName: $invitation->role?->role_name ?? 'SafeLab User',
                activationUrl: $activationUrl,
                expiresAt: $invitation->expires_at
                    ->timezone(config('app.operational_timezone'))
                    ->format('d M Y, H:i'),
            ));
        } catch (Throwable $exception) {
            report($exception);
            $this->activityLogger->record('invitation.email_failed', $invitation, [
                'mailer' => config('mail.default'),
            ]);

            return self::FAILED;
        }

        $isPreview = in_array(config('mail.default'), ['array', 'log'], true);
        $this->activityLogger->record(
            $isPreview ? 'invitation.email_previewed' : 'invitation.email_sent',
            $invitation,
            ['mailer' => config('mail.default')],
        );

        return $isPreview ? self::PREVIEW : self::SENT;
    }
}
