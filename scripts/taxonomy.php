<?php
// Apply paths observed in source breadcrumbs to products sharing that source category.
if (PHP_SAPI !== 'cli') exit(1);
chdir('/var/www/html');
$_SERVER['HTTP_HOST']='localhost:8096';
require 'config/config.inc.php';
$pdo=new PDO('mysql:host=db;dbname=prestashop;charset=utf8mb4','prestashop',getenv('DB_PASSWD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function runQuery(string $sql, array $args): PDOStatement {
    global $pdo;
    static $stmts=[];
    $s=$stmts[$sql] ??= $pdo->prepare($sql);
    $s->execute($args);
    return $s;
}
$seen=[];
$home=(int)Configuration::get('PS_HOME_CATEGORY');
$menu=[];
$pdo->beginTransaction();
foreach (new SplFileObject('/opt/muchat/data/catalog.ndjson') as $line) {
    if (!trim($line)) continue;
    $p=json_decode($line,true,512,JSON_THROW_ON_ERROR);
    $path=$p['category_path'] ?? [];
    if (!$path) {
        $menu[$p['section_id']]=true;
        continue;
    }
    $parent=$home;
    foreach ($path as $depth=>$node) {
        $id=(int)$node['id'];
        if ($depth===0) $menu[$id]=true;
        if (!isset($seen[$id])) {
            $pos=(int)runQuery('SELECT COUNT(*) FROM ps_category WHERE id_parent=?',[$parent])->fetchColumn();
            runQuery('INSERT INTO ps_category (id_category,id_parent,level_depth,position,active,date_add,date_upd) VALUES (?,?,?,?,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE id_parent=VALUES(id_parent),level_depth=VALUES(level_depth)',[$id,$parent,$depth+2,$pos]);
            runQuery("INSERT INTO ps_category_lang (id_category,id_shop,id_lang,name,link_rewrite,description,additional_description,meta_title,meta_description) VALUES (?,1,1,?,?,'','','','') ON DUPLICATE KEY UPDATE name=VALUES(name),link_rewrite=VALUES(link_rewrite)",[$id,$node['name'],$node['slug']]);
            runQuery('INSERT IGNORE INTO ps_category_shop (id_category,id_shop,position) VALUES (?,1,?)',[$id,$pos]);
            foreach ([1,2,3] as $group) runQuery('INSERT IGNORE INTO ps_category_group VALUES (?,?)',[$id,$group]);
            $seen[$id]=true;
        }
        $parent=$id;
    }
    $pid=$p['id'];
    runQuery('UPDATE ps_product SET id_category_default=? WHERE id_product=?',[$parent,$pid]);
    runQuery('UPDATE ps_product_shop SET id_category_default=? WHERE id_product=? AND id_shop=1',[$parent,$pid]);
    $pathIds=array_column($path,'id');
    foreach (array_diff([$p['section_id'],$p['category_id']],$pathIds) as $superseded) {
        runQuery('DELETE FROM ps_category_product WHERE id_product=? AND id_category=?',[$pid,$superseded]);
    }
    foreach ($pathIds as $category) {
        runQuery('INSERT IGNORE INTO ps_category_product (id_category,id_product,position) VALUES (?,?,?)',[$category,$pid,40000-$pid]);
    }
}
$pdo->commit();
if ($menu) Configuration::updateValue('MOD_BLOCKTOPMENU_ITEMS',implode(',',array_map(fn($id)=>'CAT'.$id,array_keys($menu))));
echo count($seen)." source categories reconciled\n";
