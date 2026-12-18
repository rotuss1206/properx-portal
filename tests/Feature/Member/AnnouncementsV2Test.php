<?php

namespace Tests\Feature\Member;

/**
 * News from ProPerX in the portal's new look (AGENCY_WIZARD_V2): every AnnouncementsTest again with the switch on.
 */
class AnnouncementsV2Test extends AnnouncementsTest
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.registration.wizard_v2' => true]);
    }
}
