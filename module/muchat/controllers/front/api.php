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
class MuchatApiModuleFrontController extends ModuleFrontController
{
    public $ajax = true;

    public function postProcess()
    {
        header('Content-Type: application/json');
        header('Cache-Control: private, no-store');
        try {
            if ('POST' !== $_SERVER['REQUEST_METHOD']) {
                $this->reply(405, []);
            }
            $body = file_get_contents('php://input', false, null, 0, 32769);
            $input = json_decode($body, true);
            if (!is_array($input) || strlen($body) > 32768) {
                $this->reply(400, []);
            }
            $shop = (int) $this->context->shop->id;
            $row = MuchatStore::row($shop);
            $settings = json_decode($row['settings'] ?? '{}', true);
            $op = $input['op'] ?? '';
            $key = $_SERVER['HTTP_X_MUCHAT_KEY'] ?? '';
            $scope = in_array($op, ['orderLookup','orderHealth'], true) ? 'orders' : 'catalog';
            $expected = $settings[$scope] ?? '';
            if ('disconnect' === $op) {
                $expected = empty($settings['identity']) ? '' : hash('sha256', MuchatStore::open($settings['identity']));
            }
            if ('verify' === $op) {
                $wrapped = json_decode($row['pending'] ?? '{}', true);
                $pending = isset($wrapped['sealed']) ? json_decode(MuchatStore::open($wrapped['sealed']), true) : [];
                $expected = ($pending['expires'] ?? 0) >= time() ? hash('sha256', $pending['catalog']) : '';
            }
            if (!$this->module->active || !$key || !$expected || !hash_equals($expected, hash('sha256', $key))) {
                $this->reply(401, []);
            }
            $limit = max(1, min(50, (int) ($input['limit'] ?? 50)));
            $after = max(0, (int) ($input['after'] ?? 0));
            switch ($op) {
                case 'disconnect':
                    MuchatStore::save($shop, 'settings', []);
                    MuchatStore::save($shop, 'pending', []);
                    $this->reply(200, ['ok' => true]);
                    break;
                case 'verify':
                case 'capabilities':
                    $this->reply(200, ['version' => 1, 'site_id' => $row['site_id'], 'shop_id' => $shop, 'generation' => (int) $row['generation'],
                        'locale' => (new Language((int) Configuration::get('PS_LANG_DEFAULT')))->iso_code,
                        'widget_enabled' => !empty($settings['widget_enabled']), 'identity_enabled' => $settings['identity_enabled'] ?? true,
                        'country' => Country::getIsoById((int) Configuration::get('PS_COUNTRY_DEFAULT')),
                        'currency' => (new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT')))->iso_code, 'search_products' => true, 'track_order' => true, 'public_cms_pages' => true]);
                    break;
                case 'orderHealth':
                    $this->reply(200, ['shop_id' => $shop, 'site_id' => $row['site_id'], 'ok' => true]);
                    break;
                case 'pages':
                    $this->reply(200, MuchatCatalog::pages($shop, $after, min(5, $limit)));
                    break;
                case 'catalog':
                    $this->reply(200, MuchatCatalog::listing($shop, $after, $limit));
                    break;
                case 'changes':
                    $rows = Db::getInstance()->executeS('SELECT id_product AS id,revision FROM `'._DB_PREFIX_.'muchat_queue` WHERE id_shop='.$shop.' AND pending=1 ORDER BY id_product LIMIT '.$limit, true, false);
                    $public = [];
                    foreach (['PS_LANG_DEFAULT', 'PS_CURRENCY_DEFAULT', 'PS_COUNTRY_DEFAULT', 'PS_UNIDENTIFIED_GROUP', 'PS_TAX', 'PS_CATALOG_MODE', 'PS_CATALOG_MODE_WITH_PRICES', 'PS_STOCK_MANAGEMENT', 'PS_ORDER_OUT_OF_STOCK', 'PS_PACK_STOCK_TYPE'] as $name) {
                        $public[$name] = Configuration::get($name, null, null, $shop);
                    }
                    $guest = new Group((int) $public['PS_UNIDENTIFIED_GROUP']);
                    $public['show_prices'] = (int) $guest->show_prices;
                    $public['tax_display'] = (int) $guest->price_display_method;
                    $currency = new Currency((int) $public['PS_CURRENCY_DEFAULT']);
                    $public['currency'] = $currency->iso_code;
                    $public['precision'] = (int) $currency->precision;
                    // Keep the 1.1.0 worker's capability alias during rolling upgrades.
                    $this->reply(200, ['public_cms_pages' => true, 'cms_enabled' => true, 'country' => Country::getIsoById((int) $public['PS_COUNTRY_DEFAULT']), 'public_context' => hash('sha256', json_encode($public)), 'currency' => $currency->iso_code, 'changes' => $rows, 'widget_enabled' => !empty($settings['widget_enabled']), 'generation' => (int) $row['generation']]);
                    break;
                case 'products':
                    $ids = $input['ids'] ?? null;
                    if (!is_array($ids) || !$ids || count($ids) > 50 || ($after && 1 !== count($ids))) {
                        $this->reply(400, []);
                    }
                    $ctx = MuchatCatalog::guestContext($shop);
                    $items = [];
                    foreach ($ids as $id) {
                        if (!is_int($id) || $id <= 0) {
                            $this->reply(400, []);
                        }
                        $items[] = MuchatCatalog::product($id, $after, $ctx);
                    }
                    $this->reply(200, ['products' => $items]);
                    break;
                case 'ack':
                    $changes = $input['changes'] ?? null;
                    if (!is_array($changes) || count($changes) > 50) {
                        $this->reply(400, []);
                    }
                    foreach ($changes as $item) {
                        if (!is_array($item) || !isset($item['id'], $item['revision'])) {
                            $this->reply(400, []);
                        }
                        Db::getInstance()->execute('UPDATE `'._DB_PREFIX_.'muchat_queue` SET pending=0 WHERE id_shop='.$shop.' AND id_product='.(int) $item['id'].' AND revision='.(int) $item['revision']);
                    }
                    $this->reply(200, ['ok' => true]);
                    break;
                case 'orderLookup':
                    if (!empty($input['user_id']) && isset($settings['identity_enabled']) && !$settings['identity_enabled']) {
                        $this->reply(412, []);
                    }
                    $this->reply(200, MuchatOrders::lookup($input, $shop, $settings));
                    break;
                default:
                    $this->reply(400, []);
            }
        } catch (InvalidArgumentException $e) {
            $this->reply(400, []);
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('Muchat could not complete catalog or order request ('.get_class($e).').', 2);
            $this->reply(503, []);
        }
    }

    private function reply($code, $value)
    {
        http_response_code($code);
        exit(json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
