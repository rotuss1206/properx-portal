<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Intake\PartnerOptInIntake;
use App\Services\ServiceAccount;
use App\Services\StaffAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opt-ins from SmartMode CRM, where agents who say "Yes, keep me in the loop" on a partner's page
 * are kept: SmartMode posts each one here and the partner sees it (PartnerOptInIntake, the same
 * rows as POST /api/intake/partner-opt-in). Off (404) until SMARTMODE_WEBHOOK_SECRET is set.
 *
 * SmartMode cannot sign a body, so the call carries a shared secret in a header
 * ("Authorization: Bearer ..." or "X-Webhook-Secret"), never in the address. JSON or form fields;
 * which field holds what is configured in portal.smartmode.fields. Failures name fields only.
 */
class SmartModeWebhookController extends Controller
{
    private const SOURCE = 'smartmode_opt_in';

    public function __invoke(Request $request, PartnerOptInIntake $optIns, ServiceAccount $serviceAccounts): JsonResponse
    {
        $secret = (string) config('portal.smartmode.secret');

        abort_if($secret === '', Response::HTTP_NOT_FOUND);

        $given = (string) ($request->bearerToken() ?? $request->header('X-Webhook-Secret'));

        if ($given === '' || ! hash_equals($secret, $given)) {
            StaffAlerts::integrationRefused(self::SOURCE, 'signature');

            return response()->json(['error' => 'Unauthorized.'], Response::HTTP_UNAUTHORIZED);
        }

        $data = $this->mapped($request->all());

        $validator = Validator::make($data, [
            'partner_code' => ['required', 'string', 'max:50'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'first_name' => ['required_without:last_name', 'nullable', 'string', 'max:255'],
            'last_name' => ['required_without:first_name', 'nullable', 'string', 'max:255'],
            'opted_in_at' => ['nullable', 'date'],
            'entry_id' => ['nullable', 'string', 'max:20'],
        ]);

        if ($validator->fails()) {
            StaffAlerts::integrationRefused(self::SOURCE, 'validation', $validator->errors()->keys());

            return response()->json(['message' => 'Validation failed.', 'fields' => $validator->errors()->keys()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $serviceAccount = $serviceAccounts->user();

        if ($serviceAccount === null || ! $serviceAccount->checkPermissionTo('members.intake.create')) {
            Log::critical('SmartMode opt-in cannot be recorded: no API Service account with the intake permission.');

            return response()->json(['error' => 'Service account unavailable.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        Auth::setUser($serviceAccount);

        $validated = $validator->validated();

        return response()->json($optIns->handle([
            'partner_code' => $validated['partner_code'],
            'email' => $validated['email'],
            'first_name' => (string) ($validated['first_name'] ?? ''),
            'last_name' => (string) ($validated['last_name'] ?? ''),
            'opted_in_at' => $validated['opted_in_at'] ?? null,
            'entry_id' => $validated['entry_id'] ?? null,
        ], $serviceAccount));
    }

    /**
     * SmartMode's payload in the portal's terms: per value the first configured name that is
     * present; a single "name" is split into first and last when those are missing.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, string|null>
     */
    private function mapped(array $payload): array
    {
        $pick = function (string $key) use ($payload): ?string {
            foreach ((array) config("portal.smartmode.fields.{$key}", []) as $name) {
                $value = Arr::get($payload, $name);

                if (is_scalar($value) && trim((string) $value) !== '') {
                    return trim((string) $value);
                }
            }

            return null;
        };

        $first = $pick('first_name');
        $last = $pick('last_name');

        if ($first === null && $last === null && ($name = $pick('name')) !== null) {
            $first = Str::contains($name, ' ') ? Str::beforeLast($name, ' ') : $name;
            $last = Str::contains($name, ' ') ? Str::afterLast($name, ' ') : null;
        }

        $id = $pick('id');

        return [
            'partner_code' => $pick('partner_code'),
            'email' => $pick('email'),
            'first_name' => $first,
            'last_name' => $last,
            'opted_in_at' => $pick('opted_in_at'),
            // The column holds 20 characters; a longer id is not needed to tell repeats apart.
            'entry_id' => $id !== null && strlen($id) <= 20 ? $id : null,
        ];
    }
}
