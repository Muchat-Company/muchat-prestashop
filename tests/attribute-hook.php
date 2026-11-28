<?php
// Run in the disposable sample shop created by compatibility.sh.
require 'config/config.inc.php';
require_once 'modules/muchat/muchat.php';

$db = Db::getInstance();
$shop = (int) Context::getContext()->shop->id;
$lang = (int) Configuration::get('PS_LANG_DEFAULT');
$sample = $db->getRow('SELECT pa.id_product, pa.id_product_attribute, pac.id_attribute
    FROM '._DB_PREFIX_.'product_attribute pa
    JOIN '._DB_PREFIX_.'product_attribute_combination pac USING (id_product_attribute)
    ORDER BY pa.id_product_attribute');
if (!$sample) {
    throw new RuntimeException('The sample shop needs a product with a combination.');
}
$attribute = new ProductAttribute((int) $sample['id_attribute']);
$group = new AttributeGroup((int) $attribute->id_attribute_group);
$oldValue = $attribute->name[$lang];
$oldLabel = $group->public_name[$lang];
$generation = (int) MuchatStore::ensure($shop)['generation'];
try {
    $attribute->name[$lang] = 'Test option value';
    if (!$attribute->update() || (int) MuchatStore::row($shop)['generation'] <= $generation) {
        throw new RuntimeException('Native attribute update did not invalidate the catalog.');
    }
    $group->public_name[$lang] = 'Test public label';
    if (!$group->update()) {
        throw new RuntimeException('Could not update the public attribute label.');
    }
    $product = MuchatCatalog::product((int) $sample['id_product'], 0, MuchatCatalog::guestContext($shop));
    $offers = array_column($product['offers'], null, 'id');
    $values = (array) $offers[(int) $sample['id_product_attribute']]['attributes'];
    if (($values['Test public label'] ?? null) !== 'Test option value') {
        throw new RuntimeException('Combination did not expose the public label and current value.');
    }
} finally {
    $group->public_name[$lang] = $oldLabel;
    $attribute->name[$lang] = $oldValue;
    if (!$group->update() || !$attribute->update()) {
        throw new RuntimeException('Could not restore the sample shop attributes.');
    }
}
echo "Native attribute hook and storefront label verified.\n";
