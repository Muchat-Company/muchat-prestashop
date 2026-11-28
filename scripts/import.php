<?php
// Import once per source product. A later detailed snapshot can enrich a sitemap row.
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('DB_NAME') !== 'prestashop') exit(1);
$db = new PDO('mysql:host=db;dbname=prestashop;charset=utf8mb4', 'prestashop', getenv('DB_PASSWD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
]);
$db->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
function query(string $sql, array $args=[]): PDOStatement {
    global $db;
    static $cache = [];
    $stmt = $cache[$sql] ??= $db->prepare($sql);
    $stmt->execute($args);
    return $stmt;
}
function put(string $table, array $values, bool $update=false): void {
    $cols = array_keys($values);
    $columns = '`'.implode('`,`', $cols).'`';
    $sql = 'INSERT INTO ps_'.$table.' ('.$columns.') VALUES ('.implode(',', array_fill(0, count($cols),'?')).')';
    if ($update) $sql .= ' ON DUPLICATE KEY UPDATE '.implode(',', array_map(fn($key)=>"`$key`=VALUES(`$key`)",$cols));
    query($sql,array_values($values));
}
function category(int $id, int $parent, string $name, string $slug): void {
    static $seen=[];
    if (isset($seen[$id])) return;
    $seen[$id]=true;
    $k=['id_category'=>$id];
    if (query('SELECT id_category FROM ps_category WHERE id_category=?',[$id])->fetchColumn()) return;
    $pos=(int)query('SELECT COUNT(*) FROM ps_category WHERE id_parent=?',[$parent])->fetchColumn();
    $now=date('Y-m-d H:i:s');
    put('category',$k+['id_parent'=>$parent,'level_depth'=>$parent===2?2:3,'position'=>$pos,'active'=>1,'date_add'=>$now,'date_upd'=>$now]);
    put('category_lang',$k+['id_lang'=>1,'id_shop'=>1,'name'=>$name,'link_rewrite'=>$slug,'description'=>'','additional_description'=>'','meta_title'=>'','meta_description'=>'']);
    put('category_shop',$k+['id_shop'=>1,'position'=>$pos]);
    foreach ([1,2,3] as $group) put('category_group',$k+['id_group'=>$group]);
}
function brand(?string $name): int {
    global $db;
    if (!$name) return 0;
    $id=query('SELECT id_manufacturer FROM ps_manufacturer WHERE name=?',[$name])->fetchColumn();
    if ($id) return (int)$id;
    $now=date('Y-m-d H:i:s');
    put('manufacturer',['name'=>$name,'date_add'=>$now,'date_upd'=>$now,'active'=>1]);
    $k=['id_manufacturer'=>(int)$db->lastInsertId()];
    put('manufacturer_shop',$k+['id_shop'=>1]);
    put('manufacturer_lang',$k+['id_lang'=>1,'description'=>'','short_description'=>'','meta_title'=>'','meta_description'=>'']);
    return $k['id_manufacturer'];
}
function stock(int $id, int $variant, int $qty): void {
    put('stock_available',['id_product'=>$id,'id_product_attribute'=>$variant,'id_shop'=>1,'id_shop_group'=>0,'quantity'=>$qty,'physical_quantity'=>$qty,'out_of_stock'=>0],true);
}
function attributeValue(int $group,string $groupName,string $value): int {
    global $db;
    $k=['id_attribute_group'=>$group];
    put('attribute_group',$k+['group_type'=>'select','is_color_group'=>0,'position'=>$group],true);
    put('attribute_group_shop',$k+['id_shop'=>1],true);
    put('attribute_group_lang',$k+['id_lang'=>1,'name'=>$groupName,'public_name'=>$groupName],true);
    $id=query('SELECT a.id_attribute FROM ps_attribute a JOIN ps_attribute_lang l USING(id_attribute) WHERE a.id_attribute_group=? AND l.id_lang=1 AND BINARY l.name=BINARY ?',[$group,$value])->fetchColumn();
    if ($id) return (int)$id;
    put('attribute',$k+['color'=>'','position'=>(int)query('SELECT COUNT(*) FROM ps_attribute WHERE id_attribute_group=?',[$group])->fetchColumn()]);
    $ak=['id_attribute'=>(int)$db->lastInsertId()];
    put('attribute_shop',$ak+['id_shop'=>1]);
    put('attribute_lang',$ak+['id_lang'=>1,'name'=>$value]);
    return $ak['id_attribute'];
}
function discount(array $rule,int $pid): void {
    if (!$rule || empty($rule['id_specific_price'])) return;
    $keys=['id_specific_price','id_product_attribute','price','from_quantity','reduction','reduction_tax','reduction_type','from','to'];
    $values=array_intersect_key($rule,array_flip($keys));
    put('specific_price',$values+['id_product'=>$pid,'id_shop'=>1,'id_specific_price_rule'=>0,'id_cart'=>0,
        'id_shop_group'=>0,'id_currency'=>0,'id_country'=>0,'id_group'=>0,'id_customer'=>0],true);
}

