<?php
// Read the native Persian shop directly to establish expected answers outside MuChat.
if (PHP_SAPI !== 'cli' || getenv('PS_DOMAIN') !== 'localhost:8096') exit(1);
chdir('/var/www/html');
$_SERVER['HTTP_HOST']='localhost:8096';
require 'config/config.inc.php';
$x=Context::getContext();
$x->customer=new Customer();
$x->customer->id_default_group=(int)Configuration::get('PS_UNIDENTIFIED_GROUP');
$x->cart=new Cart();
$x->country=new Country((int)Configuration::get('PS_COUNTRY_DEFAULT'));
$x->currency=new Currency((int)Configuration::get('PS_CURRENCY_DEFAULT'));
$x->language=new Language((int)Configuration::get('PS_LANG_DEFAULT'));
$shop=(int)$x->shop->id;
$lang=(int)$x->language->id;
$d=Db::getInstance();
$ids=$d->executeS('SELECT id_product,detailed FROM ps_muchat_catalog_source ORDER BY id_product LIMIT 64 OFFSET '.max(0,(int)$argv[1]));
foreach($ids as $item){
    $id=(int)$item['id_product']; $p=new Product($id,false,$lang,$shop);
    if(!$p->active || $p->visibility==='none') continue;
    $attrs=[];
    foreach($p->getAttributeCombinations($lang) as $v){
        $a=(int)$v['id_product_attribute'];
        $attrs[$a]['attrs'][$v['group_name']]=$v['attribute_name'];
        $attrs[$a]['sku']=$v['reference'];
        $attrs[$a]['min']=max(1,(int)$v['minimal_quantity']);
    }
    if(!$attrs) $attrs=[0=>['attrs'=>(object)[],'min'=>max(1,(int)$p->minimal_quantity),'sku'=>$p->reference]];
    $offers=[];
    foreach($attrs as $a=>$v){
        $reg=$sale=null;
        if($p->show_price){
            $args=[$id,PS_TAX_EXC!==(int)Product::getTaxCalculationMethod(0),$a?:null,6,null,false];
            $sale=round(Product::getPriceStatic(...array_merge($args,[true,$v['min']])),(int)$x->currency->precision);
            $reg=round(Product::getPriceStatic(...array_merge($args,[false,$v['min']])),(int)$x->currency->precision);
        }
        $qty=(int)StockAvailable::getQuantityAvailableByProduct($id,$a,$shop);
        $backorder=Product::isAvailableWhenOutOfStock(StockAvailable::outOfStock($id,$shop));
        $offers[]=['vid'=>$a,'attrs'=>(object)$v['attrs'],'sku'=>$v['sku'],'price'=>$sale,'regular'=>$reg,'stock'=>(bool)($p->show_price&&$p->available_for_order&&(!Configuration::get('PS_STOCK_MANAGEMENT')||$backorder||$qty>=$v['min']))];
    }
    $plain=function($s){return trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags(preg_replace('~</(?:p|li|h[1-6]|div)>~i',' $0',$s??'')),ENT_QUOTES|ENT_HTML5,'UTF-8')));};
    echo json_encode(['id'=>$id,'name'=>$p->name,'sku'=>$p->reference,'detailed'=>(bool)$item['detailed'],'category'=>(new Category($p->id_category_default,$lang))->name,'category_path'=>array_column((new Category($p->id_category_default,$lang))->getParentsCategories($lang),'name'),'brand'=>Manufacturer::getNameById($p->id_manufacturer)?:'','description'=>$plain($p->description),'short'=>$plain($p->description_short),'features'=>Product::getFrontFeaturesStatic($lang,$id),'cover'=>(bool)Product::getCover($id),'url'=>$x->link->getProductLink($p),'offers'=>$offers],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),PHP_EOL;
}
