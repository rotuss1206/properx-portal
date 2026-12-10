<?php

namespace App\Models;

use Database\Factories\AuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Append-only: rows are never updated, so there is no updated_at column.
 */
#[Fillable(['user_id', 'actor_id', 'action', 'resource_type', 'resource_id', 'details', 'ip_address', 'user_agent'])]
class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * Audited actions (Spec 8).
     */
    public const ACTIONS = [
        'login',
        'logout',
        'password_changed',
        'mfa_setup_started',
        'mfa_code_rejected',
        'mfa_enrolled',
        'mfa_recovery_codes_saved',
        'mfa_disabled',
        'mfa_reset',
        'profile_updated',
        'document_uploaded',
        'document_downloaded',
        'document_previewed',
        'document_deleted',
        'document_verified',
        'document_rejected',
        'certificate_generated',
        'certificate_downloaded',
        'role_changed',
        'payment_status_changed',
        'stripe_event_processed',
        'api_key_rotated',
        'password_link_created',
        'test_data_purged',
        'executive_director_assigned',
        'executive_director_revoked',
        'agency_created',
        'agency_enrolled',
        'agency_activation_invited',
        'agency_activated',
        'agency_payment_status_changed',
        'agency_payment_failed',
        'agency_price_changed_in_stripe',
        'agency_updated',
        'agency_deleted',
        'agency_principal_changed',
        'agency_tier_changed',
        'agency_rate_type_changed',
        'agency_member_added',
        'agency_member_removed',
        'agency_invitation_sent',
        'agency_invitation_password_set',
        'agency_invitation_accepted',
        'agency_invitation_requested',
        'license_verification_changed',
        'billing_portal_opened',
        'agency_member_deactivated',
        'agency_member_reactivated',
        'agency_membership_canceled',
        'agency_people_added',
        'agency_member_removal_scheduled',
        'agency_member_removal_canceled',
        'member_moved_to_agency',
        'member_membership_canceled',
        'member_rejoin_blocked',
        'member_rejoin_block_lifted',
        'integration_refused',
        'partner_code_created',
        'partner_code_updated',
        'partner_code_deleted',
        'partner_login_created',
        'partner_opt_in_recorded',
        'partner_report_downloaded',
        'partner_logo_changed',
        'partner_page_sent',
        'partner_page_linked',
        'benefit_enrollment_recorded',
        'member_intake_conflict',
        'member_intake_linked',
        'mfa_recovery_codes_regenerated',
        'notification_settings_updated',
        'stripe_subscription_mismatch',
        // Accountability (HIPAA 164.312(b), 164.308(a)(5)(ii)(C)).
        'record_viewed',
        'login_failed',
        'login_locked_out',
        'mfa_challenge_failed',
        'account_disabled',
        'account_enabled',
        'disabled_account_refused',
        'member_setup_link_sent',
        'member_setup_password_set',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
        ];
    }

    /**
     * Append an entry for the current request (IP, user agent, signed-in user).
     *
     * @param  array<string, mixed>  $details  what changed, never PHI: record IDs, role and field
     *                                         names, enum values (shown by the Nova Audit Log)
     */
    public static function record(string $action, ?Model $resource = null, ?User $user = null, array $details = []): self
    {
        $request = request();
        $actor = ($user ?? $request->user() ?? auth()->user())?->getKey();

        return static::create([
            'user_id' => $actor,
            // Stays when the account is deleted (user_id is set to null then).
            'actor_id' => $actor,
            'action' => $action,
            'resource_type' => $resource?->getMorphClass(),
            'resource_id' => $resource?->getKey(),
            'details' => $details === [] ? null : $details,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function resource(): MorphTo
    {
        return $this->morphTo();
    }
}
