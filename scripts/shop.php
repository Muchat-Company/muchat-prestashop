<?php
// Configure the installed sandbox and refresh native category and search indexes.
if (PHP_SAPI !== 'cli') exit(1);
chdir('/var/www/html');
$_SERVER['HTTP_HOST']='localhost:8096';
$_SERVER['SERVER_NAME']='localhost';
require 'config/config.inc.php';
$db=Db::getInstance();
$lang=(int)Configuration::get('PS_LANG_DEFAULT');
if (!in_array('--index-only', $argv, true)) {
if (Configuration::get('PS_LOGO') === 'logo.png' && is_file('/opt/muchat/data/muchat-logo.png')) {
    copy('/opt/muchat/data/muchat-logo.png', _PS_IMG_DIR_.'muchat-logo.png');
    Configuration::updateValue('PS_LOGO','muchat-logo.png');
}
$currencyId=(int)$db->getValue("SELECT id_currency FROM ps_currency WHERE iso_code='IRT'");
if (!$currencyId) {
    $c=new Currency();
    $c->name=[$lang=>'تومان'];
    $c->symbol=[$lang=>'تومان'];
    $c->iso_code='IRT';
    $c->precision=0;
    $c->conversion_rate=1.0;
    $c->active=true;
    $c->unofficial=true;
    $c->modified=true;
    if (!$c->add()) throw new RuntimeException('Toman currency could not be created');
    $currencyId=$c->id;
    $db->execute('INSERT IGNORE INTO ps_module_currency (id_module,id_shop,id_currency) SELECT id_module,id_shop,'.(int)$currencyId.' FROM ps_module_currency WHERE id_currency=1');
}
// Unofficial currencies have no ISO numeric code. The BO requires a string.
$db->execute("UPDATE ps_currency SET numeric_iso_code='' WHERE iso_code='IRT' AND numeric_iso_code IS NULL");
Configuration::updateValue('PS_CURRENCY_DEFAULT',(int)$currencyId);
$db->execute("UPDATE ps_currency SET active=0 WHERE iso_code='IRR'");
Configuration::updateValue('PS_TIMEZONE','Asia/Tehran');
Configuration::updateValue('PS_MAIL_METHOD',3);
Configuration::updateValue('PS_ALLOW_ACCENTED_CHARS_URL',1);
Configuration::updateValue('PS_REWRITING_SETTINGS',1);
Configuration::updateValue('PS_FEATURE_FEATURE_ACTIVE',1);
Configuration::updateValue('PS_COMBINATION_FEATURE_ACTIVE',1);
Configuration::updateValue('PS_SPECIFIC_PRICE_FEATURE_ACTIVE',1);
Configuration::updateValue('MOD_BLOCKTOPMENU_ITEMS',implode(',',array_column($db->executeS('SELECT CONCAT("CAT",id_category) AS menu FROM ps_category WHERE id_parent=2 ORDER BY position'),'menu')));
Configuration::updateValue('HOME_FEATURED_NBR',12);
foreach (['ps_imageslider','ps_customtext','ps_banner'] as $m) Module::getInstanceByName($m)?->unregisterHook('displayHome');
Tools::generateHtaccess();
}
Category::regenerateEntireNtree();
Tools::clearAllCache();
Search::indexation();
if (Module::isEnabled('ps_facetedsearch')) {
    $facets=Module::getInstanceByName('ps_facetedsearch');
    $facets->indexAttributes();
    $facets->indexAttributeGroup();
    $facets->indexFeatures();
    if (!(int)$db->getValue('SELECT COUNT(*) FROM ps_layered_filter')) {
        $facets->createDefaultTemplate();
    }
    $facets->fullPricesIndexProcess();
    $facets->invalidateLayeredFilterBlockCache();
}
echo "Category tree and search index updated.\n";
