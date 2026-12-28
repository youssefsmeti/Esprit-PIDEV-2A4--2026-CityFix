#!/usr/bin/env python3
"""HTTP integration tests for the municipal markets module.

Run against an isolated CityFix database containing cityfix.sql,
demo_data.sql, and markets.sql:
    python tests/markets_http_tests.py http://localhost/CityFix
"""
import os
import re
import sys
import time

import requests


BASE = (sys.argv[1] if len(sys.argv) > 1 else "http://localhost/CityFix").rstrip("/")
ADMIN_EMAIL = os.environ.get("CITYFIX_TEST_ADMIN_EMAIL", "admin@cityfix.tn")
ADMIN_PASSWORD = os.environ.get("CITYFIX_TEST_ADMIN_PASSWORD", "Admin@2026")
SALT = str(time.time_ns())
RESULTS = []
CREATED_MARKETS = []
CREATED_LOCATIONS = []


def url(action, **params):
    query = "&".join(f"{key}={value}" for key, value in params.items())
    return f"{BASE}/index.php?action={action}" + (f"&{query}" if query else "")


def check(label, condition):
    RESULTS.append((label, bool(condition)))
    print(f"[{'OK' if condition else 'FAIL'}] {label}")
    if not condition:
        raise AssertionError(label)


def csrf(session, action, **params):
    response = session.get(url(action, **params), timeout=15)
    match = re.search(r'name="csrf_token" value="([a-f0-9]{64})"', response.text)
    if response.status_code != 200 or not match:
        raise AssertionError(f"Could not load CSRF token for {action}: HTTP {response.status_code}")
    return match.group(1)


def login(email, password):
    session = requests.Session()
    token = csrf(session, "login")
    response = session.post(
        url("login"),
        data={"csrf_token": token, "email": email, "password": password},
        allow_redirects=False,
        timeout=15,
    )
    return session, response


def market_id(session, name):
    html = session.get(url("admin_markets"), timeout=15).text
    for row in re.findall(r"<tr>(.*?)</tr>", html, re.DOTALL):
        if name in row:
            match = re.search(r'action=admin_market_show&amp;id=(\d+)', row)
            if match:
                return int(match.group(1))
    return 0


def location_id(session, market, number):
    html = session.get(url("admin_locations", id_marche=market), timeout=15).text
    for row in re.findall(r"<tr>(.*?)</tr>", html, re.DOTALL):
        if f"<strong>{number}</strong>" in row:
            match = re.search(r'action=admin_location_show&amp;id=(\d+)', row)
            if match:
                return int(match.group(1))
    raise AssertionError(f"Location was not found: {number} in market {market}")


def create_market(session, name, status="actif"):
    token = csrf(session, "admin_market_create")
    response = session.post(
        url("admin_market_store"),
        data={
            "csrf_token": token,
            "nom": name,
            "adresse": f"Adresse de test {SALT}",
            "description": f"Description de test {SALT}",
            "statut": status,
        },
        allow_redirects=False,
        timeout=15,
    )
    if response.status_code != 302:
        raise AssertionError(f"Market creation failed: HTTP {response.status_code}")
    identifier = market_id(session, name)
    if not identifier:
        raise AssertionError(f"Created market was not found: {name}")
    CREATED_MARKETS.append(identifier)
    return identifier


def create_location(session, market, number, area="12.50", price="0", availability="disponible"):
    token = csrf(session, "admin_location_create", id_marche=market)
    response = session.post(
        url("admin_location_store"),
        data={
            "csrf_token": token,
            "id_marche": str(market),
            "numero": number,
            "superficie": area,
            "prix": price,
            "disponibilite": availability,
        },
        allow_redirects=False,
        timeout=15,
    )
    return response


def cleanup(admin):
    for identifier in CREATED_LOCATIONS:
        token = csrf(admin, "admin_locations")
        admin.post(
            url("admin_location_delete"),
            data={"csrf_token": token, "id": identifier},
            timeout=15,
        )
    CREATED_LOCATIONS.clear()
    for identifier in CREATED_MARKETS:
        token = csrf(admin, "admin_market_show", id=identifier)
        admin.post(
            url("admin_market_delete"),
            data={"csrf_token": token, "id": identifier},
            timeout=15,
        )
    CREATED_MARKETS.clear()


