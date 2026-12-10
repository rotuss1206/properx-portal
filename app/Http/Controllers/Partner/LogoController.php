<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\PartnerCode;
use App\Services\Documents\DocumentVault;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * A partner's uploaded logo, from the private documents disk: for that partner's own logins and
 * for staff who may view partner codes. Everyone else, and a partner without a logo, gets a 404.
 */
class LogoController extends Controller
{
    public function __invoke(Request $request, PartnerCode $partnerCode, DocumentVault $vault): Response
    {
        $user = $request->user();

        $allowed = $user->isStaff()
            ? Gate::forUser($user)->allows('view', $partnerCode)
            : $user->isPartner() && (int) $user->partner_code_id === (int) $partnerCode->getKey();

        abort_unless($allowed && filled($partnerCode->logo_path), Response::HTTP_NOT_FOUND);

        $type = array_search(pathinfo($partnerCode->logo_path, PATHINFO_EXTENSION), config('portal.partner_area.logo.mime_types'), true);

        abort_if($type === false, Response::HTTP_NOT_FOUND);

        return response($vault->read($partnerCode->logo_path), 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'inline; filename="'.strtolower((string) $partnerCode->code).'-logo.'.pathinfo($partnerCode->logo_path, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
