<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Blocks;

use ChurchToolsPlugin\Blocks\PostListBlock;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Posts\PostSync;
use PHPUnit\Framework\TestCase;

final class PostListBlockTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_set_current_time('2026-10-07 12:00:00');
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true]);
        ctp_test_set_option(PostSync::DATA_OPTION, ['posts' => [
            ['id' => 2, 'title' => 'A', 'group_id' => 44, 'group_name' => 'Seniorenarbeit', 'group_url' => '#', 'expires' => null, 'images' => []],
            ['id' => 1, 'title' => 'B', 'group_id' => 31, 'group_name' => 'Jugend', 'group_url' => '#', 'expires' => null, 'images' => []],
        ]]);
    }

    public function testTheBlockPassesFinderSearchAndPagingOn(): void
    {
        $block = new PostListBlock();
        $with = $block->render(['limit' => 1, 'finder' => true, 'search' => true, 'paging' => true]);
        $without = $block->render(['limit' => 1]);

        foreach (['ctp-groups__finder', 'ctp-events__search-input', 'ctp-posts__load-more'] as $part) {
            $this->assertStringContainsString($part, $with);
            $this->assertStringNotContainsString($part, $without);
        }
    }
}
