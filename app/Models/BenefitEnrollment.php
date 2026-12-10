<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone completed a benefit's enrollment form on my-benefits.net
 * (POST /api/intake/benefit-enrollment). Only that it happened and when: the email is kept as a
 * blind index (the same one as PartnerOptIn::emailIndex) to recognise the member, and nothing of
 * the enrollment itself (plan, dependents, health details) ever reaches the portal.
 */
#[Fillable(['benefit', 'email_index', 'enrolled_at', 'entry_id'])]
class BenefitEnrollment extends Model
{
    public const HEALTH = 'health';

    protected function casts(): array
    {
        return ['enrolled_at' => 'datetime'];
    }
}
