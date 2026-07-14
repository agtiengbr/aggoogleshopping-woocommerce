<?php
defined('ABSPATH') || exit;

final class AGS_Plugin
{
    public const OPT_SKU_FIELD = 'aggoogleshopping_sku_field';
    public const OPT_FEED_TOKEN = 'aggoogleshopping_feed_token';
    public const OPT_CRON_HOUR = 'aggoogleshopping_cron_hour';
    public const OPT_LAST_GENERATED = 'aggoogleshopping_last_generated';

    public const CRON_HOOK = 'aggoogleshopping_feed_cron_tick';

    /** @var self|null */
    private static $instance = null;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function init(): void
    {
        AGS_Settings::instance()->init();
        AGS_Feed::instance()->init();
        add_action(self::CRON_HOOK, [self::class, 'maybe_run_scheduled_generation']);
        add_action('init', [self::class, 'ensure_cron_scheduled']);
    }

    public static function activate(): void
    {
        self::ensure_feed_token();
        if (get_option(self::OPT_SKU_FIELD, null) === null) {
            update_option(self::OPT_SKU_FIELD, 'sku');
        }
        if (get_option(self::OPT_CRON_HOUR, null) === null) {
            update_option(self::OPT_CRON_HOUR, 3);
        }
        if (get_option(self::OPT_LAST_GENERATED, null) === null) {
            update_option(self::OPT_LAST_GENERATED, '');
        }
        self::ensure_feed_directory();
        self::ensure_cron_scheduled();
    }

    public static function deactivate(): void
    {
        $timestamp = wp_next_scheduled(self::CRON_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::CRON_HOOK);
        }
    }

    public static function get_sku_field(): string
    {
        $field = (string) get_option(self::OPT_SKU_FIELD, 'sku');
        $field = apply_filters('aggoogleshopping_sku_field', $field);
        return in_array($field, ['sku', 'id', 'global_unique_id'], true) ? $field : 'sku';
    }

    public static function get_cron_hour(): int
    {
        return max(0, min(23, (int) get_option(self::OPT_CRON_HOUR, 3)));
    }

    public static function get_feed_token(): string
    {
        self::ensure_feed_token();
        return (string) get_option(self::OPT_FEED_TOKEN, '');
    }

    public static function ensure_feed_token(): void
    {
        if ((string) get_option(self::OPT_FEED_TOKEN, '') !== '') {
            return;
        }
        update_option(self::OPT_FEED_TOKEN, self::generate_token());
    }

    public static function generate_token(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function rotate_token(): string
    {
        $token = self::generate_token();
        update_option(self::OPT_FEED_TOKEN, $token);
        return $token;
    }

    public static function validate_feed_token(?string $token): bool
    {
        $expected = self::get_feed_token();
        if ($expected === '' || $token === null || $token === '') {
            return false;
        }
        return hash_equals($expected, $token);
    }

    public static function feed_url(): string
    {
        return add_query_arg(
            [
                'aggoogleshopping_feed' => '1',
                'token' => self::get_feed_token(),
            ],
            home_url('/')
        );
    }

    public static function get_feed_directory(): string
    {
        $upload = wp_upload_dir();
        $base = is_array($upload) && !empty($upload['basedir'])
            ? (string) $upload['basedir']
            : WP_CONTENT_DIR . '/uploads';
        return trailingslashit($base) . 'aggoogleshopping';
    }

    public static function get_feed_file_path(): string
    {
        return self::get_feed_directory() . '/feed.xml';
    }

    public static function ensure_feed_directory(): bool
    {
        $dir = self::get_feed_directory();
        if (is_dir($dir)) {
            return true;
        }
        return wp_mkdir_p($dir);
    }

    /**
     * @throws \RuntimeException
     */
    public static function regenerate_feed(): int
    {
        @set_time_limit(0);
        self::ensure_feed_directory();
        $xml = AGS_Feed::instance()->build_xml();
        $path = self::get_feed_file_path();
        if (file_put_contents($path, $xml) === false) {
            throw new \RuntimeException('Cannot write feed file.');
        }
        $tz = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC');
        $stamp = (new \DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
        update_option(self::OPT_LAST_GENERATED, $stamp);
        return substr_count($xml, '<item>');
    }

    public static function ensure_cron_scheduled(): void
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK);
        }
    }

    public static function maybe_run_scheduled_generation(): void
    {
        $cron_hour = self::get_cron_hour();
        // Hora local da loja (timezone WP), equivalente ao date('G') do PrestaShop.
        $tz = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC');
        $now = new \DateTimeImmutable('now', $tz);
        $current_hour = (int) $now->format('G');
        $today = $now->format('Y-m-d');
        $last = (string) get_option(self::OPT_LAST_GENERATED, '');

        if ($current_hour !== $cron_hour) {
            return;
        }
        if ($last !== '' && strpos($last, $today) === 0) {
            return;
        }

        try {
            self::regenerate_feed();
        } catch (\Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('[aggoogleshopping] Cron feed failed: ' . $e->getMessage());
            }
        }
    }
}
