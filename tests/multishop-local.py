"""Verify grant, product, event and order isolation between two shops on one disposable installation."""

import hashlib
import json
import runpy
import secrets
import sys
from pathlib import Path
from urllib.parse import urlsplit
from urllib.error import HTTPError
from urllib.request import Request, urlopen

container, port = sys.argv[1:]
if not container.startswith("muchat-compat-"):
    raise SystemExit("Multishop fixture requires a disposable compatibility shop")
php = runpy.run_path(str(Path(__file__).with_name("module-smoke.py")))["php"]
keys = [secrets.token_hex(32) for _ in range(2)]
hashes = [hashlib.sha256(k.encode()).hexdigest() for k in keys]
fixture = (
    """
Configuration::updateGlobalValue('PS_MULTISHOP_FEATURE_ACTIVE', 1);
$first = new Shop(1);
$copy = new Shop();
$copy->name='Muchat QA second';
$copy->active=1;
$copy->id_shop_group=$first->id_shop_group;
$copy->id_category=$first->id_category;
$copy->theme_name=$first->theme_name;
if (!$copy->add()) exit(2);
$_POST['categoryBox'] = [];
$copy->copyShopData(1, ['lang'=>true, 'currency'=>true, 'country'=>true, 'group'=>true, 'category'=>true,
    'product'=>true, 'product_attribute'=>true, 'attribute_group'=>true, 'stock_available'=>true, 'module'=>true, 'hook_module'=>true]);
$url = new ShopUrl();
$url->id_shop=$copy->id;
$url->domain=$url->domain_ssl='second.muchat.test:PORT';
$url->physical_uri='/';
$url->virtual_uri='';
$url->main=1;
$url->active=1;
if (!$url->add()) exit(3);
$id=(int) Db::getInstance()->getValue('SELECT MIN(id_product) FROM '._DB_PREFIX_.'product_shop WHERE id_shop=1');
Db::getInstance()->update('product_shop',['active'=>0],'id_shop='.(int)$copy->id.' AND id_product='.$id);
foreach ([1=>'GRANT1',(int)$copy->id=>'GRANT2'] as $shop=>$hash) {
    MuchatStore::ensure($shop);
    MuchatStore::save($shop,'settings',['connection_id'=>'test','catalog'=>$hash,'orders'=>$hash]);
}
MuchatStore::mark(1,$id);
$order=new Order(1);
echo json_encode([(int)$copy->id,$id,(int)$order->id_customer,$order->reference]);
""".replace("PORT", port)
    .replace("GRANT1", hashes[0])
    .replace("GRANT2", hashes[1])
)
shop2, product, customer, reference = json.loads(php(container, fixture))


def call(shop, key, op, **kwargs):
    host = "localhost" if shop == 1 else "second.muchat.test"
    req = Request(
        f"http://127.0.0.1:{port}/index.php?fc=module&module=muchat&controller=api",
        data=json.dumps({"op": op, **kwargs}).encode(),
        headers={
            "Host": f"{host}:{port}",
            "X-Muchat-Key": key,
            "Content-Type": "application/json",
        },
    )
    with urlopen(req, timeout=15) as response:
        return json.load(response)


first, second = keys
assert call(1, first, "capabilities")["shop_id"] == 1
assert call(shop2, second, "capabilities")["shop_id"] == shop2
for shop, wrong in [(1, second), (shop2, first)]:
    try:
        call(shop, wrong, "capabilities")
    except HTTPError as error:
        assert error.code == 401
    else:
        raise AssertionError("Other shop's grant accepted")
assert not call(1, first, "products", ids=[product])["products"][0].get("removed")
assert call(shop2, second, "products", ids=[product])["products"] == [
    {"id": product, "removed": True}
]
changes = call(1, first, "changes")["changes"]
assert any(int(c["id"]) == product for c in changes)
call(shop2, second, "ack", changes=changes)
assert call(1, first, "changes")["changes"] == changes
if reference:
    assert call(1, first, "orderLookup", user_id=customer, order_number=reference)[
        "orders"
    ]
    assert not call(
        shop2, second, "orderLookup", user_id=customer, order_number=reference
    )["orders"]
php(container, f"""
foreach ([1=>'all', {int(shop2)}=>'members'] as $id=>$audience) {{
    MuchatStore::mergeSettings($id, ['website_token'=>'widget-test', 'widget_enabled'=>true,
        'widget_visibility'=>MuchatWidgetVisibility::fromForm($audience, 'only', '<front>')], true);
}}
""")
for host, visible in [("localhost", True), ("second.muchat.test", False)]:
    request = Request(f"http://127.0.0.1:{port}/", headers={"Host": f"{host}:{port}"})
    with urlopen(request, timeout=20) as response:
        assert urlsplit(response.url).hostname == "127.0.0.1"
        assert (b'muchat-widget-config' in response.read()) == visible, host
print(
    "Two shops isolated widget audience, credentials, product visibility, acknowledgments and order ownership."
)
