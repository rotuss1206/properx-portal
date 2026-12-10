<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Partner\PartnerLinks;
use App\Partner\PartnerMenu;
use App\Partner\PartnerPdf;
use App\Partner\PartnerQr;
use App\Partner\ShareKit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * /partner/share-kit: the partner's links, QR code (PNG and print-quality SVG), a one-page flyer
 * and ready-to-send wording (App\Partner\ShareKit).
 */
class ShareKitController extends Controller
{
    public function show(Request $request): View
    {
        $partner = $request->user()->partnerCode;

        return view('partner.share-kit', [
            'page' => 'share-kit',
            'title' => PartnerMenu::label('share-kit'),
            'partner' => $partner,
            'pageUrl' => PartnerLinks::pageUrl($partner),
            'shortUrl' => PartnerLinks::shortUrl($partner),
            'shortUrlPretty' => PartnerLinks::pretty(PartnerLinks::shortUrl($partner)),
            'qrCode' => PartnerQr::dataUri($partner, 320),
            'messages' => ShareKit::messages($partner),
        ]);
    }

    public function qr(Request $request, string $format): Response
    {
        $partner = $request->user()->partnerCode;

        return $this->download(
            $format === 'svg' ? PartnerQr::svg($partner) : PartnerQr::png($partner),
            $format === 'svg' ? 'image/svg+xml' : 'image/png',
            PartnerQr::filename($partner, $format),
        );
    }

    public function flyer(Request $request): Response
    {
        $partner = $request->user()->partnerCode;

        return $this->download(PartnerPdf::flyer($partner), 'application/pdf', PartnerPdf::flyerFilename($partner));
    }

    private function download(string $contents, string $type, string $filename): Response
    {
        return response($contents, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
