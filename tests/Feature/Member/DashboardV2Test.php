<?php

namespace Tests\Feature\Member;

/**
 * The dashboard with its benefits in the portal's new look (AGENCY_WIZARD_V2): every DashboardTest again with the switch on.
 */
class DashboardV2Test extends DashboardTest
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.registration.wizard_v2' => true]);
    }
}