// Keep already imported products and local orders intact when more source photos become available.
function photos(int $id, array $photos): array {
    $existing=query('SELECT id_image,position FROM ps_image WHERE id_product=?',[$id])->fetchAll(PDO::FETCH_KEY_PAIR);
    $position=$existing ? max($existing) : 0;
    $added=[];
    foreach ($photos as $image=>$legend) {
        if (isset($existing[$image])) continue;
        ++$position;
        $im=['id_image'=>$image];
        $cover=$position===1 ? 1 : null;
        put('image',$im+['id_product'=>$id,'cover'=>$cover,'position'=>$position]);
        put('image_shop',$im+['id_product'=>$id,'id_shop'=>1,'cover'=>$cover]);
        put('image_lang',$im+['id_lang'=>1,'legend'=>mb_substr($legend,0,128)]);
        $added[$image]=true;
    }
    return $added;
}

$db->exec('CREATE TABLE IF NOT EXISTS ps_muchat_catalog_source (id_product INT UNSIGNED PRIMARY KEY, source_url TEXT NOT NULL, detailed TINYINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
if (!query("SELECT GET_LOCK('muchat_catalog_import',0)")->fetchColumn()) exit("Import already running\n");
$done=0;
foreach (new SplFileObject('/opt/muchat/data/catalog.ndjson') as $line) {
    if (!trim($line)) continue;
    $p=json_decode($line,true,512,JSON_THROW_ON_ERROR);
    $id=$p['id'];
    $key=['id_product'=>$id];
    $detail=(int)$p['detail'];
    $old=query('SELECT detailed FROM ps_muchat_catalog_source WHERE id_product=?',[$id])->fetchColumn();
    if ($old!==false && (int)$old >= $detail) {
        if ($detail && count($p['photos'])>1) {
            $db->beginTransaction();
            try {
                $added=photos($id,$p['photos']);
                if ($added) {
                    foreach ($p['combinations'] as $aid=>$variant) {
                        if (isset($added[$variant['id_image']])) {
                            put('product_attribute_image',['id_product_attribute'=>$aid,'id_image'=>$variant['id_image']],true);
                        }
                    }
                }
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        }
        continue;
    }
    $db->beginTransaction();
    try {
        category($p['section_id'],2,$p['section_name'],'section-'.$p['section_id']);
        $cat=$p['category_id'];
        if ($p['category_title']===$p['section_name']) $cat=$p['section_id'];
        else category($cat,$p['section_id'],$p['category_title'],$p['category_slug']);
        $combos=$p['combinations'] ?? [];
        $default=$combos ? (int)$p['id_product_attribute'] : null;
        $date=$p['date_add'] ?? date('Y-m-d H:i:s');
        $base=($p['price_without_reduction'] ?? 0)-($p['attribute_price'] ?? 0);
        $common=$key+['id_category_default'=>$cat,'id_tax_rules_group'=>0,'price'=>$base,
            'show_price'=>$detail,'active'=>1,'available_for_order'=>$detail?(int)$p['available_for_order']:0,
            'minimal_quantity'=>max(1,(int)($p['minimal_quantity'] ?? 1)), 'cache_default_attribute'=>$default,
            'date_add'=>$date,'date_upd'=>$p['date_upd'] ?? $date,'indexed'=>0,'visibility'=>'both'];
        put('product',$common+['reference'=>$p['reference'] ?? '',
            'isbn'=>$p['isbn'] ?? '', 'ean13'=>$p['ean13'] ?? '', 'upc'=>$p['upc'] ?? '', 'mpn'=>$p['mpn'] ?? '', 'id_manufacturer'=>brand($p['manufacturer_name'] ?? null),
            'product_type'=>$combos?'combinations':'standard'], $old!==false);
        put('product_shop',$common+['id_shop'=>1], $old!==false);
        $slug=$p['link_rewrite'] ?? preg_replace('~^\d+-|\.html$~','',rawurldecode(basename(parse_url($p['url'],PHP_URL_PATH))));
        put('product_lang',$key+['id_lang'=>1,'id_shop'=>1,'name'=>mb_substr($p['name'],0,128),
            'link_rewrite'=>mb_substr($slug,0,128),'available_now'=>'','available_later'=>'','delivery_in_stock'=>'','delivery_out_stock'=>'','description'=>$p['description'],'description_short'=>$p['description_short'],
            'meta_title'=>mb_substr($p['meta_title'] ?? '',0,255),'meta_description'=>mb_substr($p['meta_description'] ?? '',0,512)],true);
        $categories=[$cat,$p['section_id']];
        if ($detail && $p['featured']) $categories[]=2;
        foreach (array_unique($categories) as $c) {
            $pos=(int)query('SELECT COALESCE(MAX(position)+1,0) FROM ps_category_product WHERE id_category=?',[$c])->fetchColumn();
            put('category_product',$key+['id_category'=>$c,'position'=>$pos],true);
        }
        stock($id,0,(int)($p['quantity_all_versions'] ?? $p['quantity'] ?? 0));
        photos($id,$p['photos']);
        discount(($p['specific_prices'] ?? []) ?: [],$id);
        foreach ($combos as $aid=>$v) {
            $ak=['id_product_attribute'=>$aid];
            $common=$ak+$key+['price'=>$v['price'] ?? 0,'weight'=>$v['weight'] ?? 0,'default_on'=>$aid===$default?1:null,'minimal_quantity'=>max(1,(int)$v['minimal_quantity'])];
            put('product_attribute',$common+['reference'=>$v['reference'] ?? '','isbn'=>'','ean13'=>'','upc'=>'','mpn'=>'']);
            put('product_attribute_lang',$ak+['id_lang'=>1,'available_now'=>'','available_later'=>'']);
            put('product_attribute_shop',$common+['id_shop'=>1]);
            foreach ($v['attributes_values'] as $g=>$value) {
                $attr=attributeValue((int)$g,$p['group_names'][$g],(string)$value);
                put('product_attribute_combination',$ak+['id_attribute'=>$attr]);
            }
            if (isset($p['photos'][$v['id_image']])) put('product_attribute_image',$ak+['id_image'=>$v['id_image']]);
            stock($id,$aid,(int)$v['quantity']);
            discount($v['specific_price'] ?: [],$id);
        }
        foreach ($p['features'] ?? [] as $f) {
            $fk=['id_feature'=>$f['id_feature']];
            $vk=['id_feature_value'=>$f['id_feature_value']];
            put('feature',$fk+['position'=>(int)$f['position']],true);
            put('feature_shop',$fk+['id_shop'=>1],true);
            put('feature_lang',$fk+['id_lang'=>1,'name'=>$f['name']],true);
            put('feature_value',$vk+$fk+['custom'=>0],true);
            put('feature_value_lang',$vk+['id_lang'=>1,'value'=>mb_substr($f['value'],0,255)],true);
            put('feature_product',$key+$fk+$vk,true);
        }
        put('muchat_catalog_source',$key+['source_url'=>$p['url'],'detailed'=>$detail],true);
        $db->commit();
        if (++$done % 500===0) echo "$done imported\n";
    } catch (Throwable $e) {
        $db->rollBack();
        throw new RuntimeException("Failed to import product $id: ".$e->getMessage(),0,$e);
    }
}
echo "$done imported in this run\n";
