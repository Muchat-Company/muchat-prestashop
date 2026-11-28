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

/** Data explicitly exposed by installed modules for the current shop. */
final class MuchatCustomerData
{
    public static function phoneSources()
    {
        $choices = [];
        foreach (Customer::$definition['fields'] as $field => $spec) {
            if (isset($spec['type']) && $spec['type'] === ObjectModel::TYPE_STRING
                && preg_match('/^(?:[a-z0-9]+_)*(?:phone|mobile|telephone)(?:_number)?$/iD', $field)) {
                $choices['customer:'.$field] = $field;
            }
        }
        foreach (Hook::getHookModuleExecList('actionMuchatCustomerPhone') ?: [] as $module) {
            $choices['module:'.$module['module']] = $module['module'];
        }
        if (Module::isEnabled('psy_smartlogin')) {
            $choices['smartlogin'] = 'Prestayar SmartLogin';
        }
        return $choices;
    }

    /** Prestayar SmartLogin keeps each customer's mobile and marks it valid after an SMS code. */
    private static function smartLoginPhone($customer)
    {
        // SmartLogin accepts Iranian mobile numbers, e.g. 09121234567, whatever the shop country.
        $country = 'IR';
        try {
            $row = Db::getInstance()->getRow('SELECT mobile_number,mobile_valid FROM '._DB_PREFIX_.'psylogin_customers_mobile
                WHERE mobile_id_customer='.(int) $customer->id.' ORDER BY mobile_valid DESC,mobile_updated DESC,mobile_id DESC', false);
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('Muchat could not read SmartLogin mobile numbers.', 2);
            return null;
        }
        return $row ? ['number' => (string) $row['mobile_number'], 'region' => $country,
            'verified' => 1 === (int) $row['mobile_valid']] : null;
    }

    public static function profile($customer, $shop, $source)
    {
        $country = Country::getIsoById((int) Configuration::get('PS_COUNTRY_DEFAULT', null, null, $shop));
        $data = ['name' => Tools::substr(trim($customer->firstname.' '.$customer->lastname), 0, 200),
            'region' => $country ?: null];
        if (Validate::isEmail($customer->email) && Tools::strlen($customer->email) <= 254) {
            $data['email'] = $customer->email;
        }
        $phones = [];
        // Automatic (empty) prefers SmartLogin's number when the module is active.
        if (('smartlogin' === $source || '' === (string) $source) && Module::isEnabled('psy_smartlogin')) {
            if ($phone = self::smartLoginPhone($customer)) {
                $phones[] = $phone;
            }
        } elseif ($source && isset(self::phoneSources()[$source])) {
            list($type, $key) = explode(':', $source, 2);
            if ('customer' === $type) {
                $phones[] = ['number' => (string) $customer->$key, 'region' => $country];
            } else {
                try {
                    $reply = Hook::exec('actionMuchatCustomerPhone', ['id_customer' => (int) $customer->id,
                        'id_shop' => $shop], (int) Module::getModuleIdByName($key), true);
                    $phone = $reply[$key] ?? null;
                    if (is_array($phone) && is_string($phone['number'] ?? null)) {
                        $phones[] = ['number' => $phone['number'], 'region' => $phone['region'] ?? $country,
                            'verified' => true === ($phone['verified'] ?? false)];
                    }
                } catch (Throwable $e) {
                    PrestaShopLogger::addLog('Muchat phone provider unavailable.', 2);
                }
            }
        }
        // A billing phone belongs to the buyer; delivery addresses may belong to a recipient.
        $db = Db::getInstance();
        $address = $db->getRow('SELECT a.phone_mobile,a.phone,a.id_country FROM '._DB_PREFIX_.'orders o
            INNER JOIN '._DB_PREFIX_.'address a ON a.id_address=o.id_address_invoice
            WHERE o.id_shop='.(int) $shop.' AND o.id_customer='.(int) $customer->id.' AND a.id_customer=o.id_customer
            ORDER BY o.date_add DESC,o.id_order DESC', false);
        if ($address) {
            foreach (['phone_mobile','phone'] as $field) {
                $phones[] = ['number' => $address[$field], 'region' => Country::getIsoById($address['id_country'])];
            }
        }
        $data['phones'] = [];
        foreach ($phones as $phone) {
            if (!empty($phone['number']) && is_string($phone['number']) && Tools::strlen($phone['number']) <= 64) {
                $data['phones'][] = ['number' => $phone['number'], 'region' => is_string($phone['region']) && preg_match('/^[A-Z]{2}$/D', $phone['region']) ? $phone['region'] : ($country ?: null),
                    'verified' => true === ($phone['verified'] ?? false)];
            }
        }
        return $data;
    }

    public static function orderFields($shop)
    {
        $fields = [];
        // Shipping modules can extend Order's declared fields without using a separate table.
        foreach (Order::$definition['fields'] as $key => $spec) {
            if (in_array($spec['type'] ?? null, [ObjectModel::TYPE_STRING, ObjectModel::TYPE_INT], true)
                && empty($spec['lang']) && !in_array($key, ['shipping_number', 'delivery_number'], true)
                && preg_match('/^(?:[a-z0-9]+_)*(?:tracking|waybill|consignment|parcel|shipment|courier|shipping|delivery|postal)_(?:code|number|reference|url|link)$/D', $key)) {
                $fields['order:'.$key] = $key;
            }
        }
        $providers = Hook::getHookModuleExecList('actionMuchatOrderFields') ?: [];
        foreach ($providers as $provider) {
            $name = $provider['module'];
            try {
                $result = Hook::exec('actionMuchatOrderFields', ['id_shop' => $shop], (int) $provider['id_module'], true);
                foreach ((array) ($result[$name] ?? []) as $key => $label) {
                    if (is_string($key) && preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $key) && is_string($label) && '' !== trim(strip_tags($label))) {
                        $fields[$name.':'.$key] = Tools::substr(trim(strip_tags($label)), 0, 200);
                    }
                }
            } catch (Throwable $e) {
                PrestaShopLogger::addLog('Muchat order field provider unavailable.', 2);
            }
        }
        return $fields;
    }

    public static function orderValues($order, array $selected)
    {
        if (!$selected) {
            return [];
        }
        $providers = [];
        $values = [];
        foreach (array_intersect_key($selected, self::orderFields((int) $order->id_shop)) as $field => $label) {
            list($module, $key) = explode(':', $field, 2);
            if ('order' === $module) {
                self::appendOrderValue($values, $field, $label, $order->$key ?? null);
            } else {
                $providers[$module][$key] = $label;
            }
        }
        foreach ($providers as $module => $fields) {
            try {
                $reply = Hook::exec('actionMuchatOrderValues', ['id_order' => (int) $order->id, 'id_shop' => (int) $order->id_shop,
                    'fields' => array_keys($fields)], (int) Module::getModuleIdByName($module), true);
                foreach ($fields as $key => $label) {
                    self::appendOrderValue($values, $module.':'.$key, $label, $reply[$module][$key] ?? null);
                }
            } catch (Throwable $e) {
                PrestaShopLogger::addLog('Muchat order details provider unavailable.', 2);
            }
        }
        return $values;
    }

    private static function appendOrderValue(array &$values, $key, $label, $value)
    {
        if (is_string($value) || is_int($value)) {
            $value = trim(strip_tags((string) $value));
            if ('' !== $value) {
                $values[] = ['key' => $key, 'description' => $label, 'value' => Tools::substr($value, 0, 300)];
            }
        }
    }
}
