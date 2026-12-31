<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\PrivacyPolicy;
use PHPUnit\Framework\TestCase;

/** Der Vorschlag nennt nur, was die Website wirklich tut. */
final class PrivacyPolicyMapLinkTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
    }

    public function testNamesGoogleOnlyWithTheMapLink(): void
    {
        $this->assertStringNotContainsString('Google', PrivacyPolicy::text());

        ctp_test_set_option('ctp_settings', ['map_link_enabled' => true]);

        $this->assertStringContainsString('Google', PrivacyPolicy::text());
    }
}
