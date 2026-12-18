<?php

namespace App\Http\Controllers;

use App\Services\Addresses\AddressLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Suggestions under the enrollment's street address field (public/portal/join-address.js). A POST, so
 * addresses stay out of URLs and access logs, and only pages of this site can ask (CSRF).
 */
class AddressSuggestionsController extends Controller
{
    public function __invoke(Request $request, AddressLookup $lookup): JsonResponse
    {
        abort_unless(config('portal.registration.enabled') && $lookup->enabled(), 404);

        $data = $request->validate(['text' => ['required', 'string', 'max:255']]);

        return response()->json(['addresses' => $lookup->suggest($data['text'])]);
    }
}
