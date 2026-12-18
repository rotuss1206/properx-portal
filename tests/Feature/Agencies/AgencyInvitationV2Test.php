<?php

namespace Tests\Feature\Agencies;

/**
 * The invitation pages in the portal's new look (AGENCY_WIZARD_V2, App\Support\PortalLook::joinLayout()):
 * every AgencyInvitationTest again with the switch on; only the layout changes.
 */
class AgencyInvitationV2Test extends AgencyInvitationTest
{
    protected bool $newLook = true;

    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.registration.wizard_v2' => true]);
    }
}
