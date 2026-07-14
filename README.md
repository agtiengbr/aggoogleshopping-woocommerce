# AG Google Shopping Feed (WooCommerce)

Companion do SmartVitrines — **mesmo modelo** do módulo PrestaShop `aggoogleshopping`.

## Recursos

- XML Google Shopping (`g:id`, `g:availability`, `g:price`, `g:description`, `g:brand`, `g:gtin`, …)
- Campos extras `sv:*` (`active`, `quantity`, `allow_backorder`, `in_stock`, `available_date`)
- **Token na URL** — obrigatório; rotacionável no painel
- Regeneração manual + regeneração diária (hora configurável / WP-Cron)
- Feed em disco (`wp-content/uploads/aggoogleshopping/feed.xml`)

## Requisitos

- WordPress 6.0+
- WooCommerce 8.0+
- PHP 7.4+

## Instalação

1. Instale/ative o plugin
2. **WooCommerce → Google Shopping Feed**
3. Copie a **URL do feed** (já inclui `token=…`) para o Dashboard AGTI Analytics (`xml_feed_url`)
4. Alinhe o campo ID/SKU com o tenant SmartVitrines

## URL

```
https://sua-loja/?aggoogleshopping_feed=1&token=SEU_TOKEN
```

Sem token válido → HTTP **401** `unauthorized`.
