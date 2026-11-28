<?php
/**
 * Muchat for PrestaShop
 *
 * @author    Muchat
 * @copyright Since 2025 Muchat
 * @license   Proprietary. All rights reserved.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

final class MuchatCatalog
{
    public static function stock($id, $attr, $shop)
    {
        $config = function ($name) use ($shop) {
            return Configuration::get($name, null, null, $shop);
        };
        if (!$config('PS_STOCK_MANAGEMENT')) {
            return true;
        }
        $policy = (int) StockAvailable::outOfStock($id, $shop);
        if (1 === $policy || (2 === $policy && $config('PS_ORDER_OUT_OF_STOCK'))) {
            return true;
        }
        $table = $attr ? 'product_attribute_shop' : 'product_shop';
        $key = $attr ? 'id_product_attribute' : 'id_product';
        $minimum = (int) Db::getInstance()->getValue('SELECT minimal_quantity FROM `'._DB_PREFIX_.$table.'` WHERE id_shop='.(int) $shop.' AND '.$key.'='.(int) ($attr ?: $id), false);

        $quantity = (int) Context::getContext()->shop->id === (int) $shop && Pack::isPack((int) $id)
            ? Pack::getQuantity($id, $attr)
            : StockAvailable::getQuantityAvailableByProduct($id, $attr, $shop);

        return $quantity >= max(1, $minimum);
    }

    public static function guestContext($shop)
    {
        $ctx = Context::getContext();
        $ctx->customer = new Customer();
        $ctx->customer->id_default_group = (int) Configuration::get('PS_UNIDENTIFIED_GROUP');
        $ctx->cart = new Cart();
        $ctx->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
        $ctx->language = new Language((int) Configuration::get('PS_LANG_DEFAULT'));
        $ctx->country = new Country((int) Configuration::get('PS_COUNTRY_DEFAULT'));
        $ctx->cart->id_shop = $shop;
        $ctx->cart->id_currency = $ctx->currency->id;
        $ctx->cart->id_lang = $ctx->language->id;

        return $ctx;
    }

    public static function listing($shop, $after, $limit)
    {
        $rows = Db::getInstance()->executeS('SELECT id_product FROM `'._DB_PREFIX_.'product_shop` WHERE id_shop='.(int) $shop.' AND id_product>'.(int) $after.' ORDER BY id_product LIMIT '.(int) ($limit + 1), true, false);

        return ['ids' => array_map('intval', array_column(array_slice($rows, 0, $limit), 'id_product')), 'more' => count($rows) > $limit];
    }

    public static function pages($shop, $after, $limit)
    {
        $db = Db::getInstance();
        $lang = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $shop);
        $rows = $db->executeS('SELECT c.id_cms,c.id_cms_category,l.meta_title,l.content,l.link_rewrite
            FROM '._DB_PREFIX_.'cms c JOIN '._DB_PREFIX_.'cms_shop s ON s.id_cms=c.id_cms AND s.id_shop='.(int) $shop.'
            JOIN '._DB_PREFIX_.'cms_lang l ON l.id_cms=c.id_cms AND l.id_shop=s.id_shop AND l.id_lang='.$lang.'
            WHERE c.active=1 AND c.indexation=1 AND c.id_cms>'.(int) $after.' ORDER BY c.id_cms LIMIT '.(int) ($limit + 1), true, false);
        $pages = [];
        $categories = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $after = (int) $row['id_cms'];
            $category = (int) $row['id_cms_category'];
            $seen = [];
            while ($category > 0 && !isset($seen[$category])) {
                $seen[$category] = true;
                if (!array_key_exists($category, $categories)) {
                    $categories[$category] = $db->getRow('SELECT c.id_parent FROM '._DB_PREFIX_.'cms_category c
                        JOIN '._DB_PREFIX_.'cms_category_shop s ON s.id_cms_category=c.id_cms_category
                        WHERE c.active=1 AND s.id_shop='.(int) $shop.' AND c.id_cms_category='.$category, false);
                }
                if (!$categories[$category]) {
                    break;
                }
                $category = (int) $categories[$category]['id_parent'];
            }
            if ($category || !trim((string) $row['meta_title'])) {
                continue;
            }
            $html = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', (string) $row['content']);
            $html = preg_replace('~<(?:br\b[^>]*|/(?:p|li|div|h[1-6]|tr))>~i', "\n", $html);
            $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ('' !== $text) {
                $pages[] = ['id' => $after, 'title' => trim($row['meta_title']), 'text' => Tools::substr($text, 0, 150000),
                    'truncated' => Tools::strlen($text) > 150000,
                    'url' => Context::getContext()->link->getCMSLink($after, $row['link_rewrite'], null, $lang, $shop)];
            }
        }
        return ['pages' => $pages, 'after' => $after, 'more' => count($rows) > $limit, 'enabled' => true];
    }

    public static function product($id, $after, $ctx)
    {
        $shop = (int) $ctx->shop->id;
        $lang = (int) $ctx->language->id;
        $p = new Product($id, false, $lang, $shop);
        if (!Validate::isLoadedObject($p) || !$p->isAssociatedToShop($shop) || !$p->active || 'none' === $p->visibility || !$p->checkAccess(0)) {
            return ['id' => $id, 'removed' => true];
        }
        $show = (bool) $p->show_price && Group::getCurrent()->show_prices
            && (!Configuration::get('PS_CATALOG_MODE') || Configuration::get('PS_CATALOG_MODE_WITH_PRICES'));
        $orderable = $show && $p->available_for_order && !Configuration::get('PS_CATALOG_MODE');
        $offer = function ($attr, $sku, $minimum) use ($p, $show, $orderable, $ctx, $shop, $lang) {
            $precision = (int) $ctx->currency->precision;
            $tax = PS_TAX_EXC !== (int) Product::getTaxCalculationMethod(0);
            $price = function ($discount) use ($p, $attr, $tax, $precision, $minimum, $ctx) {
                $specific = null;
                $value = Product::getPriceStatic($p->id, $tax, $attr ?: null, 6, null, false, $discount, max(1, $minimum), false, null, null, null, $specific, true, true, $ctx);

                return number_format(Tools::ps_round($value, $precision), $precision, '.', '');
            };

            $stock = self::stock($p->id, $attr, $shop);
            Db::getInstance()->execute('INSERT IGNORE INTO `'._DB_PREFIX_.'muchat_stock` VALUES ('.(int) $shop.','.(int) $p->id.','.(int) $attr.','.(int) $stock.')');

            return [
                'id' => (int) $attr, 'sku' => (string) $sku, 'price' => $show ? $price(true) : null, 'regular_price' => $show ? $price(false) : null,
                'available' => (bool) ($orderable && $stock),
                'url' => $ctx->link->getProductLink($p, null, null, null, $lang, $shop, $attr ?: null),
            ];
        };
        $variants = Db::getInstance()->executeS('SELECT pa.id_product_attribute,pa.reference,s.minimal_quantity FROM `'._DB_PREFIX_.'product_attribute` pa JOIN `'._DB_PREFIX_.'product_attribute_shop` s ON s.id_product_attribute=pa.id_product_attribute AND s.id_shop='.$shop.' WHERE pa.id_product='.(int) $id.' AND pa.id_product_attribute>'.(int) $after.' ORDER BY pa.id_product_attribute LIMIT 51', true, false);
        $offers = [];
        foreach (array_slice($variants, 0, 50) as $v) {
            $attr = (int) $v['id_product_attribute'];
            $row = $offer($attr, $v['reference'], (int) $v['minimal_quantity']);
            $row['attributes'] = [];
            $groups = $p->getAttributesGroups($lang, $attr);
            $labels = [];
            foreach ($groups as $attribute) {
                $labels[] = $attribute['public_group_name'] ?: $attribute['group_name'];
            }
            $counts = array_count_values($labels);
            foreach ($groups as $i => $attribute) {
                $label = $labels[$i];
                if ($counts[$label] > 1) {
                    $label .= ' ['.(int) $attribute['id_attribute_group'].']';
                }
                $row['attributes'][$label] = $attribute['attribute_name'];
            }
            $row['attributes'] = (object) $row['attributes'];
            $offers[] = $row;
        }
        if (!$after && !$offers) {
            $row = $offer(0, $p->reference, (int) $p->minimal_quantity);
            $row['attributes'] = new stdClass();
            $offers[] = $row;
        }
        $result = ['id' => $id, 'offers' => $offers, 'next' => count($variants) > 50 ? (int) end($offers)['id'] : null];
        if ($after) {
            return $result;
        }
        $images = [];
        foreach ($p->getImages($lang) as $image) {
            $url = $ctx->link->getImageLink($p->link_rewrite, $image['id_image']);
            if ($image['cover']) {
                array_unshift($images, $url);
            } else {
                $images[] = $url;
            }
        }
        $next = Db::getInstance()->getValue('SELECT MIN(boundary) FROM (SELECT `from` boundary FROM `'._DB_PREFIX_.'specific_price` WHERE id_product IN (0,'.(int) $id.') AND id_shop IN (0,'.$shop.') UNION ALL SELECT DATE_ADD(`to`, INTERVAL 1 SECOND) FROM `'._DB_PREFIX_.'specific_price` WHERE id_product IN (0,'.(int) $id.') AND id_shop IN (0,'.$shop.') AND `to` > "1000-01-01") bounds WHERE boundary > "'.pSQL(date('Y-m-d H:i:s')).'"', false);
        $categories = [];
        foreach (Product::getProductCategoriesFull($id, $lang) as $category) {
            $cat = new Category($category['id_category'], $lang, $shop);
            if ($cat->active && $cat->checkAccess(0)) {
                $categories[] = implode(' > ', array_reverse(array_column($cat->getParentsCategories($lang), 'name')));
            }
        }

        return $result + [
            'name' => $p->name, 'description' => $p->description, 'short_description' => $p->description_short,
            'brand' => Manufacturer::getNameById($p->id_manufacturer) ?: '', 'categories' => $categories,
            'features' => Product::getFrontFeaturesStatic($lang, $id), 'sku' => (string) $p->reference,
            'url' => $ctx->link->getProductLink($p), 'images' => $images, 'currency' => $ctx->currency->iso_code,
            'next_price_change' => $next ? (new DateTimeImmutable($next, new DateTimeZone(Configuration::get('PS_TIMEZONE'))))->format(DATE_ATOM) : null,
        ];
    }
}
