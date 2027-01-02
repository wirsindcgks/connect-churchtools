<?php

declare(strict_types=1);

namespace ChurchToolsPlugin;

use ChurchToolsPlugin\Admin\GroupsTab;
use ChurchToolsPlugin\Admin\PostsTab;
use ChurchToolsPlugin\Admin\PrivacyPolicy;
use ChurchToolsPlugin\Admin\SettingsAjax;
use ChurchToolsPlugin\Admin\SettingsPage;
use ChurchToolsPlugin\Admin\SetupChecklist;
use ChurchToolsPlugin\Admin\SiteHealth;
use ChurchToolsPlugin\Admin\SyncHealthNotice;
use ChurchToolsPlugin\Admin\TemplateVersionNotice;
use ChurchToolsPlugin\Blocks\BlockPatterns;
use ChurchToolsPlugin\Blocks\EventListBlock;
use ChurchToolsPlugin\Blocks\GroupListBlock;
use ChurchToolsPlugin\Blocks\PostListBlock;
use ChurchToolsPlugin\Cli\Command;
use ChurchToolsPlugin\Db\Installer;
use ChurchToolsPlugin\Frontend\Assets;
use ChurchToolsPlugin\Frontend\CardImage;
use ChurchToolsPlugin\Frontend\DetailSitemaps;
use ChurchToolsPlugin\Frontend\EventDetailPage;
use ChurchToolsPlugin\Frontend\EventFeed;
use ChurchToolsPlugin\Frontend\EventIcs;
use ChurchToolsPlugin\Frontend\EventSitemap;
use ChurchToolsPlugin\Frontend\EventsEndpoint;
use ChurchToolsPlugin\Frontend\GroupDetailPage;
use ChurchToolsPlugin\Frontend\PostDetailPage;
use ChurchToolsPlugin\Frontend\Shortcode;
use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Integrations\WpBakeryIntegration;
use ChurchToolsPlugin\Posts\PostSync;
use ChurchToolsPlugin\Sync\ImageSizeBackfill;
use ChurchToolsPlugin\Sync\RetentionCleanup;
use ChurchToolsPlugin\Sync\SyncEngine;
use ChurchToolsPlugin\Update\GitHubUpdateChecker;

final class Plugin
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
    }

    public function init(): void
    {
        load_plugin_textdomain(
            'churchtools-plugin',
            false,
            dirname(plugin_basename(CTP_PLUGIN_FILE)) . '/languages'
        );

        Installer::maybeUpgrade();
        Installer::registerHooks();

        if (is_admin()) {
            (new SettingsPage())->register();
            (new SettingsAjax())->register();
            (new SetupChecklist())->register();
            (new GroupsTab())->register();
            (new PostsTab())->register();
            (new SyncHealthNotice())->register();
            (new PrivacyPolicy())->register();
            (new TemplateVersionNotice())->register();
        }

        // Ausserhalb von is_admin(): Der woechentliche Zustands-Check laeuft per Cron.
        (new SiteHealth())->register();

        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('churchtools', Command::class);
        }

        (new Shortcode())->register();
        (new Assets())->register();
        (new EventsEndpoint())->register();
        (new EventListBlock())->register();
        (new GroupListBlock())->register();
        (new PostListBlock())->register();
        (new BlockPatterns())->register();
        (new WpBakeryIntegration())->register();

        EventDetailPage::registerHooks();
        GroupDetailPage::registerHooks();
        PostDetailPage::registerHooks();
        EventSitemap::registerHooks();
        DetailSitemaps::registerHooks();
        EventIcs::registerHooks();
        EventFeed::registerHooks();
        CardImage::registerHooks();
        SyncEngine::registerHooks();
        GroupSync::registerHooks();
        PostSync::registerHooks();
        RetentionCleanup::registerHooks();
        ImageSizeBackfill::registerHooks();
        GitHubUpdateChecker::register();
    }
}
