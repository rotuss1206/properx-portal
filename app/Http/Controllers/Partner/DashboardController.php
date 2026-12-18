<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PartnerCode;
use App\Partner\PartnerMenu;
use App\Partner\PartnerPdf;
use App\Partner\PartnerResults;
use App\Support\HealthEnrollment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * /partner: the signed-in partner's results (counts for this month, to date and month by month,
 * never a name) and each month's report as a PDF.
 */
class DashboardController extends Controller
{
    public function show(Request $request): View
    {
        $partner = $request->user()->partnerCode;

        return view('partner.dashboard', self::viewData($partner, fn (string $month) => route('partner.report', $month)) + [
            'page' => 'dashboard',
            'title' => PartnerMenu::label('dashboard'),
            'staffView' => false,
        ]);
    }

    public function report(Request $request, string $month): Response
    {
        return self::pdf($request->user()->partnerCode, $month);
    }

    /**
     * What the dashboard shows, for the partner and for staff looking at a partner.
     *
     * @param  callable(string): string  $reportUrl
     * @return array<string, mixed>
     */
    public static function viewData(PartnerCode $partner, callable $reportUrl): array
    {
        $results = PartnerResults::for($partner);

        return [
            'partner' => $partner,
            'counts' => $results->counts,
            'currentMonth' => PartnerResults::label($results->currentMonth),
            'months' => array_map(fn (array $month) => $month + ['report_url' => $reportUrl($month['key'])], array_values($results->months)),
            'healthEnrollment' => (bool) config('portal.partner_area.health_enrollment'),
            'healthStatus' => HealthEnrollment::forPartners(),
            'optIns' => (bool) config('portal.partner_area.opt_ins'),
        ];
    }

    /**
     * A month in which nothing happened has no report (404), like a month that has not come yet.
     */
    public static function pdf(PartnerCode $partner, string $month): Response
    {
        $results = PartnerResults::for($partner);
        $data = $results->month($month);

        abort_if($data === null, Response::HTTP_NOT_FOUND);

        AuditLog::record('partner_report_downloaded', $partner, details: ['month' => $month]);

        return response(PartnerPdf::report($partner, $data, $results), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.PartnerPdf::reportFilename($partner, $month).'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
