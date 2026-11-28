<?php
require 'config/config.inc.php';
require_once 'modules/muchat/muchat.php';

// Temporary tables belong to this test connection, including on a populated shop.
$db = Db::getInstance();
$prefix = _DB_PREFIX_;
$db->execute("CREATE TEMPORARY TABLE {$prefix}carrier (id_carrier INT, name VARCHAR(40), url VARCHAR(120))");
$db->execute("INSERT INTO {$prefix}carrier VALUES (1,'Parcel service','https://shipping.example/track/@')");
$db->execute("CREATE TEMPORARY TABLE {$prefix}order_carrier (id_order_carrier INT, id_order INT, id_carrier INT, tracking_number VARCHAR(64))");
$db->execute("INSERT INTO {$prefix}order_carrier VALUES (1,42,1,'00123'),(2,42,1,'00456'),(3,42,1,'')");
$native = version_compare(_PS_VERSION_, '9.2.0', '>=');
if ($native) {
    $db->execute("CREATE TEMPORARY TABLE {$prefix}shipment (id_shipment INT, id_order INT, id_carrier INT, tracking_number VARCHAR(64), packed_at DATETIME NULL, shipped_at DATETIME NULL, delivered_at DATETIME NULL, cancelled_at DATETIME NULL, deleted BOOLEAN)");
}
$method = new ReflectionMethod('MuchatOrders', 'shipping');
$method->setAccessible(true);
$order = (object) ['id' => 42];
$details = $method->invoke(null, $order);
if (['00123','00456'] !== array_column($details['shipments'], 'tracking_number')
    || 'https://shipping.example/track/00123' !== $details['shipments'][0]['tracking_url']
    || ['Parcel service'] !== $details['shipping_services']) {
    throw new RuntimeException('Legacy parcel details do not match the store.');
}
if ($native) {
    $db->execute("INSERT INTO {$prefix}shipment VALUES (1,42,1,'00999',NULL,NOW(),NULL,NULL,0),(2,42,1,'00111',NOW(),NULL,NULL,NULL,0),(3,42,1,'deleted',NULL,NULL,NULL,NULL,1)");
    $details = $method->invoke(null, $order);
    if (['00999','00111'] !== array_column($details['shipments'], 'tracking_number')
        || !isset($details['shipments'][0]['shipped_at'], $details['shipments'][1]['packed_at'])
        || isset($details['shipments'][1]['shipped_at'])) {
        throw new RuntimeException('Native parcel details do not match the store.');
    }
}
echo "Parcel numbers, URLs, carrier-only and supported shipment records passed on "._PS_VERSION_.PHP_EOL;
