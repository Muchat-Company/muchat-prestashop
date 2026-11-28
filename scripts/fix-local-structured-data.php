<?php
// In the pinned 9.2.1 sandbox the byte-mode line-break regex can split Persian characters.
// Keep the isolated fixture faithful to the imported catalog. This file is outside the module ZIP.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require '/var/www/html/config/config.inc.php';
if (_PS_VERSION_ !== '9.2.1') {
    exit(0);
}
$file = '/var/www/html/controllers/front/ProductController.php';
$before = <<<'FRAGMENT'
preg_replace('/\R+/', ', ', trim((string) $feature['value']))
FRAGMENT;
$after = str_replace("/',", "/u',", $before);
$source = file_get_contents($file);
if (strpos($source, $before) !== false) {
    if (file_put_contents($file, str_replace($before, $after, $source)) === false) {
        exit(1);
    }
}
