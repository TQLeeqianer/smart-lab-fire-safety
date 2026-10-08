<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Throwable;

class WhatsAppAccountNotificationService
{
    public const SENT = 'sent';

    public const SKIPPED = 'skipped';

    public const FAILED = 'failed';

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function sendInvitation(UserInvitation $invitation, string $activationUrl): string
    {
        $invitation->loadMissing('role');

        return $this->sendTemplate(
            subject: $invitation,
            action: 'invitation.whatsapp',
            phone: $invitation->phone_number,
            template: config('services.whatsapp.invitation_template'),
            parameters: [
                $invitation->full_name,
                $invitation->role?->role_name ?? 'SafeLab User',
                $activationUrl,
                $invitation->expires_at->timezone(config('app.operational_timezone'))->format('d M Y, H:i'),
            ],
        );
    }

    public function sendActivated(User $user): string
    {
        $user->loadMissing('role');

        return $this->sendTemplate(
            subject: $user,
            action: 'account.whatsapp',
            phone: $user->phone_number,
            template: config('services.whatsapp.activation_template'),
            parameters: [
                $user->full_name ?: $user->name,
                $user->role?->role_name ?? 'SafeLab User',
            ],
        );
    }

    /** @param array<int, string> $parameters */
    private function sendTemplate(Model $subject, string $action, ?string $phone, ?string $template, array $parameters): string
    {
        $recipient = $this->normalizePhone($phone);
        $token = config('services.whatsapp.access_token');
        $phoneNumberId = config('services.whatsapp.phone_number_id');

        if (! config('services.whatsapp.enabled') || ! $recipient || ! $token || ! $phoneNumberId || ! $template) {
            $this->activityLogger->record("{$action}_skipped", $subject, [
                'reason' => ! $recipient ? 'missing_phone' : 'channel_not_configured',
            ]);

            return self::SKIPPED;
        }

        $url = sprintf(
            '%s/%s/%s/messages',
            rtrim((string) config('services.whatsapp.base_url'), '/'),
            config('services.whatsapp.api_version'),
            $phoneNumberId,
        );

        try {
            $response = Http::withToken($token)->acceptJson()->post($url, [
                'messaging_product' => 'whatsapp',
                'to' => $recipient,
                'type' => 'template',
                'template' => [
                    'name' => $template,
                    'language' => ['code' => config('services.whatsapp.language')],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => array_map(fn (string $value): array => [
                            'type' => 'text',
                            'text' => $value,
                        ], $parameters),
                    ]],
                ],
            ]);
        } catch (Throwable $exception) {
            report($exception);
            $this->activityLogger->record("{$action}_failed", $subject, [
                'recipient_hash' => hash('sha256', $recipient),
            ]);

            return self::FAILED;
        }

        if ($response->failed()) {
            $this->activityLogger->record("{$action}_failed", $subject, [
                'recipient_hash' => hash('sha256', $recipient),
                'status' => $response->status(),
            ]);

            return self::FAILED;
        }

        $this->activityLogger->record("{$action}_sent", $subject, [
            'recipient_hash' => hash('sha256', $recipient),
            'template' => $template,
            'message_id' => $response->json('messages.0.id'),
        ]);

        return self::SENT;
    }

    private function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (! $digits) {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            return config('services.whatsapp.default_country_code').substr($digits, 1);
        }

        return $digits;
    }
}
