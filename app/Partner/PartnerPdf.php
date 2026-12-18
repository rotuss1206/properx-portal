<?php

namespace App\Partner;

use App\Models\PartnerCode;
use App\Support\HealthEnrollment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

/**
 * The partner area's PDFs, drawn with the hardened dompdf (config/dompdf.php) from our own Blade
 * templates only: the monthly report and the one-page flyer. A partner's uploaded logo is never
 * put into a PDF (platform rule: no supplied images in dompdf); the flyer names the partner in type.
 * Nothing is stored: each PDF is built for the request and streamed.
 */
final class PartnerPdf
{
    /**
     * @param  array{key: string, label: string, opted_in: int, joined: int}  $month
     */
    public static function report(PartnerCode $partner, array $month, PartnerResults $results): string
    {
        return self::render('pdf.partner-report', [
            'partner' => $partner,
            'month' => $month,
            'totals' => $results->counts,
            'healthEnrollment' => (bool) config('portal.partner_area.health_enrollment'),
            'healthStatus' => HealthEnrollment::forPartners(),
            'optIns' => (bool) config('portal.partner_area.opt_ins'),
            'generatedOn' => now(config('portal.schedule_timezone'))->format('F j, Y'),
        ]);
    }

    public static function flyer(PartnerCode $partner): string
    {
        return self::render('pdf.partner-flyer', [
            'partner' => $partner,
            'qrCode' => PartnerQr::dataUri($partner, 600),
            'shortUrl' => PartnerLinks::pretty(PartnerLinks::shortUrl($partner)),
            'rate' => config('portal.partner_area.rate'),
            'publicRates' => config('portal.partner_area.public_rates'),
        ]);
    }

    public static function reportFilename(PartnerCode $partner, string $month): string
    {
        return 'ProPerX-'.PartnerLinks::slug($partner).'-report-'.$month.'.pdf';
    }

    public static function flyerFilename(PartnerCode $partner): string
    {
        return 'ProPerX-'.PartnerLinks::slug($partner).'-flyer.pdf';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function render(string $view, array $data): string
    {
        // The container's storage is reset on every deploy (see CertificateGeneratorService).
        File::ensureDirectoryExists(config('dompdf.options.font_cache'));

        return Pdf::loadView($view, $data + [
            'fontPath' => fn (string $file) => str_replace('\\', '/', config('dompdf.options.chroot').'/fonts/'.$file),
            'logoImage' => 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('views/pdf/images/logo-color.png'))),
        ])->setPaper('letter', 'portrait')->output();
    }
}
