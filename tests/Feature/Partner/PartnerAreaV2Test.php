<?php

namespace Tests\Feature\Partner;

/**
 * The partner area in the portal's new look (AGENCY_WIZARD_V2): every PartnerAreaTest again with the switch on.
 */
class PartnerAreaV2Test extends PartnerAreaTest
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.registration.wizard_v2' => true]);
    }
}
