<?php
defined('ABSPATH') || exit;

final class AGS_Settings
{
    /** @var self|null */
    private static $instance = null;

    /** @var list<string> */
    private $notices = [];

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
        add_action('admin_init', [$this, 'handle_actions']);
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

    public function handle_actions(): void
    {
        if (!is_admin() || !current_user_can('manage_woocommerce')) {
            return;
        }
        if (!isset($_GET['page']) || $_GET['page'] !== 'aggoogleshopping') {
            return;
        }

        // Regeneração agendada também ao abrir o BO (paridade PrestaShop).
        AGS_Plugin::maybe_run_scheduled_generation();

        if (!isset($_POST['ags_action'])) {
            return;
        }
        check_admin_referer('aggoogleshopping_admin');

        $action = sanitize_key((string) wp_unslash($_POST['ags_action']));

        if ($action === 'save') {
            $sku = isset($_POST['sku_field']) ? sanitize_text_field(wp_unslash((string) $_POST['sku_field'])) : 'sku';
            if (!in_array($sku, ['sku', 'id', 'global_unique_id'], true)) {
                $sku = 'sku';
            }
            $hour = isset($_POST['cron_hour']) ? (int) $_POST['cron_hour'] : 3;
            update_option(AGS_Plugin::OPT_SKU_FIELD, $sku);
            update_option(AGS_Plugin::OPT_CRON_HOUR, max(0, min(23, $hour)));
            $this->notices[] = ['success', __('Settings saved.', 'aggoogleshopping')];
            return;
        }

        if ($action === 'regenerate') {
            try {
                $count = AGS_Plugin::regenerate_feed();
                $this->notices[] = [
                    'success',
                    sprintf(
                        /* translators: %d: number of products in the feed */
                        __('Feed regenerated with %d products.', 'aggoogleshopping'),
                        $count
                    ),
                ];
            } catch (\Throwable $e) {
                $this->notices[] = [
                    'error',
                    __('Error regenerating feed: ', 'aggoogleshopping') . $e->getMessage(),
                ];
            }
            return;
        }

        if ($action === 'rotate') {
            AGS_Plugin::rotate_token();
            $this->notices[] = [
                'success',
                __('Token rotated. Update the URL in SmartVitrines / AGTI Analytics Dashboard.', 'aggoogleshopping'),
            ];
        }
    }

    public function render_page(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        AGS_Plugin::ensure_feed_token();
        $url = AGS_Plugin::feed_url();
        $token = AGS_Plugin::get_feed_token();
        $token_preview = $token !== '' ? substr($token, 0, 8) . '…' : '—';
        $last = (string) get_option(AGS_Plugin::OPT_LAST_GENERATED, '');
        if ($last === '') {
            $last = __('Never', 'aggoogleshopping');
        }
        $sku = AGS_Plugin::get_sku_field();
        $hour = AGS_Plugin::get_cron_hour();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('AG Google Shopping Feed', 'aggoogleshopping'); ?></h1>

            <?php foreach ($this->notices as [$type, $message]) : ?>
                <div class="notice notice-<?php echo esc_attr($type); ?> is-dismissible"><p><?php echo esc_html($message); ?></p></div>
            <?php endforeach; ?>

            <form method="post">
                <?php wp_nonce_field('aggoogleshopping_admin'); ?>
                <input type="hidden" name="ags_action" value="save" />
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="ags_sku_field"><?php esc_html_e('Feed ID/SKU field', 'aggoogleshopping'); ?></label></th>
                        <td>
                            <select name="sku_field" id="ags_sku_field">
                                <?php
                                $options = [
                                    'sku' => __('SKU (reference)', 'aggoogleshopping'),
                                    'global_unique_id' => __('GTIN / global unique ID', 'aggoogleshopping'),
                                    'id' => __('Internal WooCommerce ID', 'aggoogleshopping'),
                                ];
                                foreach ($options as $val => $label) {
                                    printf(
                                        '<option value="%s"%s>%s</option>',
                                        esc_attr($val),
                                        selected($sku, $val, false),
                                        esc_html($label)
                                    );
                                }
                                ?>
                            </select>
                            <p class="description"><?php esc_html_e('Must match the SmartVitrines tenant sku_field.', 'aggoogleshopping'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="ags_cron_hour"><?php esc_html_e('Cron hour (0–23)', 'aggoogleshopping'); ?></label></th>
                        <td>
                            <input type="number" min="0" max="23" name="cron_hour" id="ags_cron_hour" value="<?php echo esc_attr((string) $hour); ?>" class="small-text" />
                            <p class="description"><?php esc_html_e('Daily feed regeneration (WP-Cron hourly tick + when opening this screen).', 'aggoogleshopping'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(__('Save', 'aggoogleshopping')); ?>
            </form>

            <hr />

            <h2><?php esc_html_e('Google Shopping feed', 'aggoogleshopping'); ?></h2>
            <p><strong><?php esc_html_e('Feed URL (copy to SmartVitrines / AGTI Analytics Dashboard):', 'aggoogleshopping'); ?></strong></p>
            <p><input type="text" class="large-text code" readonly value="<?php echo esc_attr($url); ?>" onclick="this.select();" /></p>
            <p>
                <?php esc_html_e('Last generated:', 'aggoogleshopping'); ?>
                <strong><?php echo esc_html($last); ?></strong><br />
                <?php esc_html_e('Token (prefix):', 'aggoogleshopping'); ?>
                <code><?php echo esc_html($token_preview); ?></code>
            </p>

            <form method="post" style="display:inline-block;margin-right:8px;">
                <?php wp_nonce_field('aggoogleshopping_admin'); ?>
                <input type="hidden" name="ags_action" value="regenerate" />
                <?php submit_button(__('Regenerate feed now', 'aggoogleshopping'), 'primary', 'submit', false); ?>
            </form>
            <form method="post" style="display:inline-block;" onsubmit="return confirm('<?php echo esc_js(__('Rotate token? The old URL will stop working.', 'aggoogleshopping')); ?>');">
                <?php wp_nonce_field('aggoogleshopping_admin'); ?>
                <input type="hidden" name="ags_action" value="rotate" />
                <?php submit_button(__('Rotate token', 'aggoogleshopping'), 'secondary', 'submit', false); ?>
            </form>

            <p class="description" style="margin-top:1.5rem;">
                <?php esc_html_e('Paste this URL in Settings → XML feed in the AGTI Analytics Dashboard.', 'aggoogleshopping'); ?>
            </p>
        </div>
        <?php
    }
}
