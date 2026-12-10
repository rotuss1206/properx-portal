<?php

namespace App\Enums;

/**
 * The ways a person can prove a sign-in is theirs, strongest first. One is required
 * (App\Models\User::requiresTwoFactor); people may set up several. The wording here is what the
 * setup pages, the profile and the partner account page show.
 */
enum TwoFactorMethod: string
{
    case Passkey = 'passkey';
    case App = 'app';
    case Email = 'email';

    /**
     * The methods people can choose now. Emailed codes can be switched off (portal.two_factor.email_codes).
     *
     * @return list<self>
     */
    public static function offered(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $method) => $method !== self::Email || config('portal.two_factor.email_codes'),
        ));
    }

    public function label(): string
    {
        return match ($this) {
            self::Passkey => 'Passkey',
            self::App => 'Authenticator app',
            self::Email => 'Emailed code',
        };
    }

    /**
     * 3 = strongest, 1 = weakest. Drawn as a three-bar meter next to rating().
     */
    public function strength(): int
    {
        return match ($this) {
            self::Passkey => 3,
            self::App => 2,
            self::Email => 1,
        };
    }

    public function rating(): string
    {
        return match ($this) {
            self::Passkey => 'Strongest protection',
            self::App => 'Strong protection',
            self::Email => 'Basic protection',
        };
    }

    /**
     * Badge colour (resources/views/components/ppx/badge.blade.php).
     */
    public function badge(): string
    {
        return match ($this) {
            self::Passkey => 'success',
            self::App => 'neutral',
            self::Email => 'warning',
        };
    }

    public function summary(): string
    {
        return match ($this) {
            self::Passkey => 'Sign in with your fingerprint, face or device PIN instead of a password and a code.',
            self::App => 'After your password, enter a 6-digit code from an app on your phone.',
            self::Email => 'After your password, enter a 6-digit code we send to your email address.',
        };
    }

    /**
     * Why it has the rating it has, in one plain sentence.
     */
    public function security(): string
    {
        return match ($this) {
            self::Passkey => 'Nothing to type, so nothing to steal: a passkey works only on the real ProPerX Alliance site and cannot be given to a fake sign-in page.',
            self::App => 'The code never leaves your phone and works without a signal. A convincing fake sign-in page could still trick you into typing it.',
            self::Email => 'Only as safe as your mailbox: anyone who can read your email can read the code, and email can also reset your password.',
        };
    }

    public function needs(): string
    {
        return match ($this) {
            self::Passkey => 'A phone, tablet or computer with a screen lock (fingerprint, face or PIN), or a security key.',
            self::App => 'A phone with Google Authenticator, Microsoft Authenticator or 1Password.',
            self::Email => 'Nothing to install. You must be able to open your email each time you sign in.',
        };
    }
}
