<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use App\Enums\TwoFactorMethod;
use App\Observers\UserObserver;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
#[ObservedBy(UserObserver::class)]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_email_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'disabled_at' => 'datetime',
        ];
    }

    /**
     * Switched off by staff (App\Auth\AccountAccess): the account and its history stay, signing in does not.
     */
    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole(array_map(fn (Role $role) => $role->value, Role::staff()));
    }

    public function isMember(): bool
    {
        return $this->hasRole(Role::Member->value);
    }

    /**
     * A member whose dues are canceled or past the grace period (Spec 7).
     */
    public function hasRestrictedMembership(): bool
    {
        return $this->isMember() && (bool) $this->memberProfile?->hasRestrictedMembership();
    }

    public function isAgencyPrincipal(): bool
    {
        return $this->hasRole(Role::AgencyPrincipal->value);
    }

    public function isExecutiveDirector(): bool
    {
        return $this->hasRole(Role::ExecutiveDirector->value);
    }

    /**
     * A login of an MGA/FMO partner (the partner area, /partner).
     */
    public function isPartner(): bool
    {
        return $this->hasRole(Role::Partner->value);
    }

    /**
     * Every portal user (staff, members and partner logins) must have at least one confirmed
     * two-factor method (KEENEY platform rule, Spec 8). The requirement can be switched
     * off only in the local environment.
     */
    public function requiresTwoFactor(): bool
    {
        return ($this->isStaff() || $this->isMember() || $this->isPartner())
            && (config('portal.require_two_factor') || ! app()->isLocal());
    }

    /**
     * At least one method is set up: a passkey, an authenticator app or emailed codes.
     */
    public function hasConfirmedTwoFactor(): bool
    {
        return $this->hasAuthenticatorApp() || $this->hasEmailCodes() || $this->hasPasskey();
    }

    /**
     * Confirmed TOTP (Fortify): the secret is in the person's app and they proved it with a code.
     */
    public function hasAuthenticatorApp(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function hasPasskey(): bool
    {
        return $this->relationLoaded('passkeys') ? $this->passkeys->isNotEmpty() : $this->passkeys()->exists();
    }

    /**
     * Counts only while emailed codes are offered (portal.two_factor.email_codes).
     */
    public function hasEmailCodes(): bool
    {
        return $this->two_factor_email_confirmed_at !== null && config('portal.two_factor.email_codes');
    }

    public function hasTwoFactorMethod(TwoFactorMethod $method): bool
    {
        return match ($method) {
            TwoFactorMethod::Passkey => $this->hasPasskey(),
            TwoFactorMethod::App => $this->hasAuthenticatorApp(),
            TwoFactorMethod::Email => $this->hasEmailCodes(),
        };
    }

    /**
     * The methods this person has set up, strongest first.
     *
     * @return list<TwoFactorMethod>
     */
    public function twoFactorMethods(): array
    {
        return array_values(array_filter(TwoFactorMethod::cases(), fn (TwoFactorMethod $method) => $this->hasTwoFactorMethod($method)));
    }

    /**
     * Whether $method can be removed: never the last one while two-factor is required.
     */
    public function canRemoveTwoFactorMethod(TwoFactorMethod $method): bool
    {
        return $this->hasTwoFactorMethod($method)
            && (! $this->requiresTwoFactor() || count($this->twoFactorMethods()) > 1);
    }

    /**
     * Emailed codes are the only method: worth a nudge towards a stronger one.
     */
    public function hasOnlyWeakTwoFactor(): bool
    {
        return $this->twoFactorMethods() === [TwoFactorMethod::Email];
    }

    /**
     * The name people see in their authenticator app is the brand, whatever APP_NAME says.
     */
    public function twoFactorQrCodeUrl(): string
    {
        return app(TwoFactorAuthenticationProvider::class)->qrCodeUrl(
            config('portal.brand.name'),
            $this->{Fortify::username()},
            Fortify::currentEncrypter()->decrypt($this->two_factor_secret)
        );
    }

    /**
     * @return HasOne<MemberProfile, $this>
     */
    public function memberProfile(): HasOne
    {
        return $this->hasOne(MemberProfile::class);
    }

    /**
     * The agency this user leads as principal (at most one).
     *
     * @return HasOne<Agency, $this>
     */
    public function ledAgency(): HasOne
    {
        return $this->hasOne(Agency::class, 'principal_user_id');
    }

    /**
     * The partner whose results a partner login sees.
     *
     * @return BelongsTo<PartnerCode, $this>
     */
    public function partnerCode(): BelongsTo
    {
        return $this->belongsTo(PartnerCode::class);
    }

    /**
     * @return HasMany<LicenseDocument, $this>
     */
    public function licenseDocuments(): HasMany
    {
        return $this->hasMany(LicenseDocument::class);
    }

    /**
     * @return HasMany<TaxDocument, $this>
     */
    public function taxDocuments(): HasMany
    {
        return $this->hasMany(TaxDocument::class);
    }

    /**
     * @return HasMany<NotificationSetting, $this>
     */
    public function notificationSettings(): HasMany
    {
        return $this->hasMany(NotificationSetting::class);
    }

    /**
     * @return HasMany<ReminderLog, $this>
     */
    public function reminderLogs(): HasMany
    {
        return $this->hasMany(ReminderLog::class);
    }

    /**
     * API keys (API Service account only).
     *
     * @return HasMany<ApiKey, $this>
     */
    public function apiKeys(): HasMany
    {
        return $this->hasMany(ApiKey::class);
    }

    /**
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }
}
