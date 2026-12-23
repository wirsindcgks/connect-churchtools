<?php

// Konstanten, die das Plugin selbst (churchtools-plugin.php) oder WordPress in
// wp-config.php definiert - PHPStan fuehrt keins von beiden aus.
define('CTP_VERSION', '0.0.0');
define('CTP_PLUGIN_FILE', __DIR__ . '/../churchtools-plugin.php');
define('CTP_PLUGIN_DIR', dirname(__DIR__) . '/');
define('CTP_PLUGIN_URL', 'https://example.org/wp-content/plugins/churchtools-plugin/');

// WP-CLI liegt nicht als Abhaengigkeit vor: so viel, wie Cli\Command benutzt.
if (!class_exists('WP_CLI')) {
    class WP_CLI
    {
        public static function add_command(string $name, string $class): void
        {
        }

        public static function log(string $message): void
        {
        }

        public static function warning(string $message): void
        {
        }

        public static function success(string $message): void
        {
        }

        /** @return never */
        public static function error(string $message): void
        {
            exit(1);
        }

        /** @return never */
        public static function halt(int $code): void
        {
            exit($code);
        }
    }
}
