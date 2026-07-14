<?php
defined('ABSPATH') || exit;

final class AGS_Settings
{
    public const OPT_SKU_FIELD = 'aggoogleshopping_sku_field';
    public const OPT_CACHE_TTL = 'aggoogleshopping_cache_ttl';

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
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
    }

    public function add_menu(): void
    {
        add_submenu_page(
            'woocommerce',
            __('Google Shopping Feed', 'aggoogleshopping'),
            __('Google Shopping Feed', 'aggoogleshopping'),
            'manage_woocommerce',
            'aggoogleshopping',
            [$this, 'render_page']
        );
    }

    public function register_settings(): void
    {
        register_setting('aggoogleshopping', self::OPT_SKU_FIELD, [
            'type' => 'string',
            'sanitize_callback' => static function ($v) {
                $v = (string) $v;
                return in_array($v, ['sku', 'id', 'global_unique_id'], true) ? $v : 'sku';
            },
        ]);
        register_setting('aggoogleshopping', self::OPT_CACHE_TTL, [
            'type' => 'integer',
            'sanitize_callback' => static function ($v) {
                return max(0, min(86400, (int) $v));
            },
            'default' => 300,
        ]);
    }

    public function render_page(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $url = AGS_Plugin::feed_url();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('AG Google Shopping Feed', 'aggoogleshopping'); ?></h1>
            <p><?php esc_html_e('Cole esta URL em Configurações → Feed XML do Dashboard AGTI Analytics.', 'aggoogleshopping'); ?></p>
            <p><input type="text" class="large-text" readonly value="<?php echo esc_attr($url); ?>" onclick="this.select();" /></p>
            <form method="post" action="options.php">
                <?php settings_fields('aggoogleshopping'); ?>
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e('Identificador (g:id)', 'aggoogleshopping'); ?></th>
                        <td>
                            <select name="<?php echo esc_attr(self::OPT_SKU_FIELD); ?>">
                                <?php
                                $current = AGS_Plugin::get_sku_field();
                                foreach (['sku' => 'SKU', 'id' => 'ID', 'global_unique_id' => 'GTIN'] as $val => $label) {
                                    printf('<option value="%s"%s>%s</option>', esc_attr($val), selected($current, $val, false), esc_html($label));
                                }
                                ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Cache do feed (segundos)', 'aggoogleshopping'); ?></th>
                        <td><input type="number" min="0" max="86400" name="<?php echo esc_attr(self::OPT_CACHE_TTL); ?>" value="<?php echo esc_attr((string) (int) get_option(self::OPT_CACHE_TTL, 300)); ?>" /></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}
