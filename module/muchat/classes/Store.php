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

final class MuchatStore
{
    public static function install()
    {
        foreach ([
            'shop' => 'id_shop INT UNSIGNED PRIMARY KEY, site_id CHAR(36) NOT NULL, settings MEDIUMTEXT NOT NULL, pending TEXT, generation BIGINT UNSIGNED NOT NULL DEFAULT 1',
            'queue' => 'id_shop INT UNSIGNED NOT NULL, id_product INT UNSIGNED NOT NULL, revision BIGINT UNSIGNED NOT NULL DEFAULT 1, pending TINYINT NOT NULL DEFAULT 1, PRIMARY KEY (id_shop,id_product), KEY ready (id_shop,pending,id_product)',
            'stock' => 'id_shop INT UNSIGNED NOT NULL, id_product INT UNSIGNED NOT NULL, id_attribute INT UNSIGNED NOT NULL, available TINYINT NOT NULL, PRIMARY KEY (id_shop,id_product,id_attribute)',
        ] as $name => $columns) {
            if (!Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `'._DB_PREFIX_.'muchat_'.$name.'` ('.$columns.') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4')) {
                return false;
            }
        }

        return true;
    }

    public static function row($shop)
    {
        return Db::getInstance()->getRow('SELECT * FROM `'._DB_PREFIX_.'muchat_shop` WHERE id_shop='.(int) $shop, false);
    }

    public static function ensure($shop)
    {
        $row = self::row($shop);
        if (!$row) {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
            $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
            $id = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
            Db::getInstance()->execute('INSERT IGNORE INTO `'._DB_PREFIX_.'muchat_shop` (id_shop,site_id,settings) VALUES ('.(int) $shop.",'".$id."','{}')");
            $row = self::row($shop);
        }

        return $row;
    }

    public static function save($shop, $column, array $value)
    {
        if (!in_array($column, ['settings', 'pending'], true)) {
            throw new InvalidArgumentException();
        }
        if (!Db::getInstance()->update('muchat_shop', [$column => pSQL(json_encode($value), true)], 'id_shop='.(int) $shop)) {
            throw new RuntimeException('Could not save module settings.');
        }
    }

    // Widget preferences and rotated connection credentials share the same per-shop row.
    public static function mergeSettings($shop, array $changes, $requireConnection = false)
    {
        $db = Db::getInstance();
        if (!$db->execute('START TRANSACTION')) {
            throw new RuntimeException('Could not lock module settings.');
        }
        try {
            // getValue/getRow add LIMIT automatically, which must precede FOR UPDATE.
            $rows = $db->executeS('SELECT settings FROM `'._DB_PREFIX_.'muchat_shop` WHERE id_shop='.(int) $shop.' FOR UPDATE', true, false);
            $settings = $rows ? json_decode($rows[0]['settings'], true) : null;
            if (!is_array($settings) || ($requireConnection && empty($settings['connection_id']))) {
                throw new RuntimeException('Shop connection unavailable.');
            }
            $settings = array_replace($settings, $changes) + ['widget_enabled' => true];
            self::save($shop, 'settings', $settings);
            if (!$db->execute('COMMIT')) {
                throw new RuntimeException('Could not commit module settings.');
            }

            return $settings;
        } catch (Throwable $error) {
            $db->execute('ROLLBACK');
            throw $error;
        }
    }

    public static function mark($shop, $product)
    {
        if ($product > 0) {
            Db::getInstance()->execute('INSERT INTO `'._DB_PREFIX_.'muchat_queue` (id_shop,id_product) VALUES ('.(int) $shop.','.(int) $product.') ON DUPLICATE KEY UPDATE revision=revision+1,pending=1');
        }
    }

    public static function markChanged($product, $stock = null, $shopId = 0)
    {
        $shops = Db::getInstance()->executeS('SELECT id_shop,settings FROM `'._DB_PREFIX_.'muchat_shop`', true, false);
        foreach ($shops ?: [] as $row) {
            if (empty(json_decode($row['settings'], true)['connection_id'])) {
                continue;
            }
            $shop = (int) $row['id_shop'];
            if (null !== $stock && $shopId && $shop !== $shopId) {
                $group = new ShopGroup(Shop::getGroupFromShop($shopId));
                if (!$group->share_stock || (int) $group->id !== (int) Shop::getGroupFromShop($shop)) {
                    continue;
                }
            }
            if (null === $stock) {
                self::mark($shop, $product);
                continue;
            }
            $attr = (int) $stock;
            // A component can remain in stock while a pack requiring several units sells out.
            $packs = Db::getInstance()->executeS('SELECT DISTINCT id_product_pack FROM `'._DB_PREFIX_.'pack` WHERE id_product_item='.(int) $product.' AND id_product_attribute_item IN (0,'.$attr.')', true, false);
            foreach ($packs ?: [] as $pack) {
                self::mark($shop, (int) $pack['id_product_pack']);
            }
            $where = 'id_shop='.$shop.' AND id_product='.(int) $product.' AND id_attribute='.$attr;
            $before = Db::getInstance()->getValue('SELECT available FROM `'._DB_PREFIX_.'muchat_stock` WHERE '.$where, false);
            $available = MuchatCatalog::stock($product, $attr, $shop);
            if (false !== $before && (bool) $before === $available) {
                continue;
            }
            self::mark($shop, $product);
            Db::getInstance()->execute('INSERT INTO `'._DB_PREFIX_.'muchat_stock` VALUES ('.$shop.','.(int) $product.','.$attr.','.(int) $available.') ON DUPLICATE KEY UPDATE available=VALUES(available)');
        }
    }

    public static function invalidate()
    {
        Db::getInstance()->execute('UPDATE `'._DB_PREFIX_.'muchat_shop` SET generation=generation+1');
    }

    public static function seal($value)
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($value, 'aes-256-gcm', hash('sha256', _COOKIE_KEY_, true), OPENSSL_RAW_DATA, $iv, $tag);

        return base64_encode($iv.$tag.$cipher);
    }

    public static function open($value)
    {
        $raw = base64_decode($value, true);

        return openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', _COOKIE_KEY_, true), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    }

    public static function remote($path, array $params)
    {
        $base = getenv('MUCHAT_API_BASE') ?: 'https://api.mu.chat';
        $curl = curl_init(rtrim($base, '/').'/v2/prestashop/'.$path);
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($params), CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        $result = json_decode((string) $body, true);
        if (200 !== $status || !is_array($result)) {
            throw new RuntimeException('Muchat connection unavailable.', (int) $status);
        }

        return $result;
    }
}
