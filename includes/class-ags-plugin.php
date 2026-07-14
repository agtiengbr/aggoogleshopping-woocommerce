<?php
defined('ABSPATH') || exit;

final class AGS_Plugin
{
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
    }

    public static function get_sku_field(): string
    {
        $field = (string) get_option(AGS_Settings::OPT_SKU_FIELD, 'sku');
        $field = apply_filters('aggoogleshopping_sku_field', $field);
        return in_array($field, ['sku', 'id', 'global_unique_id'], true) ? $field : 'sku';
    }

    public static function feed_url(): string
    {
        return home_url('/?aggoogleshopping_feed=1');
    }
}
