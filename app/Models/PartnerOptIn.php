<?php

namespace App\Models;

use App\Support\BlindIndex;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * An agent who tapped "Yes, keep me in the loop" on a partner's page on properx.org
 * (POST /api/intake/partner-opt-in). The name and the month are what the partner sees; the email
 * is kept as a blind index only, to recognise the same person when they join.
 */
#[Fillable(['partner_code_id', 'first_name', 'last_name', 'email_index', 'opted_in_at', 'entry_id'])]
class PartnerOptIn extends Model
{
    protected function casts(): array
    {
        return ['opted_in_at' => 'datetime'];
    }

    /**
     * The same value for an opt-in's email and a member's sign-in email.
     */
    public static function emailIndex(string $email): string
    {
        return (string) BlindIndex::for('partner_opt_in_email', Str::lower(trim($email)));
    }

    /**
     * @return BelongsTo<PartnerCode, $this>
     */
    public function partnerCode(): BelongsTo
    {
        return $this->belongsTo(PartnerCode::class);
    }
}
