<?php

/**
 * So viel WP-CLI, wie Cli\Command benutzt: Ausgaben werden mitgeschrieben,
 * error() und halt() brechen wie dort ab - hier mit einer Ausnahme.
 */

declare(strict_types=1);

if (!class_exists('WP_CLI')) {
    final class CtpCliExit extends \RuntimeException
    {
    }

    final class WP_CLI
    {
        /** @var list<array{0: string, 1: string}> */
        public static array $output = [];

        public static function log(string $message): void
        {
            self::$output[] = ['log', $message];
        }

        public static function warning(string $message): void
        {
            self::$output[] = ['warning', $message];
        }

        public static function success(string $message): void
        {
            self::$output[] = ['success', $message];
        }

        public static function error(string $message): void
        {
            self::$output[] = ['error', $message];

            throw new CtpCliExit($message, 1);
        }

        public static function halt(int $code): void
        {
            throw new CtpCliExit('halt', $code);
        }
    }
}
