"""Exercise the installed ZIP over HTTP on the dedicated 8.2/9.2 local shops."""

import hashlib
import json
import secrets
import subprocess
from urllib.request import Request, urlopen
from urllib.error import HTTPError


def php(container, code):
    result = subprocess.run(
        ["docker", "exec", "-u", "www-data", "-i", container, "php"],
        input="<?php require 'config/config.inc.php'; require_once 'modules/muchat/muchat.php'; "
        + code,
        text=True,
        capture_output=True,
        check=False,
    )
    if result.returncode:
        raise RuntimeError((result.stderr or result.stdout)[-2000:])
    return result.stdout.strip()


def exercise(container, port):
    settings = php(container, "$r=MuchatStore::ensure(1); echo $r['settings'];")
    if (json.loads(settings) or {}).get("connection_id") not in (None, "benchmark"):
        raise RuntimeError("Smoke tests require an unconnected test shop")
    catalog, orders = (secrets.token_hex(32) for _ in range(2))
    fresh = {
        "connection_id": "smoke",
        "catalog": hashlib.sha256(catalog.encode()).hexdigest(),
        "orders": hashlib.sha256(orders.encode()).hexdigest(),
    }
    php(
        container,
        "MuchatStore::save(1,'settings',json_decode("
        + repr(json.dumps(fresh))
        + ",true));",
    )

    def call(op, key=catalog, **data):
        url = (
            f"http://localhost:{port}/index.php?fc=module&module=muchat&controller=api"
        )
        req = Request(
            url,
            data=json.dumps({"op": op, **data}).encode(),
            headers={"X-Muchat-Key": key, "Content-Type": "application/json"},
        )
        with urlopen(req, timeout=25) as r:
            return json.load(r)

    try:
        assert call("capabilities")["shop_id"] == 1
        assert call("changes")["public_cms_pages"] is True
        assert call("pages", limit=1)["enabled"] is True
        # An existing shop may still have the retired opt-out in its settings.
        php(container, "MuchatStore::mergeSettings(1, ['cms_enabled' => false], true);")
        assert call("pages", limit=1)["enabled"] is True
        ids = call("catalog", limit=3)["ids"]
        products = call("products", ids=ids)["products"]
        assert [p["id"] for p in products] == ids
        if port == 8096:
            sample = call("products", ids=[37189])["products"][0]
            assert any(v["price"] is not None for v in sample["offers"]), sample
            print(
                container,
                "sample",
                len(sample["offers"]),
                sample["currency"],
                "price",
                sample["offers"][0]["price"],
            )
        pid = int(ids[0])
        php(container, f"MuchatStore::mark(1,{pid});")
        rev = lambda: next(c for c in call("changes")["changes"] if int(c["id"]) == pid)
        old = rev()
        php(container, f"MuchatStore::mark(1,{pid});")
        call("ack", changes=[old])
        current = rev()
        assert int(current["revision"]) > int(old["revision"])
        call("ack", changes=[current])
        assert all(int(c["id"]) != pid for c in call("changes")["changes"])
        if port == 8097:
            sample = json.loads(
                php(
                    container,
                    "$o=new Order(1);echo json_encode(['reference'=>$o->reference,'customer'=>(int)$o->id_customer,'email'=>(new Customer($o->id_customer))->email]);",
                )
            )
            # The native US demo fixture stores its invoice phone in national format.
            digits = php(
                container,
                "$a=new Address((new Order(1))->id_address_invoice); echo preg_replace('/[^0-9]/', '', $a->phone);",
            )
            assert len(digits) == 10
            phone = {
                "phone": "+1" + digits,
                "phone_match": {"country": "US", "national": [digits]},
            }
            assert call(
                "orderLookup", orders, order_number=sample["reference"], **phone
            )["orders"]
            assert call(
                "orderLookup",
                orders,
                order_number=sample["reference"],
                email=sample["email"],
                **phone,
            )["orders"]
            assert not call(
                "orderLookup",
                orders,
                order_number=sample["reference"],
                email="different@example.test",
                **phone,
            )["orders"]
            assert not call(
                "orderLookup",
                orders,
                order_number=sample["reference"],
                phone="+12025550100",
            )["orders"]
            guest = call(
                "orderLookup",
                orders,
                order_number=sample["reference"],
                email=sample["email"],
            )
            assert guest["orders"] and guest["orders"][0]["details"], (
                "Missing guest order"
            )
            assert not call(
                "orderLookup",
                orders,
                order_number=sample["reference"],
                email="different@example.test",
            )["orders"]
            assert call(
                "orderLookup",
                orders,
                user_id=sample["customer"],
                order_number=sample["reference"],
            )["orders"]
            assert not call(
                "orderLookup",
                orders,
                user_id=2147483647,
                order_number=sample["reference"],
            )["orders"]
            assert (
                len(call("orderLookup", orders, user_id=sample["customer"])["orders"])
                <= 3
            )
        assert call(
            "orderLookup",
            orders,
            order_number="MUCHAT-NONEXISTENT",
            email="qa@example.test",
        ) == {"orders": []}
        try:
            call(
                "orderLookup",
                catalog,
                order_number="MUCHAT-NONEXISTENT",
                email="qa@example.test",
            )
        except HTTPError as exc:
            assert exc.code == 401
        else:
            raise AssertionError("wrong scope authorized")
        print(container, "passed")
    finally:
        php(
            container,
            "MuchatStore::save(1,'settings',json_decode(" + repr(settings) + ",true));",
        )


if __name__ == "__main__":
    exercise("muchat-prestashop-shop-1", 8096)
    exercise("muchat-ps82", 8097)
