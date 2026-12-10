{{--
    The partner's one-page flyer for meetings and events (App\Partner\PartnerPdf::flyer): the
    partner's name in type (an uploaded logo is never drawn by dompdf), the member rate and the QR
    code to its page. Wording restates the Partner Pages brief; see App\Partner\ShareKit (draft
    until ProPerX approves it).
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $partner->partner_name }} · ProPerX Alliance</title>
    <style>
        @page { margin: 0; }
        @font-face { font-family: 'PPX Open Sans'; font-style: normal; font-weight: normal; src: url('{{ $fontPath('OpenSans-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'PPX Poppins'; font-style: normal; font-weight: normal; src: url('{{ $fontPath('Poppins-SemiBold.ttf') }}') format('truetype'); }
        body { margin: 0; color: #2a3340; font-family: 'PPX Open Sans', sans-serif; font-size: 12pt; line-height: 1.45; }
        .band { padding: 40pt 54pt 34pt; background: #0a2d4b; color: #ffffff; }
        .band .for { color: #ffd24d; font-size: 10pt; letter-spacing: 1pt; text-transform: uppercase; }
        .band h1 { margin: 8pt 0 10pt; color: #ffffff; font-family: 'PPX Poppins', sans-serif; font-size: 27pt; font-weight: normal; line-height: 1.2; }
        .band p { margin: 0; color: #d6e2f0; font-size: 13pt; }
        .main { padding: 30pt 54pt 0; }
        .price { margin: 0 0 20pt; font-family: 'PPX Poppins', sans-serif; font-size: 16pt; color: #0a2d4b; }
        .price .old { color: #5f7185; text-decoration: line-through; }
        .cols { width: 100%; border-collapse: collapse; }
        .cols td { vertical-align: top; padding: 0; }
        .points { padding-right: 26pt; }
        .points h2 { margin: 0 0 3pt; font-family: 'PPX Poppins', sans-serif; font-size: 12.5pt; font-weight: normal; color: #0a2d4b; }
        .points p { margin: 0 0 14pt; }
        .scan { width: 190pt; text-align: center; }
        .scan img { width: 180pt; height: 180pt; border: 1pt solid #e2e8f0; }
        .scan .url { margin: 8pt 0 2pt; font-family: 'PPX Poppins', sans-serif; font-size: 13pt; color: #0a2d4b; }
        .scan .code { margin: 0; color: #5f7185; font-size: 10pt; }
        .foot { position: absolute; left: 54pt; right: 54pt; bottom: 36pt; padding-top: 12pt; border-top: 1pt solid #e2e8f0; color: #5f7185; font-size: 8.5pt; }
        .foot img { width: 120pt; margin-bottom: 8pt; }
    </style>
</head>
<body>
    <div class="band">
        <div class="for">For {{ $partner->partner_name }} agents</div>
        <h1>A group health option for independent agents</h1>
        <p>Group PPO · Large nationwide network · Coverage starts January 1, 2027</p>
    </div>

    <div class="main">
        <p class="price">Your ProPerX membership: ${{ $rate }} a year <span class="old">${{ $publicRates[0] }} / ${{ $publicRates[1] }}</span></p>

        <table class="cols">
            <tr>
                <td class="points">
                    <h2>Group health coverage</h2>
                    <p>A group PPO with a large nationwide network, open to ProPerX members. Coverage starts January 1, 2027.</p>
                    <h2>More for your business</h2>
                    <p>Compliance resources and business discounts come with your membership.</p>
                    <h2>Your business stays yours</h2>
                    <p>No overrides, no production requirements, nothing to do with your contracts, your carrier appointments or your book of business.</p>
                </td>
                <td class="scan">
                    <img src="{{ $qrCode }}" alt="">
                    <p class="url">{{ $shortUrl }}</p>
                    <p class="code">or enter the code {{ $partner->code }} when you apply</p>
                </td>
            </tr>
        </table>
    </div>

    <div class="foot">
        <img src="{{ $logoImage }}" alt="ProPerX Alliance"><br>
        ProPerX Alliance is a registered Ohio 501(c)(6) nonprofit trade association for independent insurance agents. It is not an FMO or MGA and sells no insurance.
        Membership dues and insurance premiums are separate. {{ $partner->partner_name }} may receive compensation for referrals to ProPerX Alliance.
    </div>
</body>
</html>
