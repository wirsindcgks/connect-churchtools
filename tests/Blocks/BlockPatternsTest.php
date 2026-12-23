<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Blocks;

use ChurchToolsPlugin\Blocks\BlockPatterns;
use PHPUnit\Framework\TestCase;

final class BlockPatternsTest extends TestCase
{
    public function testEveryUsedAttributeExistsInTheBlock(): void
    {
        $blocks = 0;

        foreach (BlockPatterns::patterns(true) as $pattern) {
            preg_match_all('~<!-- wp:churchtools-plugin/([a-z-]+) (\{.*?\}) /-->~', $pattern['content'], $matches, PREG_SET_ORDER);

            foreach ($matches as [, $name, $json]) {
                $blocks++;
                $block = json_decode((string) file_get_contents(CTP_PLUGIN_DIR . "blocks/{$name}/block.json"), true);

                foreach (array_keys((array) json_decode($json, true)) as $attribute) {
                    if ($attribute === 'align') {
                        $this->assertContains('wide', $block['supports']['align']);
                        continue;
                    }

                    $this->assertArrayHasKey($attribute, $block['attributes'], "{$name}: {$attribute}");
                }
            }
        }

        $this->assertSame(5, $blocks);
    }

    public function testPostsOnlyAppearWhenTheirSyncIsOn(): void
    {
        $off = BlockPatterns::patterns(false)['churchtools-plugin/startseite']['content'];
        $on = BlockPatterns::patterns(true)['churchtools-plugin/startseite']['content'];

        $this->assertStringNotContainsString('post-list', $off);
        $this->assertStringNotContainsString('Neuigkeiten', $off);
        $this->assertStringContainsString('churchtools-plugin/post-list {"limit":3', $on);
        $this->assertStringContainsString('<h2 class="wp-block-heading">Neuigkeiten</h2>', $on);
    }
}
