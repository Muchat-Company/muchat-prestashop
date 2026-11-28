<?php
require 'config/config.inc.php';
require_once 'modules/muchat/muchat.php';
$db = Db::getInstance();
$p = _DB_PREFIX_;
$lang = (int) Configuration::get('PS_LANG_DEFAULT');
foreach ([
    'cms' => 'id_cms INT,id_cms_category INT,active INT,indexation INT',
    'cms_shop' => 'id_cms INT,id_shop INT',
    'cms_lang' => 'id_cms INT,id_shop INT,id_lang INT,meta_title VARCHAR(40),link_rewrite VARCHAR(40),content TEXT',
    'cms_category' => 'id_cms_category INT,id_parent INT,active INT',
    'cms_category_shop' => 'id_cms_category INT,id_shop INT',
] as $name => $columns) {
    $db->execute("CREATE TEMPORARY TABLE $p$name ($columns)");
}
$db->execute("INSERT INTO {$p}cms_category VALUES (1,0,1),(2,1,0),(3,2,1),(4,1,1)");
$db->execute("INSERT INTO {$p}cms_category_shop VALUES (1,1),(2,1),(3,1),(4,2)");
$db->execute("INSERT INTO {$p}cms VALUES (11,1,1,1),(12,1,1,0),(13,3,1,1),(14,1,0,1),(15,1,1,1),(16,4,1,1),(17,1,1,1)");
foreach (range(11,17) as $id) {
    $shop = $id === 15 ? 2 : 1;
    $db->execute("INSERT INTO {$p}cms_shop VALUES ($id,$shop)");
    $db->execute("INSERT INTO {$p}cms_lang VALUES ($id,$shop,$lang,'Test page','page','<p>Delivery</p><p>Terms</p>')");
}
$cursor = 0;
$found = [];
do {
    $page = MuchatCatalog::pages(1, $cursor, 1);
    foreach ($page['pages'] as $doc) {
        if ($doc['text'] !== "Delivery\nTerms" || empty($doc['url'])) {
            throw new RuntimeException('Page text or native URL missing');
        }
        $found[] = $doc['id'];
    }
    if ($page['more'] && $page['after'] <= $cursor) {
        throw new RuntimeException('Empty visible slice did not advance');
    }
    $cursor = $page['after'];
} while ($page['more']);
if ($found !== [11, 17]) {
    throw new RuntimeException('CMS scope or visibility mismatch');
}
echo "Public CMS pages, unpublished and noindex pages, ancestor categories and shop isolation passed.".PHP_EOL;
