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

final class MuchatOrders
{
    public static function lookup(array $input, $shop, array $settings = [])
    {
        $member = isset($input['user_id']) ? (int) $input['user_id'] : 0;
        $reference = trim(ltrim(trim(strtr((string) ($input['order_number'] ?? ''), self::digits())), '#'));
        if ('' === $reference && !empty($input['order_number'])) {
            throw new InvalidArgumentException();
        }
        if ($member && array_key_exists('identity_enabled', $settings) && !$settings['identity_enabled']) {
            throw new InvalidArgumentException('Sign in identification is disabled.');
        }
        $email = (string) ($input['email'] ?? '');
        $phone = (string) ($input['phone'] ?? '');
        if (!$member && (!$reference || (!$phone && !$email))) {
            throw new InvalidArgumentException();
        }
        $where = ['id_shop='.(int) $shop];
        if ($member) {
            $where[] = 'id_customer='.$member;
        }
        if ('' !== $reference) {
            $where[] = "reference='".pSQL($reference)."'";
        }
        $rows = Db::getInstance()->executeS('SELECT id_order FROM `'._DB_PREFIX_.'orders` WHERE '.implode(' AND ', $where).' ORDER BY id_order DESC LIMIT '.($reference ? 50 : 3), true, false);
        $result = [];
        foreach ($rows as $row) {
            $o = new Order($row['id_order']);
            if (!$member) {
                $customer = new Customer($o->id_customer);
                if ($email && 0 !== strcasecmp($customer->email, $email)) {
                    continue;
                }
                if ($phone && !self::phoneMatches(new Address($o->id_address_invoice), $phone, $input['phone_match'] ?? [])) {
                    continue;
                }
            }
            $history = $o->getHistory($o->id_lang, false, true);
            if (!$history) {
                continue;
            }
            $state = reset($history);
            $details = self::shipping($o);
            $items = $o->getProductsDetail();
            $details['items'] = [];
            foreach (array_slice($items, 0, 50) as $item) {
                $details['items'][] = ['name' => $item['product_name'], 'quantity' => (int) $item['product_quantity'],
                    'total' => $item['total_price_tax_incl']];
            }
            $details['items_truncated'] = count($items) > 50;
            $details['total'] = $o->total_paid_tax_incl;
            $details['currency'] = (new Currency($o->id_currency))->iso_code;
            $details['shipping_total'] = $o->total_shipping_tax_incl;
            $details['discount_total'] = $o->total_discounts_tax_incl;
            $details['payment_method'] = $o->payment;
            // Payments can share a reference across split orders. Use this order's paid state history.
            $paid = $o->getHistory($o->id_lang, false, true, OrderState::FLAG_PAID);
            if ($paid) {
                $details['paid_status_at'] = end($paid)['date_add'];
            }
            $notes = Db::getInstance()->executeS('SELECT cm.message,cm.date_add FROM '._DB_PREFIX_.'customer_message cm
                JOIN '._DB_PREFIX_.'customer_thread ct ON ct.id_customer_thread=cm.id_customer_thread
                WHERE ct.id_order='.(int) $o->id.' AND ct.id_shop='.(int) $shop.' AND cm.private=0 AND cm.id_employee>0
                ORDER BY cm.date_add DESC,cm.id_customer_message DESC LIMIT 5', true, false);
            $details['customer_notes'] = [];
            foreach ($notes ?: [] as $note) {
                $details['customer_notes'][] = ['content' => Tools::substr(trim(strip_tags($note['message'])), 0, 500), 'date' => $note['date_add']];
            }
            $details['custom_fields'] = MuchatCustomerData::orderValues($o, $settings['order_fields'] ?? []);
            $result[] = ['number' => $o->reference, 'status' => (string) $state['id_order_state'], 'status_label' => $state['ostate_name'],
                'created_at' => $o->date_add, 'details' => $details];
            if (!$reference && 3 === count($result)) {
                break;
            }
        }

        if ($reference && count($result) > 1) {
            $first = $result[0];
            $first['details'] = ['parts' => array_map(function ($part) {
                return ['status' => $part['status_label'], 'details' => $part['details']];
            }, $result)];
            $result = [$first];
        }

        foreach ($result as &$entry) {
            $details = $entry['details'];
            if (strlen(json_encode($details, JSON_INVALID_UTF8_SUBSTITUTE)) > 65000 && isset($details['parts'])) {
                $budget = max(400, intdiv(60000, count($details['parts'])) - 256);
                foreach ($details['parts'] as &$part) {
                    $part['details'] = self::boundedDetails($part['details'], $budget);
                }
                unset($part);
            }
            $entry['details'] = self::boundedDetails($details, 65000);
        }
        unset($entry);
        return ['orders' => $result];
    }

    // The order action accepts 64 KiB of JSON per result, including escaped Persian text.
    private static function boundedDetails(array $details, $budget)
    {
        foreach (['items','customer_notes','custom_fields','shipping_services','shipments','parts'] as $field) {
            while (!empty($details[$field]) && strlen(json_encode($details, JSON_INVALID_UTF8_SUBSTITUTE)) > $budget) {
                $details[$field] = array_slice($details[$field], 0, intdiv(count($details[$field]), 2));
                $details[$field.'_truncated'] = true;
            }
        }
        return $details;
    }

    private static function shipping($order)
    {
        $db = Db::getInstance();
        $id = (int) $order->id;
        $rows = [];
        // In 9.2 native shipment rows supersede legacy carrier rows for the same order.
        if (version_compare(_PS_VERSION_, '9.2.0', '>=')) {
            $rows = $db->executeS('SELECT s.tracking_number,s.packed_at,s.shipped_at,s.delivered_at,s.cancelled_at,c.name,c.url
                FROM '._DB_PREFIX_.'shipment s LEFT JOIN '._DB_PREFIX_.'carrier c ON c.id_carrier=s.id_carrier
                WHERE s.id_order='.$id.' AND s.deleted=0 ORDER BY s.id_shipment', true, false);
        }
        if (!$rows) {
            $rows = $db->executeS('SELECT oc.tracking_number,c.name,c.url FROM '._DB_PREFIX_.'order_carrier oc
                LEFT JOIN '._DB_PREFIX_.'carrier c ON c.id_carrier=oc.id_carrier
                WHERE oc.id_order='.$id.' ORDER BY oc.id_order_carrier', true, false);
        }
        $details = ['shipments' => [], 'shipping_services' => []];
        foreach ($rows ?: [] as $row) {
            $carrier = (string) $row['name'];
            if ($carrier && !in_array($carrier, $details['shipping_services'], true)) {
                $details['shipping_services'][] = $carrier;
            }
            $parcel = [];
            foreach (['tracking_number','packed_at','shipped_at','delivered_at','cancelled_at'] as $key) {
                if (isset($row[$key]) && '' !== trim((string) $row[$key]) && '0000-00-00 00:00:00' !== $row[$key]) {
                    $parcel[$key] = (string) $row[$key];
                }
            }
            if (!$parcel) {
                continue;
            }
            if (isset($parcel['tracking_number']) && !empty($row['url'])) {
                $url = str_replace('@', rawurlencode($parcel['tracking_number']), $row['url']);
                if (filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['https','http'], true)
                    && null === parse_url($url, PHP_URL_USER)) {
                    $parcel['tracking_url'] = $url;
                }
            }
            $details['shipments'][] = ['carrier' => $carrier] + $parcel;
        }
        return $details;
    }

    private static function digits()
    {
        return array_combine(preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY), str_split('01234567890123456789'));
    }

    private static function phoneMatches($address, $phone, $forms)
    {
        $digits = self::digits();
        foreach ([$address->phone_mobile, $address->phone] as $raw) {
            $number = preg_replace('/[\s().-]/u', '', strtr((string) $raw, $digits));
            if ($number === $phone || $number === '00'.substr($phone, 1)) {
                return true;
            }
            if (Country::getIsoById($address->id_country) === ($forms['country'] ?? '') && in_array($number, $forms['national'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
}
