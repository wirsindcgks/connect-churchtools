<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Sync;

use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Posts\PostSync;
use ChurchToolsPlugin\Sync\ImageSizeBackfill;
use ChurchToolsPlugin\Sync\ImageImport;
use PHPUnit\Framework\TestCase;

final class ImageSizeBackfillTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb']);
    }

    public function testRunLooksForEventGroupAndPostImages(): void
    {
        $wpdb = new class () {
            public string $prefix = 'wp_';
            public string $postmeta = 'wp_postmeta';

            /** @var array<int, mixed> */
            public array $args = [];

            public function prepare(string $sql, ...$args): string
            {
                $this->args = $args;

                return $sql;
            }

            /** @return array<int, string> */
            public function get_col(string $sql): array
            {
                return [];
            }
        };
        $GLOBALS['wpdb'] = $wpdb;

        ImageSizeBackfill::run();

        foreach ([ImageImport::IMAGE_META_KEY, GroupSync::IMAGE_META_KEY, PostSync::IMAGE_META_KEY] as $key) {
            $this->assertContains($key, $wpdb->args);
        }
    }
}
