<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\PrivacyPolicy;
use PHPUnit\Framework\TestCase;

/** Der Vorschlag nennt nur, was die Website wirklich tut. */
final class PrivacyPolicyGroupPlacesTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
    }

    public function testNamesTheMeetingPlaceOnlyWhenItIsShown(): void
    {
        $this->assertStringNotContainsString('Treffpunkt', PrivacyPolicy::text());

        ctp_test_set_option('ctp_group_settings', ['show_places' => true]);

        $this->assertStringContainsString('Treffpunkt', PrivacyPolicy::text());
    }
}
