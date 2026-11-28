<?php
if (PHP_SAPI !== 'cli') exit(1);
chdir('/var/www/html');
$_SERVER['HTTP_HOST']='localhost:8096';
require 'config/config.inc.php';
$ctx=Context::getContext();
$ctx->employee=new Employee(1);
$ctx->currency=new Currency((int)Configuration::get('PS_CURRENCY_DEFAULT'));
$db=Db::getInstance();
$source=[];
foreach (new SplFileObject('/opt/muchat/data/catalog.ndjson') as $line) {
    if (trim($line)) {
        $p=json_decode($line,true,512,JSON_THROW_ON_ERROR);
        $source[$p['id']]=$p;
    }
}
$wrong=[];
$stats=['products'=>count($source),'detailed'=>0,'sitemap_only'=>0,'photos'=>0,'combinations'=>0];
foreach ($db->executeS('SELECT p.id_product,p.indexed,s.detailed,pl.name,pl.description,ps.price,ps.show_price,ps.available_for_order,st.quantity FROM ps_product p INNER JOIN ps_muchat_catalog_source s USING(id_product) JOIN ps_product_lang pl ON p.id_product=pl.id_product AND pl.id_lang=1 AND pl.id_shop=1 JOIN ps_product_shop ps ON p.id_product=ps.id_product AND ps.id_shop=1 JOIN ps_stock_available st ON p.id_product=st.id_product AND st.id_product_attribute=0 AND st.id_shop=1') as $row) {
    $id=(int)$row['id_product'];
    $p=$source[$id] ?? null;
    if (!$p) { $wrong['unexpected'][]=$id; continue; }
    unset($source[$id]);
    $expectedName=mb_substr($p['name'],0,128);
    if ($row['name']!==$expectedName || !(int)$row['indexed']) $wrong['name_or_index'][]=$id;
    if ((bool)$row['detailed']!==$p['detail']) $wrong['coverage'][]=$id;
    if (!$p['detail']) {
        ++$stats['sitemap_only'];
        if ($row['show_price'] || $row['available_for_order']) $wrong['sitemap_sale'][]=$id;
        continue;
    }
    ++$stats['detailed'];
    if ($row['description']!==$p['description']) $wrong['description'][]=$id;
    if ((int)$row['quantity']!==(int)($p['quantity_all_versions'] ?? $p['quantity'])) $wrong['quantity'][]=$id;
    $actual=Product::getPriceStatic($id,true,(int)$p['id_product_attribute'] ?: null,2);
    if (abs($actual-$p['price_amount'])>0.5) $wrong['current_price'][]=['id'=>$id,'local'=>$actual,'source'=>$p['price_amount']];
}
if ($source) $wrong['missing']=array_keys($source);
foreach ($db->executeS('SELECT i.id_image,i.id_product FROM ps_image i JOIN ps_muchat_catalog_source s USING(id_product)') as $i) {
    ++$stats['photos'];
    $id=(string)$i['id_image'];
    $imageRoot=_PS_IMG_DIR_.'p/'.implode('/',str_split($id)).'/'.$id;
    if (!is_file($imageRoot.'.jpg') || !is_file($imageRoot.'-product_main.jpg') || !is_file($imageRoot.'-default_md.jpg')) $wrong['photo_files'][]=$id;
}
$stats['combinations']=(int)$db->getValue('SELECT COUNT(*) FROM ps_product_attribute JOIN ps_muchat_catalog_source USING (id_product)');
$stats['brands']=(int)$db->getValue('SELECT COUNT(DISTINCT id_manufacturer) FROM ps_product WHERE id_manufacturer>0');
$stats['with_long_description']=(int)$db->getValue("SELECT COUNT(*) FROM ps_product_lang WHERE description<>''");
echo json_encode(['verified_at'=>date(DATE_ATOM),'counts'=>$stats,'differences'=>$wrong],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
exit((int)(bool)$wrong);
