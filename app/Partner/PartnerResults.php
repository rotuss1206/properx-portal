<?php

namespace App\Partner;

use App\Enums\AgencyStatus;
use App\Models\BenefitEnrollment;
use App\Models\MemberProfile;
use App\Models\PartnerCode;
use App\Models\PartnerOptIn;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * A partner's results (Partner Pages brief, "Dashboard"): how many of its agents opted in and
 * joined, this month and to date and month by month. Counts only: a partner never sees who its
 * agents or members are (client decision, December 2026), so no name or other detail of a person
 * leaves this class. An agency owner sees their own people in the member area, not here.
 *
 * - Opted in: reported by properx.org (PartnerOptIn). Counted while portal.partner_area.opt_ins
 *   is on (SmartMode CRM reports them); until then the count is 0 and is not shown.
 * - Joined: individual members who applied through the partner (member_profiles.partner_code_id,
 *   the first partner stays) and the people of agencies enrolled with the partner's code, once
 *   the agency's first payment went through.
 * - Enrolled in group health: the partner's members whose email my-benefits.net reported
 *   (BenefitEnrollment). One count to date, never by month, and a small count is only
 *   "Fewer than N" (enrolledLabel). Counted while portal.partner_area.health_enrollment is on.
 *
 * Each month counts what happened in it: someone who opted in in October and joined in November
 * is an opt-in of October and a member of November. Months follow the portal's time zone.
 */
final class PartnerResults
{
    /**
     * @param  array{opted_in: array{month: int, total: int}, joined: array{month: int, total: int}, enrolled: array{total: string}}  $counts  "enrolled" is a label, see enrolledLabel()
     * @param  array<string, array{key: string, label: string, opted_in: int, joined: int}>  $months  newest first, keyed "Y-m": the months in which something happened, and always the current one
     */
    private function __construct(
        public readonly string $currentMonth,
        public readonly array $counts,
        public readonly array $months,
    ) {}

    public static function for(PartnerCode $partner, ?CarbonInterface $now = null): self
    {
        $timezone = config('portal.schedule_timezone');
        $now = Carbon::instance($now ?? now())->timezone($timezone);
        $current = $now->format('Y-m');
        $monthOf = fn (CarbonInterface $date) => Carbon::instance($date)->timezone($timezone)->format('Y-m');

        $optedIn = [$current => 0];
        $joined = [$current => 0];
        $enrolled = 0;
        $memberEmails = [];

        // Left out while opt-ins are not shown, so a month with opt-ins only is not listed either.
        foreach (config('portal.partner_area.opt_ins') ? $partner->optIns()->get() : [] as $optIn) {
            $month = $monthOf($optIn->opted_in_at);
            $optedIn[$month] = ($optedIn[$month] ?? 0) + 1;
        }

        foreach (self::members($partner) as $profile) {
            $month = $monthOf(self::joinedAt($profile, $partner));
            $joined[$month] = ($joined[$month] ?? 0) + 1;

            if ($profile->user?->email) {
                $memberEmails[] = PartnerOptIn::emailIndex($profile->user->email);
            }
        }

        if (config('portal.partner_area.health_enrollment')) {
            foreach (array_chunk(array_unique($memberEmails), 500) as $chunk) {
                $enrollments = BenefitEnrollment::query()
                    ->where('benefit', BenefitEnrollment::HEALTH)
                    ->whereIn('email_index', $chunk)
                    ->count();

                $enrolled += $enrollments;
            }
        }

        $active = array_keys($optedIn + $joined);
        rsort($active);

        $months = [];

        foreach ($active as $month) {
            $months[$month] = [
                'key' => $month,
                'label' => self::label($month),
                'opted_in' => $optedIn[$month] ?? 0,
                'joined' => $joined[$month] ?? 0,
            ];
        }

        return new self($current, [
            'opted_in' => ['month' => $optedIn[$current], 'total' => array_sum($optedIn)],
            'joined' => ['month' => $joined[$current], 'total' => array_sum($joined)],
            'enrolled' => ['total' => self::enrolledLabel($enrolled)],
        ], $months);
    }

    /**
     * Who enrolled in health coverage is protected health information, and a partner often knows
     * which of its agents joined: "1 enrolled" beside "1 member" says who. So the count is one
     * figure to date (no months, which could be subtracted from each other), and below
     * portal.partner_area.health_enrollment_min_count it is only "Fewer than N", zero included.
     */
    public static function enrolledLabel(int $enrolled): string
    {
        $minimum = max(2, (int) config('portal.partner_area.health_enrollment_min_count'));

        return $enrolled < $minimum ? "Fewer than {$minimum}" : number_format($enrolled);
    }

    /**
     * One month's counts; null for a month in which nothing happened (the current month is
     * always there).
     *
     * @return array{key: string, label: string, opted_in: int, joined: int}|null
     */
    public function month(string $key): ?array
    {
        return $this->months[$key] ?? null;
    }

    /**
     * "November 2026" for "2026-11".
     */
    public static function label(string $month): string
    {
        return Carbon::createFromFormat('!Y-m', $month)->format('F Y');
    }

    /**
     * @return iterable<MemberProfile>
     */
    private static function members(PartnerCode $partner): iterable
    {
        return MemberProfile::query()
            ->select(['id', 'user_id', 'agency_id', 'partner_code_id', 'partner_credited_at', 'created_at'])
            ->with(['user:id,email', 'agency:id,partner_code_id,created_at'])
            ->where(function ($query) use ($partner) {
                $query->where('partner_code_id', $partner->getKey())
                    // Agency people, unless they came in earlier through a partner of their own.
                    ->orWhere(fn ($agencyPeople) => $agencyPeople
                        ->whereNull('partner_code_id')
                        ->whereHas('agency', fn ($agency) => $agency
                            ->where('partner_code_id', $partner->getKey())
                            ->where('status', '!=', AgencyStatus::Pending->value)));
            })
            ->get();
    }

    /**
     * When the member came in through the partner: the application for individual members; for
     * agency people the agency's enrollment, or the day they were added to it later.
     */
    private static function joinedAt(MemberProfile $profile, PartnerCode $partner): CarbonInterface
    {
        if ((int) $profile->partner_code_id === (int) $partner->getKey()) {
            return $profile->partner_credited_at ?? $profile->created_at;
        }

        $agencySince = $profile->agency?->created_at;

        return $agencySince !== null && $agencySince->greaterThan($profile->created_at) ? $agencySince : $profile->created_at;
    }
}
