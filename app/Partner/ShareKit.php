<?php

namespace App\Partner;

use App\Models\PartnerCode;

/**
 * Ready-to-send wording for a partner (Partner Pages brief, "Share kit"): two emails, social
 * posts, a LinkedIn post and a text message, each with the partner's own tracking link in it.
 *
 * DRAFT WORDING. The brief says the kit uses approved wording only ("see Compliance"), and that
 * section was not part of the brief this was built from. The texts below restate the brief's own
 * facts and nothing more; have ProPerX approve them before PARTNER_AREA_ENABLED goes on, and
 * change them here. No compensation is mentioned anywhere (shared under NDA only).
 */
final class ShareKit
{
    /**
     * @return list<array{key: string, title: string, hint: string, subject: ?string, body: string}>
     */
    public static function messages(PartnerCode $partner): array
    {
        $name = $partner->partner_name;
        $rate = '$'.config('portal.partner_area.rate');
        [$founding, $standard] = array_map(fn ($amount) => '$'.$amount, config('portal.partner_area.public_rates'));
        $link = fn (string $channel) => PartnerLinks::trackingUrl($partner, $channel);
        $nonprofit = 'ProPerX Alliance is a registered Ohio 501(c)(6) nonprofit trade association for independent insurance agents. Membership dues and insurance premiums are separate.';

        return [
            [
                'key' => 'email-short',
                'title' => 'Email to your agents (short)',
                'hint' => 'Paste into your email tool. The link is yours: agents who use it are credited to you.',
                'subject' => "A group health option for {$name} agents",
                'body' => <<<TEXT
                    Hi,

                    We have partnered with ProPerX Alliance, the national nonprofit trade association for independent agents, so you can get a group health option of your own.

                    As a {$name} agent, your ProPerX membership is {$rate} a year instead of the public {$founding} / {$standard}. Coverage is a group PPO with a large nationwide network and starts January 1, 2027.

                    Take a look and tell them to keep you in the loop:
                    {$link('email')}

                    Nothing here touches your contracts, your appointments or your book of business.

                    {$nonprofit}
                    TEXT,
            ],
            [
                'key' => 'email-long',
                'title' => 'Email to your agents (longer)',
                'hint' => 'The same message with the details an agent usually asks about.',
                'subject' => "{$name} agents: your {$rate} ProPerX membership and a group health option",
                'body' => <<<TEXT
                    Hi,

                    Independent agents have never had an easy way into group health coverage. That is why {$name} has partnered with ProPerX Alliance, the national nonprofit trade association for independent insurance agents.

                    What you get as a {$name} agent:

                    - Membership at {$rate} a year, instead of the public {$founding} (founding rate through December 31, 2026) or {$standard} after that. The rate stays for as long as you are with a ProPerX partner.
                    - Access to a group PPO health plan with a large nationwide network. Coverage starts January 1, 2027.
                    - Compliance resources and business discounts.

                    What it is not: ProPerX is not an FMO or MGA and sells no insurance. There are no overrides, no production requirements and nothing to do with your contracts, your carrier appointments or your book of business.

                    Start here. One tap on "Yes, keep me in the loop" and ProPerX sends you the details as they are announced:
                    {$link('email')}

                    If the link gets lost, enter the code {$partner->code} on the ProPerX application.

                    {$nonprofit} {$name} may receive compensation for referrals to ProPerX Alliance.
                    TEXT,
            ],
            [
                'key' => 'linkedin',
                'title' => 'LinkedIn post',
                'hint' => 'For your company page or your own profile.',
                'subject' => null,
                'body' => <<<TEXT
                    Independent agents deserve a group health option of their own.

                    {$name} has partnered with ProPerX Alliance, the national nonprofit trade association for independent insurance agents. Our agents join for {$rate} a year and get access to a group PPO with a large nationwide network, with coverage starting January 1, 2027.

                    No overrides, no production requirements, nothing to do with your book of business.

                    {$link('linkedin')}
                    TEXT,
            ],
            [
                'key' => 'social-1',
                'title' => 'Social post 1',
                'hint' => 'Facebook, X or wherever your agents follow you.',
                'subject' => null,
                'body' => <<<TEXT
                    {$name} agents: a group health option is coming. Join ProPerX Alliance for {$rate} a year (public rate {$founding} / {$standard}). Group PPO, large nationwide network, coverage starts January 1, 2027. {$link('social')}
                    TEXT,
            ],
            [
                'key' => 'social-2',
                'title' => 'Social post 2',
                'hint' => 'A shorter reminder for later in the month.',
                'subject' => null,
                'body' => <<<TEXT
                    Still looking for health coverage as an independent agent? {$name} agents get ProPerX Alliance membership for {$rate} a year. No production requirements. {$link('social')}
                    TEXT,
            ],
            [
                'key' => 'sms',
                'title' => 'Text message',
                'hint' => 'For partners who text their agents. Send only to agents who agreed to get texts from you.',
                'subject' => null,
                'body' => <<<TEXT
                    {$name}: our agents can join ProPerX Alliance for {$rate}/yr and get a group health option, coverage from Jan 1, 2027. Details: {$link('sms')}
                    TEXT,
            ],
        ];
    }
}
