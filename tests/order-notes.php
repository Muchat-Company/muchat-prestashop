<?php
require 'config/config.inc.php';
require_once 'modules/muchat/muchat.php';
$db = Db::getInstance();
$p = _DB_PREFIX_;
$row = $db->getRow("SELECT o.id_order,o.id_customer,o.reference FROM {$p}orders o JOIN {$p}order_history h ON h.id_order=o.id_order WHERE o.id_shop=1 ORDER BY o.id_order");
if (!$row) {
    throw new RuntimeException('This check needs one fixture order with status history.');
}
$id = (int) $row['id_order'];
$db->execute("CREATE TEMPORARY TABLE {$p}customer_thread (id_customer_thread INT,id_order INT,id_shop INT)");
$db->execute("CREATE TEMPORARY TABLE {$p}customer_message (id_customer_message INT,id_customer_thread INT,message TEXT,date_add DATETIME,private INT,id_employee INT)");
$db->execute("INSERT INTO {$p}customer_thread VALUES (1,$id,1),(2,$id,2)");
$db->execute("INSERT INTO {$p}customer_message VALUES (1,1,'Public seller note',NOW(),0,1),(2,1,'Private internal note',NOW(),1,1),(3,2,'Different shop',NOW(),0,1),(4,1,'Customer message',NOW(),0,0)");
$r = MuchatOrders::lookup(['user_id'=>(int) $row['id_customer'],'order_number'=>'#'.$row['reference']], 1);
$all = $r['orders'][0]['details'];
$notes = [];
foreach ($all['parts'] ?? [['details' => $all]] as $part) {
    $notes = array_merge($notes, array_column($part['details']['customer_notes'], 'content'));
    if (!isset($part['details']['payment_method'], $part['details']['total'], $part['details']['shipping_total'], $part['details']['discount_total'])) {
        throw new RuntimeException('Missing customer-facing payment totals');
    }
}
if (['Public seller note'] !== $notes) {
    throw new RuntimeException('Customer note selection did not match fixture');
}
echo "Public employee notes scoped to the order and shop, payment amounts and prefixed reference passed.".PHP_EOL;
