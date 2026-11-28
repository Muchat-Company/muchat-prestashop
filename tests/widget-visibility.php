<?php

require 'config/config.inc.php';
require_once 'modules/muchat/muchat.php';

function checkVisibility($result, $label)
{
    if (!$result) {
        throw new RuntimeException($label);
    }
}

function allowsPage($rules, $uri, $base = '/')
{
    return MuchatWidgetVisibility::matchesPage($rules, $uri, $base);
}

$defaults = MuchatWidgetVisibility::DEFAULTS;
checkVisibility(allowsPage($defaults, '/products'), 'empty exclusion list');
checkVisibility(!allowsPage(MuchatWidgetVisibility::fromForm('all', 'only', ''), '/'), 'empty inclusion list');
$r = MuchatWidgetVisibility::fromForm('all', 'only', "<front>\r\n/fa/راهنما/*\r\n/literal.+/\n/exact/\n/encoded%252Fslash");
checkVisibility(allowsPage($r, '/?utm=1') && allowsPage($r, '/shop/?utm=1', '/shop'), 'shop-relative front');
checkVisibility(!allowsPage($r, '/fa') && !allowsPage($r, '/index.php?controller=index'), 'front is the root path');
checkVisibility(allowsPage($r, '/store/fa/'.rawurlencode('راهنما').'/'.rawurlencode('ارسال').'?sort=2#top', '/store/'), 'Persian path with subfolder');
checkVisibility(!allowsPage($r, '/fa/راهنما'), 'wildcard does not include the parent directory');
checkVisibility(allowsPage($r, '/literal.+') && !allowsPage($r, '/literal123'), 'literal punctuation');
checkVisibility(allowsPage($r, '/encoded%252Fslash') && !allowsPage($r, '/encoded/slash'), 'decode once');
checkVisibility(!allowsPage($r, '/storehouse/exact/', '/store'), 'shop boundary');
checkVisibility(allowsPage($r, '/exact#top') && !allowsPage($r, '/other?q=/exact'), 'ignore query and fragment');
checkVisibility(!allowsPage($r, '/Exact'), 'case-sensitive path');
$r['mode'] = 'except';
checkVisibility(!allowsPage($r, '/') && !allowsPage($r, '/exact') && allowsPage($r, '/other'), 'exclusions');
$legacy = $r + ['pages' => ['cart']];
checkVisibility(allowsPage($legacy, '/cart'), 'retired page types do not apply hidden rules');
$r = MuchatWidgetVisibility::fromForm('all', 'only', '/'.rawurlencode('راهنما'));
checkVisibility(allowsPage($r, '/راهنما'), 'encoded pattern');
$deduplicated = MuchatWidgetVisibility::fromForm('all', 'only', "/cart/\n/cart\n/راهنما\n/".rawurlencode('راهنما'));
checkVisibility(['/cart', '/راهنما'] === $deduplicated['paths'], 'canonicalize and deduplicate saved paths');
foreach (['//elsewhere', 'https://example.test', '/path?x', '/path#x', '/%2e%2e/', '/bad%zx', '/***', '/'.str_repeat('x', 200)] as $bad) {
    try {
        MuchatWidgetVisibility::fromForm('all', 'only', "/ok\n\n".$bad);
    } catch (InvalidArgumentException $expected) {
        checkVisibility(3 === $expected->getCode(), 'report actual line number');
        continue;
    }
    throw new RuntimeException('Invalid path accepted: '.$bad);
}
try {
    MuchatWidgetVisibility::fromForm('all', 'only', implode("\n", array_fill(0, 101, '/ok')));
    throw new RuntimeException('101 nonempty lines accepted');
} catch (InvalidArgumentException $expected) {
    checkVisibility(101 === $expected->getCode(), '100-line limit');
}
MuchatStore::ensure(1);
MuchatStore::mergeSettings(1, ['connection_id' => 'visibility-test']);
MuchatStore::mergeSettings(1, ['widget_enabled' => false, 'widget_visibility' => $r], true);
$saved = MuchatStore::mergeSettings(1, ['connection_id' => 'visibility-reconnected', 'website_token' => 'test']);
checkVisibility(false === $saved['widget_enabled'] && $r === $saved['widget_visibility'], 'preferences survive credential rotation');
MuchatStore::save(1, 'settings', []);
$guest = new Customer();
$guest->is_guest = 1;
$guest->logged = true;
checkVisibility(!$guest->isLogged(), 'checkout guest is not a signed-in customer');
echo "WordPress-style path rules, shop root, Persian paths, exclusion and inclusion, invalid inputs, guest checkout and reconnect passed.\n";
