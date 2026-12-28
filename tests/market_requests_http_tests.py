#!/usr/bin/env python3
"""HTTP integration checks for market reservation requests.

Run only against a disposable CityFix database containing the core, demo,
markets, and market-request schemas:
    python tests/market_requests_http_tests.py http://127.0.0.1:8090
"""
import os
import re
import sys
import time
from concurrent.futures import ThreadPoolExecutor

import requests


BASE = (sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8090").rstrip("/")
ADMIN_EMAIL = os.environ.get("CITYFIX_TEST_ADMIN_EMAIL", "admin@cityfix.tn")
ADMIN_PASSWORD = os.environ.get("CITYFIX_TEST_ADMIN_PASSWORD", "Admin@2026")
AGENT_EMAIL = os.environ.get("CITYFIX_TEST_AGENT_EMAIL", "agent@cityfix.tn")
AGENT_PASSWORD = os.environ.get("CITYFIX_TEST_AGENT_PASSWORD", "Agent@2026")
CITIZEN_EMAIL = os.environ.get("CITYFIX_TEST_CITIZEN_EMAIL", "citoyen@cityfix.tn")
CITIZEN_PASSWORD = os.environ.get("CITYFIX_TEST_CITIZEN_PASSWORD", "Citoyen@2026")
OTHER_CITIZEN_EMAIL = os.environ.get("CITYFIX_TEST_OTHER_CITIZEN_EMAIL", "rania.kefi@exemple.com")
OTHER_CITIZEN_PASSWORD = os.environ.get("CITYFIX_TEST_OTHER_CITIZEN_PASSWORD", "Citoyen@2026")
STAMP = str(time.time_ns())
CHECKS = 0


def check(label, condition):
    global CHECKS
    CHECKS += 1
    print(f"[{'OK' if condition else 'FAIL'}] {label}")
    if not condition:
        raise AssertionError(label)


def url(action, **params):
    query = "&".join(f"{key}={value}" for key, value in params.items())
    return f"{BASE}/index.php?action={action}" + (f"&{query}" if query else "")


def csrf(session, action, **params):
    response = session.get(url(action, **params), timeout=15)
    match = re.search(r'name="csrf_token" value="([a-f0-9]{64})"', response.text)
    if response.status_code != 200 or not match:
        raise AssertionError(f"Unable to load CSRF token from {action}: HTTP {response.status_code}")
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


def create_market(admin, name):
    token = csrf(admin, "admin_market_create")
    response = admin.post(
        url("admin_market_store"),
        data={
            "csrf_token": token,
            "nom": name,
            "adresse": f"Adresse de test {STAMP}",
            "description": "Marché créé pour le test isolé.",
            "statut": "actif",
        },
        allow_redirects=False,
        timeout=15,
    )
    if response.status_code != 302:
        raise AssertionError(f"Market creation failed: HTTP {response.status_code}")
    page = admin.get(url("admin_markets"), timeout=15).text
    for row in re.findall(r"<tr>(.*?)</tr>", page, re.DOTALL):
        if name in row:
            match = re.search(r"action=admin_market_show&amp;id=(\d+)", row)
            if match:
                return int(match.group(1))
    raise AssertionError(f"Created market not found: {name}")


def create_location(admin, market_id, number):
    token = csrf(admin, "admin_location_create", id_marche=market_id)
    response = admin.post(
        url("admin_location_store"),
        data={
            "csrf_token": token,
            "id_marche": str(market_id),
            "numero": number,
            "superficie": "12.50",
            "prix": "25.00",
            "disponibilite": "disponible",
        },
        allow_redirects=False,
        timeout=15,
    )
    if response.status_code != 302:
        raise AssertionError(f"Location creation failed: HTTP {response.status_code}")
    page = admin.get(url("admin_locations", id_marche=market_id), timeout=15).text
    for row in re.findall(r"<tr>(.*?)</tr>", page, re.DOTALL):
        if f"<strong>{number}</strong>" in row:
            match = re.search(r"action=admin_location_show&amp;id=(\d+)", row)
            if match:
                return int(match.group(1))
    raise AssertionError(f"Created location not found: {number}")


def create_request(citizen, location_id, message):
    token = csrf(citizen, "market_request_create", id=location_id)
    response = citizen.post(
        url("market_request_store"),
        data={"csrf_token": token, "location_id": str(location_id), "message": message},
        allow_redirects=False,
        timeout=15,
    )
    if response.status_code != 302:
        raise AssertionError(f"Request creation failed: HTTP {response.status_code}")
    match = re.search(r"market_request_show(?:&amp;|&)id=(\d+)", response.headers.get("Location", ""))
    if not match:
        raise AssertionError("Request creation did not redirect to its detail page")
    return int(match.group(1))


def post_action(session, action, token_action, request_id, extra=None, token_params=None):
    token = csrf(session, token_action, **(token_params or {"id": request_id}))
    data = {"csrf_token": token, "id": str(request_id)}
    data.update(extra or {})
    return session.post(url(action), data=data, allow_redirects=False, timeout=20)


def accept_concurrently(session, request_id):
    return post_action(session, "admin_market_request_accept", "admin_market_request_show", request_id)


def main():
    admin, response = login(ADMIN_EMAIL, ADMIN_PASSWORD)
    check("Admin login succeeds", response.status_code == 302)
    check("Admin retains market-management access", admin.get(url("admin_markets"), timeout=15).status_code == 200)
    check("Admin can access the request back office", admin.get(url("admin_market_requests"), timeout=15).status_code == 200)

    agent, response = login(AGENT_EMAIL, AGENT_PASSWORD)
    check("Agent login succeeds", response.status_code == 302)
    check("Agent can manage reservation requests", agent.get(url("admin_market_requests"), timeout=15).status_code == 200)
    check("Agent without markets.manage cannot manage markets", agent.get(url("admin_markets"), allow_redirects=False, timeout=15).status_code == 403)

    citizen, response = login(CITIZEN_EMAIL, CITIZEN_PASSWORD)
    check("Citizen login succeeds", response.status_code == 302)
    check("Citizen cannot access agent request routes", citizen.get(url("admin_market_requests"), allow_redirects=False, timeout=15).status_code == 403)
    other, response = login(OTHER_CITIZEN_EMAIL, OTHER_CITIZEN_PASSWORD)
    check("Second citizen login succeeds", response.status_code == 302)

    market_id = create_market(admin, f"Demandes test {STAMP}")
    location_a = create_location(admin, market_id, "R-A")
    location_b = create_location(admin, market_id, "R-B")
    location_c = create_location(admin, market_id, "R-C")

    own_request = create_request(citizen, location_a, "Message initial de test.")
    own_page = citizen.get(url("market_request_show", id=own_request), timeout=15)
    check("Citizen can consult their own request", own_page.status_code == 200 and "En attente" in own_page.text)
    invalid_csrf = citizen.post(
        url("market_request_store"),
        data={"csrf_token": "0" * 64, "location_id": str(location_a), "message": "CSRF invalide"},
        allow_redirects=False,
        timeout=15,
    )
    own_list = citizen.get(url("market_requests"), timeout=15)
    check("Invalid CSRF token prevents request creation", invalid_csrf.status_code == 302 and "CSRF invalide" not in own_list.text)
    other_page = other.get(url("market_request_show", id=own_request), allow_redirects=False, timeout=15)
    check("Citizen cannot consult another citizen's request", other_page.status_code == 404)
    foreign_update = other.post(
        url("market_request_update"),
        data={
            "csrf_token": csrf(other, "market_requests"),
            "id": str(own_request),
            "location_id": str(location_a),
            "message": "Modification interdite.",
        },
        allow_redirects=False,
        timeout=15,
    )
    check("Citizen cannot modify another citizen's request", foreign_update.status_code == 404)

    edit_token = csrf(citizen, "market_request_edit", id=own_request)
    edit_response = citizen.post(
        url("market_request_update"),
        data={
            "csrf_token": edit_token,
            "id": str(own_request),
            "location_id": str(location_b),
            "message": "Message modifié par le citoyen.",
        },
        allow_redirects=False,
        timeout=15,
    )
    edited_page = citizen.get(url("market_request_show", id=own_request), timeout=15)
    check("Citizen can edit a pending request", edit_response.status_code == 302 and "Message modifié" in edited_page.text)

    agent_edit_token = csrf(agent, "admin_market_request_edit", id=own_request)
    agent_edit = agent.post(
        url("admin_market_request_update"),
        data={
            "csrf_token": agent_edit_token,
            "id": str(own_request),
            "location_id": str(location_c),
            "message": "Correction apportée par l’agent.",
        },
        allow_redirects=False,
        timeout=15,
    )
    check("Agent can correct authorized fields on a pending request", agent_edit.status_code == 302)

    cancel_token = csrf(citizen, "market_request_show", id=own_request)
    cancelled = citizen.post(
        url("market_request_cancel"),
        data={"csrf_token": cancel_token, "id": str(own_request)},
        allow_redirects=False,
        timeout=15,
    )
    cancelled_page = citizen.get(url("market_request_show", id=own_request), timeout=15)
    check("Citizen can cancel a pending request", cancelled.status_code == 302 and "Annulée" in cancelled_page.text)
    check("Treated request cannot be edited by its citizen", citizen.get(url("market_request_edit", id=own_request), allow_redirects=False, timeout=15).status_code == 403)
    check("Citizen cancellation endpoint requires POST", citizen.get(url("market_request_cancel", id=own_request), allow_redirects=False, timeout=15).status_code == 405)

    accepted_request = create_request(citizen, location_a, "Demande à accepter.")
    competing_request = create_request(other, location_a, "Demande concurrente.")
    agent_edit_page = agent.get(url("admin_market_request_edit", id=accepted_request), timeout=15)
    agent_edit_token = csrf(agent, "admin_market_request_edit", id=accepted_request)
    agent_edit_result = agent.post(
        url("admin_market_request_update"),
        data={
            "csrf_token": agent_edit_token,
            "id": str(accepted_request),
            "location_id": str(location_a),
            "message": "Demande corrigée avant décision.",
        },
        allow_redirects=False,
        timeout=15,
    )
    check("Agent edit page and pending correction work", agent_edit_page.status_code == 200 and agent_edit_result.status_code == 302)

    accepted = post_action(agent, "admin_market_request_accept", "admin_market_request_show", accepted_request)
    accepted_page = admin.get(url("admin_market_request_show", id=accepted_request), timeout=15)
    market_page = requests.get(url("market_show", id=market_id), timeout=15)
    check("Agent accepts a request and records processor history", accepted.status_code == 302 and "Acceptée" in accepted_page.text and "Hammami" in accepted_page.text)
    check("Accepting a request makes its location occupied", "Occupé" in market_page.text)
    check("Citizen cannot edit an accepted request", citizen.get(url("market_request_edit", id=accepted_request), allow_redirects=False, timeout=15).status_code == 403)
    treated_update = citizen.post(
        url("market_request_update"),
        data={
            "csrf_token": csrf(citizen, "market_requests"),
            "id": str(accepted_request),
            "location_id": str(location_a),
            "message": "Modification interdite après traitement.",
        },
        allow_redirects=False,
        timeout=15,
    )
    check("Citizen cannot modify a treated request by POST", treated_update.status_code == 403)
    location_edit_token = csrf(admin, "admin_location_edit", id=location_a)
    availability_edit = admin.post(
        url("admin_location_update"),
        data={
            "csrf_token": location_edit_token,
            "id": str(location_a),
            "id_marche": str(market_id),
            "numero": "R-A",
            "superficie": "12.50",
            "prix": "25.00",
            "disponibilite": "disponible",
        },
        allow_redirects=False,
        timeout=15,
    )
    check("Accepted location cannot be made available again", availability_edit.status_code == 200 and "doit rester occupé" in availability_edit.text)
    delete_token = csrf(admin, "admin_location_show", id=location_a)
    blocked_location_delete = admin.post(
        url("admin_location_delete"),
        data={"csrf_token": delete_token, "id": str(location_a)},
        allow_redirects=False,
        timeout=15,
    )
    check("Location with request history cannot be deleted", blocked_location_delete.status_code == 302)

    competing_accept = post_action(agent, "admin_market_request_accept", "admin_market_request_show", competing_request)
    competing_page = agent.get(url("admin_market_request_show", id=competing_request), timeout=15)
    check("Occupied location cannot be assigned to another request", competing_accept.status_code == 302 and "En attente" in competing_page.text and "Acceptée" not in competing_page.text)
    check("Agent acceptance endpoint requires POST", agent.get(url("admin_market_request_accept", id=competing_request), allow_redirects=False, timeout=15).status_code == 405)
    invalid_accept = agent.post(
        url("admin_market_request_accept"),
        data={"csrf_token": "0" * 64, "id": str(competing_request)},
        allow_redirects=False,
        timeout=15,
    )
    check("Invalid CSRF token prevents an agent decision", invalid_accept.status_code == 302)

    rejected_request = create_request(other, location_b, "Demande à rejeter.")
    missing_reason = post_action(agent, "admin_market_request_reject", "admin_market_request_show", rejected_request, {"motif_rejet": ""})
    check("Rejection requires a reason", missing_reason.status_code == 200 and "obligatoire" in missing_reason.text.lower())
    rejection = post_action(
        agent,
        "admin_market_request_reject",
        "admin_market_request_show",
        rejected_request,
        {"motif_rejet": "Dossier incomplet pour le test."},
    )
    rejected_page = other.get(url("market_request_show", id=rejected_request), timeout=15)
    rejected_market = requests.get(url("market_show", id=market_id), timeout=15)
    check("Agent rejects with a reason and stores history", rejection.status_code == 302 and "Rejetée" in rejected_page.text and "Dossier incomplet" in rejected_page.text)
    check("Rejected request does not occupy its location", "R-B" in rejected_market.text and "Disponible" in rejected_market.text)

    concurrent_a = create_request(citizen, location_c, "Demande concurrente A.")
    concurrent_b = create_request(other, location_c, "Demande concurrente B.")
    agent_two, response = login(AGENT_EMAIL, AGENT_PASSWORD)
    check("Second agent session is authenticated", response.status_code == 302)
    with ThreadPoolExecutor(max_workers=2) as pool:
        futures = [
            pool.submit(accept_concurrently, agent, concurrent_a),
            pool.submit(accept_concurrently, agent_two, concurrent_b),
        ]
        concurrent_responses = [future.result(timeout=30) for future in futures]
    concurrent_pages = [
        admin.get(url("admin_market_request_show", id=request_id), timeout=15).text
        for request_id in (concurrent_a, concurrent_b)
    ]
    accepted_count = sum("Acceptée" in page for page in concurrent_pages)
    check("Concurrent acceptance yields only one winner", all(response.status_code == 302 for response in concurrent_responses) and accepted_count == 1)

    filtered = agent.get(
        url("admin_market_requests", statut="rejetee", market_id=market_id, date=time.strftime("%Y-%m-%d"), q="R-B"),
        timeout=15,
    )
    check("Back-office status, market, date, and search filters apply", filtered.status_code == 200 and f"#{rejected_request}" in filtered.text)

    print(f"\n{CHECKS}/{CHECKS} reservation integration checks passed")
    return 0


if __name__ == "__main__":
    sys.exit(main())
