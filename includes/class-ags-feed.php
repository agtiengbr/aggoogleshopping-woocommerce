<?php
defined('ABSPATH') || exit;

/**
 * Gera RSS Google Shopping com extensões sv:* para CatalogPurchasabilityPolicy.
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
        // template_redirect: WooCommerce já está pronto (em init cedo o query de produtos falha).
        add_action('template_redirect', [$this, 'maybe_serve'], 0);
    }

    public function maybe_serve(): void
    {
        if (!isset($_GET['aggoogleshopping_feed'])) {
            return;
        }
        $ttl = (int) get_option(AGS_Settings::OPT_CACHE_TTL, 300);
        $cache_key = 'ags_feed_xml_v1_' . AGS_Plugin::get_sku_field();
        $xml = $ttl > 0 ? get_transient($cache_key) : false;
        if (!is_string($xml) || $xml === '') {
            $xml = $this->build_xml();
            // Não cacheia feed vazio (bootstrap / timing).
            if ($ttl > 0 && str_contains($xml, '<g:id>')) {
                set_transient($cache_key, $xml, $ttl);
            }
        }
        nocache_headers();
        header('Content-Type: application/xml; charset=UTF-8');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $xml;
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
        $channel->appendChild($xml->createElement('description', 'AGTI / SmartVitrines product feed'));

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
                            $this->append_item($xml, $channel, $variation, $sku_field, $currency, (string) $product->get_id());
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
     * @param \WC_Product $product
     */
    private function append_item(\DOMDocument $xml, \DOMElement $channel, $product, string $sku_field, string $currency, ?string $group_id): void
    {
        $g_id = $this->resolve_id($product, $sku_field);
        if ($g_id === '') {
            return;
        }

        $item = $xml->createElement('item');
        $channel->appendChild($item);

        $this->append_g($xml, $item, 'id', $g_id);
        if ($group_id !== null && $group_id !== '') {
            $this->append_g($xml, $item, 'item_group_id', $group_id);
        }
        $this->append_g($xml, $item, 'title', $product->get_name());
        $this->append_g($xml, $item, 'link', get_permalink($product->get_id()));
        $image = wp_get_attachment_url($product->get_image_id());
        if (is_string($image) && $image !== '') {
            $this->append_g($xml, $item, 'image_link', $image);
        }
        $price = (float) $product->get_price();
        $this->append_g($xml, $item, 'price', number_format($price, 2, '.', '') . ' ' . $currency);
        $this->append_g($xml, $item, 'availability', $this->map_availability($product));

        $active = $product->get_status() === 'publish' && $product->is_purchasable();
        $this->append_sv($xml, $item, 'active', $active ? '1' : '0');
        if ($product->managing_stock()) {
            $this->append_sv($xml, $item, 'quantity', (string) max(0, (int) $product->get_stock_quantity()));
        }
        $allow_backorder = $product->backorders_allowed();
        $this->append_sv($xml, $item, 'allow_backorder', $allow_backorder ? '1' : '0');
        $available_date = $product->get_meta('_sv_available_date', true);
        if (is_string($available_date) && $available_date !== '') {
            $this->append_sv($xml, $item, 'available_date', $available_date);
        }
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

    /** @param \WC_Product $product */
    private function map_availability($product): string
    {
        $status = $product->get_stock_status();
        if ($status === 'instock') {
            return 'in_stock';
        }
        if ($status === 'onbackorder') {
            return 'backorder';
        }
        return 'out_of_stock';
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