def main():
    admin, response = login(ADMIN_EMAIL, ADMIN_PASSWORD)
    check("Admin login succeeds", response.status_code == 302 and "action=dashboard" in response.headers.get("Location", ""))

    anonymous = requests.Session()
    response = anonymous.get(url("admin_markets"), allow_redirects=False, timeout=15)
    check("Administrative market routes require authentication", response.status_code == 302)

    citizen, response = login("citoyen@cityfix.tn", "Citoyen@2026")
    check("Citizen login succeeds", response.status_code == 302)
    response = citizen.get(url("admin_locations"), allow_redirects=False, timeout=15)
    check("Administrative market routes enforce permission", response.status_code == 403)

    response = admin.get(url("admin_market_delete"), allow_redirects=False, timeout=15)
    check("Market deletion by GET is rejected", response.status_code == 405)

    market_a = create_market(admin, f"Marché test {SALT}")
    market_b = create_market(admin, f"Marché secondaire {SALT}")
    market_hidden = create_market(admin, f"Marché inactif {SALT}", "inactif")

    public_list = requests.get(url("markets"), timeout=15)
    check("Public list includes active markets", f"Marché test {SALT}" in public_list.text)
    check("Public list hides inactive markets", f"Marché inactif {SALT}" not in public_list.text)
    check("Public list labels empty markets correctly", "Aucun emplacement" in public_list.text)

    available = create_location(admin, market_a, "A-01", area="12.50", price="0", availability="disponible")
    check("Location with zero price is accepted", available.status_code == 302)
    if available.status_code == 302:
        CREATED_LOCATIONS.append(location_id(admin, market_a, "A-01"))
    occupied = create_location(admin, market_a, "A-02", area="8.25", price="15.50", availability="occupe")
    check("Occupied location is accepted", occupied.status_code == 302)
    if occupied.status_code == 302:
        CREATED_LOCATIONS.append(location_id(admin, market_a, "A-02"))

    same_number_other_market = create_location(admin, market_b, "A-01")
    check("Same location number is allowed in another market", same_number_other_market.status_code == 302)
    if same_number_other_market.status_code == 302:
        CREATED_LOCATIONS.append(location_id(admin, market_b, "A-01"))
    filtered = admin.get(url("admin_locations", id_marche=market_a, disponibilite="disponible"), timeout=15)
    check("Location filters apply market and availability", "A-01" in filtered.text and "A-02" not in filtered.text)

    token = csrf(admin, "admin_location_create")
    invalid = admin.post(
        url("admin_location_store"),
        data={
            "csrf_token": token,
            "id_marche": str(market_a),
            "numero": "INVALID-AREA",
            "superficie": "0",
            "prix": "-1",
            "disponibilite": "disponible",
        },
        timeout=15,
    )
    check("Zero area and negative price are rejected",
          "nombre positif" in invalid.text.lower() and "prix" in invalid.text.lower())

    token = csrf(admin, "admin_location_create")
    invalid_market = admin.post(
        url("admin_location_store"),
        data={
            "csrf_token": token,
            "id_marche": "999999999",
            "numero": "INVALID-MARKET",
            "superficie": "1",
            "prix": "0",
            "disponibilite": "disponible",
        },
        timeout=15,
    )
    check("Nonexistent market is rejected", "marché existant" in invalid_market.text.lower())

    token = csrf(admin, "admin_location_create")
    duplicate = admin.post(
        url("admin_location_store"),
        data={
            "csrf_token": token,
            "id_marche": str(market_a),
            "numero": "A-01",
            "superficie": "1",
            "prix": "0",
            "disponibilite": "disponible",
        },
        timeout=15,
    )
    check("Duplicate number in the same market is rejected", "existe déjà" in duplicate.text)

    public_detail = requests.get(url("market_show", id=market_a), timeout=15)
    check("Public detail displays area, TND price, and occupied state",
          "12.50" in public_detail.text and "TND" in public_detail.text and "Occupé" in public_detail.text)
    check("Public market remains visible when some locations are occupied",
          f"Marché test {SALT}" in public_detail.text and "Disponible" in public_detail.text)

    first_location = location_id(admin, market_a, "A-01")
    location_page = admin.get(url("admin_location_show", id=first_location), timeout=15)
    check("Administrative location detail is available", location_page.status_code == 200 and "A-01" in location_page.text)

    token = csrf(admin, "admin_location_edit", id=first_location)
    update_location = admin.post(
        url("admin_location_update"),
        data={
            "csrf_token": token,
            "id": str(first_location),
            "id_marche": str(market_a),
            "numero": "A-01",
            "superficie": "13.75",
            "prix": "20.00",
            "disponibilite": "occupe",
        },
        allow_redirects=False,
        timeout=15,
    )
    check("Location update changes its data and availability", update_location.status_code == 302)
    full_detail = requests.get(url("market_show", id=market_a), timeout=15)
    check("Market with all locations occupied stays visible as full",
          f"Marché test {SALT}" in full_detail.text and "Complet" in full_detail.text)

    token = csrf(admin, "admin_market_edit", id=market_a)
    update_market = admin.post(
        url("admin_market_update"),
        data={
            "csrf_token": token,
            "id": str(market_a),
            "nom": f"Marché renommé {SALT}",
            "adresse": f"Adresse modifiée {SALT}",
            "description": f"Description modifiée {SALT}",
            "statut": "actif",
        },
        allow_redirects=False,
        timeout=15,
    )
    check("Market update persists new information", update_market.status_code == 302
          and f"Marché renommé {SALT}" in admin.get(url("admin_market_show", id=market_a)).text)

    token = csrf(admin, "admin_location_show", id=first_location)
    blocked_delete = admin.post(
        url("admin_market_delete"),
        data={"csrf_token": token, "id": str(market_a)},
        allow_redirects=False,
        timeout=15,
    )
    check("Market with locations cannot be deleted", blocked_delete.status_code == 302
          and "action=admin_market_show" in blocked_delete.headers.get("Location", ""))
    delete_page = requests.compat.urljoin(BASE + "/", blocked_delete.headers["Location"])
    check("Delete failure explains the child-location rule",
          "emplacements" in admin.get(delete_page, timeout=15).text.lower())

    token = csrf(admin, "admin_market_create")
    csrf_failure = admin.post(
        url("admin_market_store"),
        data={"csrf_token": "0" * 64, "nom": f"CSRF {SALT}", "adresse": "Test",
              "description": "Test", "statut": "actif"},
        allow_redirects=False,
        timeout=15,
    )
    check("Invalid CSRF token prevents market creation", csrf_failure.status_code == 302)

    hidden_page = requests.get(url("market_show", id=market_hidden), timeout=15)
    check("Inactive market detail is hidden publicly", hidden_page.status_code == 404)

    token = csrf(admin, "admin_location_show", id=first_location)
    deleted_location = admin.post(
        url("admin_location_delete"),
        data={"csrf_token": token, "id": str(first_location)},
        allow_redirects=False,
        timeout=15,
    )
    check("Location deletion succeeds via POST", deleted_location.status_code == 302)
    CREATED_LOCATIONS.remove(first_location)
    check("Deleted location is no longer available", admin.get(url("admin_location_show", id=first_location)).status_code == 404)

    token = csrf(admin, "admin_market_show", id=market_hidden)
    deleted_market = admin.post(
        url("admin_market_delete"),
        data={"csrf_token": token, "id": str(market_hidden)},
        allow_redirects=False,
        timeout=15,
    )
    check("Empty market can be deleted", deleted_market.status_code == 302)
    CREATED_MARKETS.remove(market_hidden)
    check("Deleted market is no longer available", admin.get(url("admin_market_show", id=market_hidden)).status_code == 404)

    print(f"\n{sum(ok for _, ok in RESULTS)}/{len(RESULTS)} market integration checks passed")
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    finally:
        session, response = login(ADMIN_EMAIL, ADMIN_PASSWORD)
        if response.status_code == 302:
            cleanup(session)
