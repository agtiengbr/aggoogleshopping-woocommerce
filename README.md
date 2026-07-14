# aggoogleshopping for WooCommerce

Gera feed RSS Google Shopping (`g:*`) com extensões SmartVitrines (`sv:*`) para `sv:catalog:sync`.

## URL do feed

```
{site_url}/?aggoogleshopping_feed=1
```

Configure essa URL no Dashboard AGTI Analytics (`xml_feed_url`).

## Compatível com

- `g:id`, `g:title`, `g:price`, `g:image_link`, `g:availability`, `g:item_group_id`
- `sv:active`, `sv:quantity`, `sv:allow_backorder`, `sv:available_date`

Alinhe o **Identificador (g:id)** com o plugin SmartVitrines e o `sku_field` do tenant.
