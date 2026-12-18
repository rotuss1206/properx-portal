<?php

namespace Tests\Feature\Nova;

/**
 * The set-up link pages in the portal's new look (AGENCY_WIZARD_V2, App\Support\PortalLook::joinLayout()):
 * every SendSetupLinkTest again with the switch on; only the layout changes.
 */
class SendSetupLinkV2Test extends SendSetupLinkTest
{
    protected bool $newLook = true;

    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.registration.wizard_v2' => true]);
    }
}
