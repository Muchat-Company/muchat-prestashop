<?php
// Run only inside the disposable 8.2 demo container. The native payment module commits demo orders in this disposable shop.
if (PHP_SAPI !== 'cli' || getenv('MUCHAT_BENCHMARK') !== 'demo-82') {
    exit(1);
}
require '/var/www/html/config/config.inc.php';
$kernel = new AppKernel('prod', false);
$kernel->boot();
require_once '/var/www/html/modules/muchat/muchat.php';
$db = Db::getInstance();
$shop = 1;
$module = Module::getInstanceByName('muchat');
$checkout = Module::getInstanceByName('ps_wirepayment');
$order = new Order(1);
$ctx = Context::getContext();
$ctx->shop = new Shop($shop);
$ctx->customer = new Customer($order->id_customer);
$ctx->cart = new Cart($order->id_cart);
$ctx->currency = new Currency($order->id_currency);
$mode = $argv[1];
$db->execute('START TRANSACTION');
try {
    Configuration::updateValue('PS_MAIL_METHOD', 3);
    MuchatStore::ensure($shop);
    if (!$module->active && $mode !== 'off') {
        $module->enable();
    }
    if ($mode === 'off') {
        $module->disable();
    } else {
        MuchatStore::save(1, 'settings', ['connection_id' => 'benchmark']);
    }
    if ($mode === 'offline') {
        putenv('MUCHAT_API_BASE=http://127.0.0.1:1');
    }
    $cart = (new Cart($order->id_cart))->duplicate()['cart'];
    $ctx->cart = $cart;
    $cart->id_carrier = $order->id_carrier;
    $cart->update();
    $products = $cart->getProducts();
    if (!$products) {
        throw new RuntimeException('Demo cart missing.');
    }
    $p = new Product((int) $products[0]['id_product'], false, $ctx->language->id, $shop);
    $start = microtime(true);
    $p->update();
    $save = microtime(true) - $start;
    $total = $cart->getOrderTotal(true, Cart::BOTH);
    $start = microtime(true);
    $checkout->validateOrder($cart->id, (int) Configuration::get('PS_OS_BANKWIRE'), $total, 'Bank wire', null, [], $ctx->currency->id, false, $ctx->customer->secure_key);
    $elapsed = microtime(true) - $start;
    if (!$checkout->currentOrder) {
        throw new RuntimeException('Checkout failed.');
    }
    echo json_encode(['save_ms' => round(1000 * $save, 2), 'checkout_ms' => round(1000 * $elapsed, 2)]) . PHP_EOL;
} finally {
    $db->execute('ROLLBACK');
}
