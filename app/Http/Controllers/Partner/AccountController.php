<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Member\ProfileRules;
use App\Models\AuditLog;
use App\Partner\PartnerMenu;
use App\Rules\UsPhone;
use App\Services\Documents\DocumentVault;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * /partner/account: the partner's contact details and logo (shared by all of the partner's
 * logins) and the signed-in person's own password. The partner's name, code and rate are
 * ProPerX's to change; two-factor authentication cannot be turned off.
 */
class AccountController extends Controller
{
    public function show(Request $request): View
    {
        $partner = $request->user()->partnerCode;

        return view('partner.account', [
            'page' => 'account',
            'title' => PartnerMenu::label('account'),
            'partner' => $partner,
            'logoUrl' => $partner->logo_path ? route('partner-logo', $partner).'?v='.md5($partner->logo_path) : null,
            'logoMaxMegabytes' => (int) (config('portal.partner_area.logo.max_kilobytes') / 1024),
            'logins' => $partner->users()->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('details', [
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'string', 'email', 'max:254'],
            'contact_phone' => ['nullable', 'string', 'max:32', new UsPhone],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
        ]);

        // PartnerCodeObserver audits the change (partner_code_updated).
        $request->user()->partnerCode->update($validated);

        return redirect()->route('partner.account')->with('status', 'Contact details saved.');
    }

    /**
     * PNG or JPG, told by the file's bytes. Stored under a random name on the private documents
     * disk and shown only through the signed-in route (partner-logo); the old file is removed.
     */
    public function storeLogo(Request $request, DocumentVault $vault): RedirectResponse
    {
        $types = config('portal.partner_area.logo.mime_types');

        $request->validateWithBag('logo', [
            'logo' => ['required', 'file', 'max:'.config('portal.partner_area.logo.max_kilobytes'), 'mimes:png,jpg,jpeg', 'mimetypes:'.implode(',', array_keys($types))],
        ], ['logo.*' => 'Choose a PNG or JPG image of up to '.(int) (config('portal.partner_area.logo.max_kilobytes') / 1024).' MB.']);

        $file = $request->file('logo');
        $mimeType = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        if (! isset($types[$mimeType]) || @getimagesize($file->getRealPath()) === false) {
            throw ValidationException::withMessages(['logo' => 'This file is not a PNG or JPG image.'])->errorBag('logo');
        }

        $partner = $request->user()->partnerCode;
        $previous = $partner->logo_path;

        $partner->forceFill([
            'logo_path' => $vault->put(config('portal.partner_area.logo.directory'), $types[$mimeType], (string) $file->get(), encrypt: false),
        ])->saveQuietly();

        if ($previous) {
            $vault->delete($previous);
        }

        AuditLog::record('partner_logo_changed', $partner, details: ['change' => 'uploaded']);

        return redirect()->route('partner.account')->with('status', 'Logo uploaded. ProPerX will use it on your page.');
    }

    public function destroyLogo(Request $request, DocumentVault $vault): RedirectResponse
    {
        $partner = $request->user()->partnerCode;

        if ($previous = $partner->logo_path) {
            $partner->forceFill(['logo_path' => null])->saveQuietly();
            $vault->delete($previous);

            AuditLog::record('partner_logo_changed', $partner, details: ['change' => 'removed']);
        }

        return redirect()->route('partner.account')->with('status', 'Logo removed.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('password', ProfileRules::password());
        $user = $request->user();

        // UserObserver audits the change (password_changed).
        $user->forceFill(['password' => $validated['password']])->save();

        // Keeps this session signed in (Fortify's own password controller does the same).
        if ($request->hasSession()) {
            $request->session()->put('password_hash_'.Auth::getDefaultDriver(), $user->getAuthPassword());
        }

        return redirect()->route('partner.account')->with('status', 'Password changed.');
    }
}
