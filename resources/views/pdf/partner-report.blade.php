{{--
    A partner's monthly report (App\Partner\PartnerPdf::report): the month's counts and the totals
    to date. Counts only: no agent or member is named. Our own template and data only; no dollar
    amounts (compensation is never printed here).
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $partner->partner_name }} · {{ $month['label'] }}</title>
    <style>
        @page { margin: 54pt 54pt 60pt; }
        {{-- Fonts load from inside the dompdf chroot (resources/views/pdf). --}}
        @font-face { font-family: 'PPX Open Sans'; font-style: normal; font-weight: normal; src: url('{{ $fontPath('OpenSans-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'PPX Poppins'; font-style: normal; font-weight: normal; src: url('{{ $fontPath('Poppins-SemiBold.ttf') }}') format('truetype'); }
        body { margin: 0; color: #2a3340; font-family: 'PPX Open Sans', sans-serif; font-size: 10.5pt; line-height: 1.45; }
        h1, h2, .value { font-family: 'PPX Poppins', sans-serif; font-weight: normal; color: #0a2d4b; }
        .logo { width: 150pt; }
        .head { width: 100%; border-collapse: collapse; margin-bottom: 22pt; }
        .head td { vertical-align: middle; padding: 0; }
        .head .meta { text-align: right; color: #5f7185; font-size: 9pt; }
        h1 { margin: 0 0 2pt; font-size: 20pt; }
        .sub { margin: 0 0 18pt; color: #5f7185; }
        .counts { width: 100%; border-collapse: separate; border-spacing: 0; margin: 0 0 22pt; }
        .counts td { width: {{ round(100 / (1 + (int) $optIns + (int) $healthEnrollment), 1) }}%; padding: 12pt 14pt; border: 1pt solid #e2e8f0; vertical-align: top; }
        .eyebrow { color: #5f7185; font-size: 8pt; letter-spacing: 0.6pt; text-transform: uppercase; }
        .value { font-size: 22pt; line-height: 1.2; }
        .total { color: #5f7185; font-size: 9pt; }
        .foot { margin-top: 22pt; padding-top: 10pt; border-top: 1pt solid #e2e8f0; color: #5f7185; font-size: 8.5pt; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td><img class="logo" src="{{ $logoImage }}" alt="ProPerX Alliance"></td>
            <td class="meta">Partner report<br>Prepared {{ $generatedOn }}</td>
        </tr>
    </table>

    <h1>{{ $month['label'] }}</h1>
    <p class="sub">{{ $partner->partner_name }} · Partner code {{ $partner->code }}</p>

    <table class="counts">
        <tr>
            @if ($optIns)
                <td>
                    <div class="eyebrow">Opted in</div>
                    <div class="value">{{ number_format($month['opted_in']) }}</div>
                    <div class="total">{{ number_format($totals['opted_in']['total']) }} to date</div>
                </td>
            @endif
            <td>
                <div class="eyebrow">Joined as members</div>
                <div class="value">{{ number_format($month['joined']) }}</div>
                <div class="total">{{ number_format($totals['joined']['total']) }} to date</div>
            </td>
            @if ($healthEnrollment)
                <td>
                    <div class="eyebrow">Enrolled in group health</div>
                    <div class="value">{{ $totals['enrolled']['total'] }}</div>
                    <div class="total">to date</div>
                </td>
            @endif
        </tr>
    </table>

    <p class="foot">
        Counts of agents who {{ $optIns ? 'opted in or joined' : 'joined' }} through your link, QR code or partner code. To protect agents' privacy, names and member details are not included.
        @if ($healthEnrollment)
            Group health enrollment is a count to date of your members who enrolled; a small number is shown only as "fewer than". Coverage starts January 1, 2027.
        @else
            Group health enrollment is not counted in this report. {{ $healthStatus['note'] }}
        @endif
        Questions: {{ config('portal.partner_area.support_phone') }} · {{ config('portal.partner_area.support_email') }}.
        ProPerX Alliance is a registered Ohio 501(c)(6) nonprofit trade association.
    </p>
</body>
</html>
