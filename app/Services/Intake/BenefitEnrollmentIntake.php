<?php

namespace App\Services\Intake;

use App\Models\AuditLog;
use App\Models\BenefitEnrollment;
use App\Models\PartnerOptIn;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * Records that someone enrolled in a benefit on my-benefits.net. One row per benefit and person:
 * a repeat (the form sent again, the same delivery twice) keeps the first one and its month.
 * Stored whether or not the email is a member yet: the partner count matches it when it is read.
 */
class BenefitEnrollmentIntake
{
    /**
     * @param  array{email: string, benefit: string, entry_id?: string|null, enrolled_at?: string|null}  $data  Validated by IntakeController
     * @return array{outcome: string}
     */
    public function handle(array $data, User $serviceAccount): array
    {
        $enrolledAt = filled($data['enrolled_at'] ?? null) ? Carbon::parse($data['enrolled_at']) : now();

        // Never in the future: the month it is counted under must have begun.
        $enrolledAt = $enrolledAt->isFuture() ? now() : $enrolledAt;

        try {
            $enrollment = BenefitEnrollment::query()->firstOrCreate(
                ['benefit' => $data['benefit'], 'email_index' => PartnerOptIn::emailIndex($data['email'])],
                ['enrolled_at' => $enrolledAt, 'entry_id' => $data['entry_id'] ?? null],
            );
        } catch (UniqueConstraintViolationException) {
            // Two deliveries at the same moment: the other one stored it.
            return ['outcome' => 'duplicate'];
        }

        if (! $enrollment->wasRecentlyCreated) {
            return ['outcome' => 'duplicate'];
        }

        AuditLog::record('benefit_enrollment_recorded', $enrollment, $serviceAccount, array_filter([
            'benefit' => $enrollment->benefit,
            'entry_id' => $data['entry_id'] ?? null,
        ]));

        return ['outcome' => 'recorded'];
    }
}
