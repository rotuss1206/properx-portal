<?php

namespace Tests\Feature\Member;

/**
 * "License copy needed" in the portal's new look (AGENCY_WIZARD_V2): every LicenseCopyNoticeTest again with the switch on,
 * the principal's people table and its filter included.
 */
class LicenseCopyNoticeV2Test extends LicenseCopyNoticeTest
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.registration.wizard_v2' => true]);
    }
}
