<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\PartnerCode;
use App\Nova\PartnerCode as PartnerCodeResource;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Nova;

/**
 * Staff's view of one partner's results: the partner's own dashboard, read-only, opened from the
 * partner code in Nova. Anyone who may not view partner codes gets a 404, partner logins included.
 */
class StaffResultsController extends Controller
{
    public function show(Request $request, PartnerCode $partnerCode): View
    {
        $this->authorizeStaff($request, $partnerCode);

        return view('partner.dashboard', DashboardController::viewData($partnerCode, fn (string $month) => route('partner-results.report', [$partnerCode, $month])) + [
            'page' => 'dashboard',
            'title' => 'Partner results',
            'staffView' => true,
            'novaUrl' => Nova::url('/resources/'.PartnerCodeResource::uriKey().'/'.$partnerCode->getKey()),
        ]);
    }

    public function report(Request $request, PartnerCode $partnerCode, string $month): Response
    {
        $this->authorizeStaff($request, $partnerCode);

        return DashboardController::pdf($partnerCode, $month);
    }

    private function authorizeStaff(Request $request, PartnerCode $partnerCode): void
    {
        abort_unless($request->user()->isStaff() && Gate::forUser($request->user())->allows('view', $partnerCode), Response::HTTP_NOT_FOUND);
    }
}
