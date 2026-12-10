<?php

namespace App\Services\Intake;

use App\Models\AuditLog;
use App\Models\PartnerCode;
use App\Models\PartnerOptIn;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * Records an agent's opt-in on a partner's page (properx.org). One row per partner and person:
 * a repeat (the same email again, or the same delivery twice) keeps the first one and its month.
 * A code that is no partner here is answered, not stored: there is nobody to show it to.
 */
class PartnerOptInIntake
{
    /**
     * @param  array{partner_code: string, email: string, first_name: string, last_name: string, entry_id?: string|null, opted_in_at?: string|null}  $data  Validated by IntakeController
     * @return array{outcome: string}
     */
    public function handle(array $data, User $serviceAccount): array
    {
        $partner = PartnerCode::findByCode($data['partner_code']);

        if ($partner === null) {
            return ['outcome' => 'unknown_partner'];
        }

        $optedInAt = filled($data['opted_in_at'] ?? null) ? Carbon::parse($data['opted_in_at']) : now();

        // Never in the future: the month it is listed under must have begun.
        $optedInAt = $optedInAt->isFuture() ? now() : $optedInAt;

        try {
            $optIn = PartnerOptIn::query()->firstOrCreate(
                ['partner_code_id' => $partner->getKey(), 'email_index' => PartnerOptIn::emailIndex($data['email'])],
                [
                    'first_name' => trim($data['first_name']),
                    'last_name' => trim($data['last_name']),
                    'opted_in_at' => $optedInAt,
                    'entry_id' => $data['entry_id'] ?? null,
                ],
            );
        } catch (UniqueConstraintViolationException) {
            // Two deliveries at the same moment: the other one stored it.
            return ['outcome' => 'duplicate'];
        }

        if (! $optIn->wasRecentlyCreated) {
            return ['outcome' => 'duplicate'];
        }

        AuditLog::record('partner_opt_in_recorded', $optIn, $serviceAccount, array_filter([
            'partner_code' => $partner->code,
            'entry_id' => $data['entry_id'] ?? null,
        ]));

        return ['outcome' => 'recorded'];
    }
}
