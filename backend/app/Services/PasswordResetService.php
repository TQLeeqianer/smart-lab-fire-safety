<?php

namespace App\Services;

use App\Mail\PasswordResetMail;
use App\Models\User;
use App\Support\PublicAddress;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

/**
 * Lets someone who forgot their password set a new one: a one-time link by email, asked for on the sign-in page or
 * made by an administrator on People & access when the person cannot get the email.
 */
class PasswordResetService
{
    public const SENT = 'sent';

    public const PREVIEW = 'preview';

    public const FAILED = 'failed';

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /** Minutes a link stays valid. */
    public static function minutes(): int
    {
        return (int) config('auth.passwords.users.expire', 60);
    }

    /**
     * Sends a link to the account with this email, if there is an active one. Says nothing about whether there is, so
     * the form cannot be used to find out who has an account.
     */
    public function request(string $email): void
    {
        $user = User::query()->where('email', $email)->first();
        if (! $user || $user->user_status !== 'Active') {
            return;
        }
        // One email a minute per account, so the form cannot be used to flood someone's inbox.
        if ($this->broker()->getRepository()->recentlyCreatedToken($user)) {
            return;
        }
        $this->activityLogger->record('auth.password_reset_requested', $user, [], $user);
        $this->send($user, $this->link($user));
    }

    /** Makes a new one-time link for this person; any older link stops working. */
    public function link(User $user): string
    {
        $token = $this->broker()->createToken($user);

        // Asked for on the server computer, the page is at 127.0.0.1, which no phone can open.
        return PublicAddress::for(request(), offSite: true).route('password.reset', ['token' => $token, 'email' => $user->email], false);
    }

    public function send(User $user, string $url): string
    {
        try {
            Mail::to($user->email)->send(new PasswordResetMail(
                recipientName: $user->full_name ?: $user->name,
                resetUrl: $url,
                minutes: self::minutes(),
            ));
        } catch (Throwable $exception) {
            report($exception);
            $this->activityLogger->record('auth.password_reset_email_failed', $user, ['mailer' => config('mail.default')]);

            return self::FAILED;
        }

        return in_array(config('mail.default'), ['array', 'log'], true) ? self::PREVIEW : self::SENT;
    }

    /** Whether this link can still be used, so an old link says so before the person types a new password. */
    public function isValid(string $email, string $token): bool
    {
        $user = User::query()->where('email', $email)->first();

        return $user && $user->user_status === 'Active' && $this->broker()->tokenExists($user, $token);
    }

    /**
     * Sets the new password when the link is still good. Signs the person out of the app and the website everywhere,
     * in case someone else knew the old password. Returns the user, or null when the link is wrong or used up.
     */
    public function reset(string $email, string $token, string $password): ?User
    {
        if (! $this->isValid($email, $token)) {
            return null;
        }
        $user = User::query()->where('email', $email)->firstOrFail();
        $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
        $user->tokens()->delete();
        $this->broker()->deleteToken($user);
        $this->activityLogger->record('auth.password_reset', $user, [], $user);

        return $user;
    }

    private function broker(): PasswordBroker
    {
        /** @var PasswordBroker */
        return Password::broker();
    }
}
