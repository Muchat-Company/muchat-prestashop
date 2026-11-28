<?php
require 'config/config.inc.php';
require_once 'modules/muchat/muchat.php';
$shop = (int) Context::getContext()->shop->id;
$customer = new Customer();
$customer->id = 2147483600;
$customer->firstname = 'Test';
$customer->lastname = 'Customer';
$customer->email = 'test@example.com';
$source = 'module:muchatqaprovider';
if (!isset(MuchatCustomerData::phoneSources()[$source])) {
    throw new RuntimeException('Registered provider missing');
}
$profile = MuchatCustomerData::profile($customer, $shop, $source);
if ($profile['phones'] !== [['number'=>'۰۹۱۲۱۲۳۴۵۶۷','region'=>'IR','verified'=>true]]
    || MuchatCustomerData::profile($customer, $shop, '')['phones'] !== []) {
    throw new RuntimeException('Wrong phone source or verification');
}
$order = (object) ['id' => 1, 'id_shop' => $shop];
$key = 'muchatqaprovider:parcel';
if (MuchatCustomerData::orderValues($order, []) || !isset(MuchatCustomerData::orderFields($shop)[$key])
    || MuchatCustomerData::orderValues($order, [$key=>'Receipt']) !== [['key'=>$key,'description'=>'Receipt','value'=>'000123']]) {
    throw new RuntimeException('Provider field selection or receipt formatting failed');
}
Order::$definition['fields']['courier_tracking_code'] = ['type' => ObjectModel::TYPE_STRING];
$order->courier_tracking_code = '000456';
$selected = ['order:courier_tracking_code' => 'Receipt', 'order:id_customer' => 'Undeclared'];
if (MuchatCustomerData::orderValues($order, $selected) !== [['key'=>'order:courier_tracking_code','description'=>'Receipt','value'=>'000456']]) {
    throw new RuntimeException('Declared Order fields were not scoped to the selected tracking values');
}
echo "Registered phone and parcel provider, merchant opt-in and preserved leading zeros passed.".PHP_EOL;
