<?php
/**
 * Plugin Name:       AG Google Shopping Feed
 * Plugin URI:        https://analytics.agti.eng.br
 * Description:       Google Shopping feed (g:*) with SmartVitrines extensions (sv:*), token-protected URL, and scheduled regeneration — same model as the PrestaShop module.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            AGTI
 * Text Domain:       aggoogleshopping
 * Domain Path:       /languages
 * WC requires at least: 8.0
 *
 * @package AG_Google_Shopping
 */

defined('ABSPATH') || exit;

define('AGGOOGLESHOPPING_VERSION', '1.0.0');
define('AGGOOGLESHOPPING_FILE', __FILE__);
define('AGGOOGLESHOPPING_PATH', plugin_dir_path(__FILE__));

require_once AGGOOGLESHOPPING_PATH . 'includes/class-ags-plugin.php';
require_once AGGOOGLESHOPPING_PATH . 'includes/class-ags-settings.php';
require_once AGGOOGLESHOPPING_PATH . 'includes/class-ags-feed.php';

register_activation_hook(__FILE__, ['AGS_Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['AGS_Plugin', 'deactivate']);

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', AGGOOGLESHOPPING_FILE, true);
    }
});

add_action('plugins_loaded', static function (): void {
    load_plugin_textdomain(
        'aggoogleshopping',
        false,
        dirname(plugin_basename(AGGOOGLESHOPPING_FILE)) . '/languages'
    );

    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>' . esc_html__('AG Google Shopping Feed requires WooCommerce to be active.', 'aggoogleshopping') . '</p></div>';
        });
        return;
    }
    AGS_Plugin::instance()->init();
});
