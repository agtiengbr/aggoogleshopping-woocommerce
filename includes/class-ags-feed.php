<?php
defined('ABSPATH') || exit;

/**
 * Feed RSS Google Shopping com extensões sv:* — mesmo modelo do módulo PrestaShop.
 */
final class AGS_Feed
{
    public const NS_G = 'http://base.google.com/ns/1.0';
    public const NS_SV = 'https://smartvitrines.com/ns/feed/1.0';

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
        add_action('template_redirect', [$this, 'maybe_serve'], 0);
    }

    public function maybe_serve(): void
    {
        if (!isset($_GET['aggoogleshopping_feed'])) {
            return;
        }

        $token = isset($_GET['token']) ? (string) wp_unslash($_GET['token']) : '';
        if (!AGS_Plugin::validate_feed_token($token)) {
            status_header(401);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'unauthorized';
            exit;
        }

        $path = AGS_Plugin::get_feed_file_path();
        if (!is_file($path)) {
            try {
                AGS_Plugin::regenerate_feed();
            } catch (\Throwable $e) {
                status_header(503);
                header('Content-Type: text/plain; charset=utf-8');
                echo 'Feed unavailable';
                exit;
            }
        }

        if (!is_file($path)) {
            status_header(503);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Feed unavailable';
            exit;
        }

        header('Content-Type: application/xml; charset=UTF-8');
        header('Cache-Control: public, max-age=3600');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        readfile($path);
        exit;
    }

    public function build_xml(): string
    {
        $sku_field = AGS_Plugin::get_sku_field();
        $currency = get_woocommerce_currency();
        $site_title = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $site_link = home_url('/');

        $xml = new \DOMDocument('1.0', 'UTF-8');
        $xml->formatOutput = true;
        $rss = $xml->createElement('rss');
        $rss->setAttribute('version', '2.0');
        $rss->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:g', self::NS_G);
        $rss->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:sv', self::NS_SV);
        $xml->appendChild($rss);

        $channel = $xml->createElement('channel');
        $rss->appendChild($channel);
        $channel->appendChild($xml->createElement('title', $site_title));
        $channel->appendChild($xml->createElement('link', $site_link));
        $channel->appendChild($xml->createElement('description', 'Google Shopping product feed'));
        $channel->appendChild($xml->createElement('lastBuildDate', gmdate(DATE_RSS)));

        $page = 1;
        do {
            $products = wc_get_products([
                'status' => 'publish',
                'limit' => 100,
                'page' => $page,
                'orderby' => 'ID',
                'order' => 'ASC',
                'return' => 'objects',
            ]);
            if ($products === []) {
                break;
            }
            foreach ($products as $product) {
                if (!$product instanceof \WC_Product) {
                    continue;
                }
                if ($product->is_type('variable')) {
                    foreach ($product->get_children() as $child_id) {
                        $variation = wc_get_product($child_id);
                        if ($variation instanceof \WC_Product_Variation && $variation->get_status() === 'publish') {
                            $this->append_item($xml, $channel, $variation, $sku_field, $currency, $product);
                        }
                    }
                    continue;
                }
                if ($product->is_type('simple') || $product->is_type('external')) {
                    $this->append_item($xml, $channel, $product, $sku_field, $currency, null);
                }
            }
            ++$page;
        } while (count($products) === 100);

        return (string) $xml->saveXML();
    }

    /**
     * @param \WC_Product                $product
     * @param \WC_Product|null           $parent
     */
    private function append_item(
        \DOMDocument $xml,
        \DOMElement $channel,
        $product,
        string $sku_field,
        string $currency,
        $parent
    ): void {
        $g_id = $this->resolve_id($product, $sku_field);
        if ($g_id === '') {
            return;
        }

        $price = (float) $product->get_price();
        if ($price <= 0) {
            return;
        }

        $availability = $this->resolve_availability($product);
        $item = $xml->createElement('item');
        $channel->appendChild($item);

        $this->append_g($xml, $item, 'id', $g_id);
        $this->append_g($xml, $item, 'item_group_id', $this->resolve_item_group_id($product, $parent));
        $this->append_g($xml, $item, 'title', $this->build_title($product, $parent));
        $description = $this->clean_text(wp_strip_all_tags((string) ($product->get_short_description() ?: $product->get_description())));
        if ($description === '' && $parent instanceof \WC_Product) {
            $description = $this->clean_text(wp_strip_all_tags((string) ($parent->get_short_description() ?: $parent->get_description())));
        }
        if ($description !== '') {
            $this->append_g($xml, $item, 'description', $description);
        }
        $this->append_g($xml, $item, 'link', (string) get_permalink($product->get_id()));
        $image = wp_get_attachment_url($product->get_image_id());
        if ((!is_string($image) || $image === '') && $parent instanceof \WC_Product) {
            $image = wp_get_attachment_url($parent->get_image_id());
        }
        if (is_string($image) && $image !== '') {
            $this->append_g($xml, $item, 'image_link', $image);
        }
        $this->append_g($xml, $item, 'availability', $availability['availability']);
        $this->append_g($xml, $item, 'price', number_format($price, 2, '.', '') . ' ' . $currency);
        $this->append_g($xml, $item, 'condition', 'new');

        $brand = $this->resolve_brand($product, $parent);
        if ($brand !== '') {
            $this->append_g($xml, $item, 'brand', $brand);
        }

        $gtin = $this->resolve_gtin($product);
        if ($gtin !== '') {
            $this->append_g($xml, $item, 'gtin', $gtin);
        }

        $this->append_sv($xml, $item, 'active', $availability['active'] ? '1' : '0');
        $this->append_sv($xml, $item, 'quantity', (string) $availability['quantity']);
        $this->append_sv($xml, $item, 'allow_backorder', $availability['allow_backorder'] ? '1' : '0');
        $this->append_sv($xml, $item, 'in_stock', $availability['in_stock'] ? '1' : '0');
        if ($availability['available_date'] !== null) {
            $this->append_sv($xml, $item, 'available_date', $availability['available_date']);
        }
    }

    /**
     * @param \WC_Product $product
     * @return array{availability:string,in_stock:bool,active:bool,quantity:int,allow_backorder:bool,available_date:?string}
     */
    private function resolve_availability($product): array
    {
        $published = $product->get_status() === 'publish';
        $purchasable = $product->is_purchasable();
        $active = $published && $purchasable;
        $qty = $product->managing_stock()
            ? max(0, (int) $product->get_stock_quantity())
            : ($product->is_in_stock() ? 1 : 0);
        $allow_backorder = $product->backorders_allowed();

        $available_date = null;
        $raw = $product->get_meta('_sv_available_date', true);
        if (is_string($raw) && $raw !== '' && $raw !== '0000-00-00') {
            $ts = strtotime($raw);
            if ($ts !== false) {
                $available_date = gmdate(DATE_ATOM, $ts);
            }
        }

        if (!$published || !$purchasable) {
            return [
                'availability' => 'out_of_stock',
                'in_stock' => false,
                'active' => false,
                'quantity' => $qty,
                'allow_backorder' => $allow_backorder,
                'available_date' => $available_date,
            ];
        }

        if ($available_date !== null && strtotime($available_date) > time()) {
            return [
                'availability' => 'preorder',
                'in_stock' => true,
                'active' => true,
                'quantity' => $qty,
                'allow_backorder' => $allow_backorder,
                'available_date' => $available_date,
            ];
        }

        if ($product->is_in_stock() && $product->get_stock_status() !== 'onbackorder') {
            return [
                'availability' => 'in_stock',
                'in_stock' => true,
                'active' => true,
                'quantity' => $qty,
                'allow_backorder' => $allow_backorder,
                'available_date' => $available_date,
            ];
        }

        if ($allow_backorder || $product->get_stock_status() === 'onbackorder') {
            return [
                'availability' => 'backorder',
                'in_stock' => true,
                'active' => true,
                'quantity' => $qty,
                'allow_backorder' => true,
                'available_date' => $available_date,
            ];
        }

        return [
            'availability' => 'out_of_stock',
            'in_stock' => false,
            'active' => true,
            'quantity' => $qty,
            'allow_backorder' => false,
            'available_date' => $available_date,
        ];
    }

    /** @param \WC_Product $product */
    private function resolve_id($product, string $sku_field): string
    {
        switch ($sku_field) {
            case 'id':
                return (string) $product->get_id();
            case 'global_unique_id':
                return trim((string) $product->get_global_unique_id());
            case 'sku':
            default:
                $sku = trim((string) $product->get_sku());
                return $sku !== '' ? $sku : (string) $product->get_id();
        }
    }

    /**
     * @param \WC_Product      $product
     * @param \WC_Product|null $parent
     */
    private function resolve_item_group_id($product, $parent): string
    {
        if ($parent instanceof \WC_Product) {
            $parent_sku = trim((string) $parent->get_sku());
            return $parent_sku !== '' ? $parent_sku : (string) $parent->get_id();
        }
        $sku = trim((string) $product->get_sku());
        return $sku !== '' ? $sku : (string) $product->get_id();
    }

    /**
     * @param \WC_Product      $product
     * @param \WC_Product|null $parent
     */
    private function build_title($product, $parent): string
    {
        $name = $this->clean_text((string) $product->get_name());
        if (!$product instanceof \WC_Product_Variation) {
            return $name;
        }
        $attrs = $product->get_attribute_summary();
        if (is_string($attrs) && $attrs !== '') {
            return $this->clean_text($name . ' ' . $attrs);
        }
        return $name;
    }

    /**
     * @param \WC_Product      $product
     * @param \WC_Product|null $parent
     */
    private function resolve_brand($product, $parent): string
    {
        foreach ([$product, $parent] as $candidate) {
            if (!$candidate instanceof \WC_Product) {
                continue;
            }
            $id = $candidate->get_id();
            foreach (['product_brand', 'pwb-brand', 'pa_brand', 'pa_marca'] as $tax) {
                if (!taxonomy_exists($tax)) {
                    continue;
                }
                $terms = get_the_terms($id, $tax);
                if (is_array($terms) && $terms !== [] && !is_wp_error($terms)) {
                    return $this->clean_text((string) $terms[0]->name);
                }
            }
            $attr = $candidate->get_attribute('brand');
            if (is_string($attr) && $attr !== '') {
                return $this->clean_text($attr);
            }
        }
        return '';
    }

    /** @param \WC_Product $product */
    private function resolve_gtin($product): string
    {
        $gtin = trim((string) $product->get_global_unique_id());
        if ($gtin !== '') {
            return $gtin;
        }
        foreach (['_global_unique_id', '_gtin', '_ean', '_wpm_gtin_code'] as $meta) {
            $val = $product->get_meta($meta, true);
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
        }
        return '';
    }

    private function clean_text(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        return trim($text);
    }

    private function append_g(\DOMDocument $xml, \DOMElement $item, string $local, string $value): void
    {
        $el = $xml->createElementNS(self::NS_G, 'g:' . $local);
        $el->appendChild($xml->createTextNode($value));
        $item->appendChild($el);
    }

    private function append_sv(\DOMDocument $xml, \DOMElement $item, string $local, string $value): void
    {
        $el = $xml->createElementNS(self::NS_SV, 'sv:' . $local);
        $el->appendChild($xml->createTextNode($value));
        $item->appendChild($el);
    }
}
