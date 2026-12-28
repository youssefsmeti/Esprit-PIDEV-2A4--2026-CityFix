#!/usr/bin/env python3
"""
CITYFIX — Test de bout en bout des Passkeys (U07) avec un authentificateur LOGICIEL.

Le script joue le rôle du navigateur et de la clé de sécurité : il crée une vraie paire de
clés ECDSA P-256, construit les réponses WebAuthn (attestation « none », assertion signée)
et les envoie au serveur, qui les vérifie avec web-auth/webauthn-lib comme pour une vraie Passkey.
Il ne remplace pas un essai dans un vrai navigateur (Windows Hello, téléphone...), mais il
prouve que la vérification côté serveur fonctionne.

Prérequis : mêmes que tests/http_tests.py (base de test, mode e-mail 'log', passkeys.local.php)
            + pip install requests cbor2 cryptography
Lancement (depuis le dossier CityFix) :
  python tests/webauthn_tests.py http://localhost/CityFix
  3e argument facultatif : origine déclarée dans config/passkeys.local.php (défaut http://localhost)
"""
import base64
import hashlib
import json
import os
import re
import sys

import cbor2
import requests
from cryptography.hazmat.primitives import hashes
from cryptography.hazmat.primitives.asymmetric import ec

BASE = (sys.argv[1] if len(sys.argv) > 1 else "http://localhost/CityFix").rstrip("/")
MAIL_LOG = sys.argv[2] if len(sys.argv) > 2 and sys.argv[2] else os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "storage", "logs", "mail.log")
ORIGIN = sys.argv[3] if len(sys.argv) > 3 else "http://localhost"
RESULTS = []

EMAIL, PASSWORD = "passkey.test@exemple.com", "Secret123"


def url(action, **params):
    q = "&".join(f"{k}={v}" for k, v in params.items())
    return f"{BASE}/index.php?action={action}" + (f"&{q}" if q else "")


def check(test_id, label, condition, detail=""):
    RESULTS.append(bool(condition))
    print(f"[{'OK ' if condition else 'ÉCHEC'}] {test_id} — {label}" + (f"  ({detail})" if detail and not condition else ""))


def b64u(data):
    return base64.urlsafe_b64encode(data).rstrip(b"=").decode()


def unb64u(text):
    return base64.urlsafe_b64decode(text + "=" * (-len(text) % 4))


def csrf(session, action, **params):
    m = re.search(r'name="csrf_token" value="([a-f0-9]{64})"', session.get(url(action, **params)).text)
    return m.group(1) if m else ""


def last_code(email):
    with open(MAIL_LOG, encoding="utf-8") as f:
        entries = f.read().split("\n\n")
    for entry in reversed(entries):
        if f"<{email}>" in entry:
            m = re.search(r"Code de vérification CITYFIX : (\d{6})", entry)
            if m:
                return m.group(1)
    return ""


def login_password(email, password):
    s = requests.Session()
    s.post(url("login"), data={"csrf_token": csrf(s, "login"), "email": email, "password": password}, allow_redirects=False)
    s.post(url("two_factor_verify"), data={"csrf_token": csrf(s, "two_factor"), "code": last_code(email)}, allow_redirects=False)
    return s


class SoftAuthenticator:
    """Authentificateur minimal : une clé P-256, un identifiant, un compteur de signatures."""

    def __init__(self):
        self.key = ec.generate_private_key(ec.SECP256R1())
        self.credential_id = os.urandom(32)
        self.user_handle = b""
        self.counter = 0

    def cose_public_key(self):
        numbers = self.key.public_key().public_numbers()
        return cbor2.dumps({1: 2, 3: -7, -1: 1, -2: numbers.x.to_bytes(32, "big"), -3: numbers.y.to_bytes(32, "big")})

    def create(self, options, origin):
        self.user_handle = unb64u(options["user"]["id"])
        client_data = json.dumps({"type": "webauthn.create", "challenge": options["challenge"],
                                  "origin": origin, "crossOrigin": False}).encode()
        rp_hash = hashlib.sha256(options["rp"]["id"].encode()).digest()
        flags = 0x01 | 0x04 | 0x40          # présence + vérification de l'utilisateur + données de clé
        attested = bytes(16) + len(self.credential_id).to_bytes(2, "big") + self.credential_id + self.cose_public_key()
        auth_data = rp_hash + bytes([flags]) + self.counter.to_bytes(4, "big") + attested
        attestation = cbor2.dumps({"fmt": "none", "attStmt": {}, "authData": auth_data})
        return {"id": b64u(self.credential_id), "rawId": b64u(self.credential_id), "type": "public-key",
                "authenticatorAttachment": "platform", "clientExtensionResults": {},
                "response": {"clientDataJSON": b64u(client_data), "attestationObject": b64u(attestation), "transports": ["internal"]}}

    def get(self, options, origin, counter=None):
        self.counter = self.counter + 1 if counter is None else counter
        client_data = json.dumps({"type": "webauthn.get", "challenge": options["challenge"],
                                  "origin": origin, "crossOrigin": False}).encode()
        rp_hash = hashlib.sha256(options["rpId"].encode()).digest()
        auth_data = rp_hash + bytes([0x01 | 0x04]) + self.counter.to_bytes(4, "big")
        signature = self.key.sign(auth_data + hashlib.sha256(client_data).digest(), ec.ECDSA(hashes.SHA256()))
        return {"id": b64u(self.credential_id), "rawId": b64u(self.credential_id), "type": "public-key",
                "authenticatorAttachment": "platform", "clientExtensionResults": {},
                "response": {"clientDataJSON": b64u(client_data), "authenticatorData": b64u(auth_data),
                             "signature": b64u(signature), "userHandle": b64u(self.user_handle)}}


def passkey_login(authenticator, origin=ORIGIN, counter=None, replay_with=None):
    s = requests.Session()
    token = csrf(s, "login")
    options = s.post(url("passkey_login_options"), json={"csrf_token": token}).json()["publicKey"]
    credential = replay_with or authenticator.get(options, origin, counter)
    r = s.post(url("passkey_login_verify"), json={"csrf_token": token, "credential": credential})
    return s, r, credential


# ---------------------------------------------------------------- PRÉPARATION : compte citoyen
s = requests.Session()
s.post(url("register"), data={"csrf_token": csrf(s, "register"), "nom": "Passkey", "prenom": "Test", "email": EMAIL,
                              "password": PASSWORD, "password_confirm": PASSWORD})
user = login_password(EMAIL, PASSWORD)
check("W0", "Compte de test connecté (mot de passe + code 2FA)", user.get(url("profile"), allow_redirects=False).status_code == 200)

# ---------------------------------------------------------------- ENREGISTREMENT
auth = SoftAuthenticator()
token = csrf(user, "profile")
options = user.post(url("passkey_registration_options"), json={"csrf_token": token}).json()["publicKey"]
check("W1", "Options d'enregistrement : vérification utilisateur exigée, clé résidente",
      options["authenticatorSelection"]["userVerification"] == "required" and options["authenticatorSelection"]["residentKey"] == "required")
r = user.post(url("passkey_registration_verify"), json={"csrf_token": token, "credential": auth.create(options, ORIGIN)})
check("W2", "Enregistrement d'une Passkey vérifié par le serveur", r.status_code == 200, r.text)
check("W3", "Profil : Passkey listée", "Passkey ajoutée le" in user.get(url("profile")).text)

token = csrf(user, "profile")
options = user.post(url("passkey_registration_options"), json={"csrf_token": token}).json()["publicKey"]
check("W4", "La Passkey existante est exclue d'un nouvel enregistrement",
      any(c["id"] == b64u(auth.credential_id) for c in options.get("excludeCredentials", [])))
r = user.post(url("passkey_registration_verify"), json={"csrf_token": token, "credential": auth.create(options, ORIGIN)})
check("W5", "Même Passkey enregistrée deux fois -> refusée (409)", r.status_code == 409, r.text)

# ---------------------------------------------------------------- CONNEXION
s1, r, used = passkey_login(auth)
check("W6", "Connexion par Passkey réussie (sans code e-mail)", r.status_code == 200 and s1.get(url("profile"), allow_redirects=False).status_code == 200, r.text)
check("W7", "Date de dernière utilisation affichée dans le profil", "utilisée le" in s1.get(url("profile")).text)
s2, r, _ = passkey_login(auth, replay_with=used)
check("W8", "Rejeu d'une ancienne réponse (autre challenge) -> refusé", r.status_code == 401 and s2.get(url("profile"), allow_redirects=False).status_code == 302, r.text)
s3, r, _ = passkey_login(auth, counter=1)
check("W9", "Compteur de signatures qui recule (clé clonée) -> refusé", r.status_code == 401, r.text)
s4, r, _ = passkey_login(auth, origin="http://site-malveillant.example")
check("W10", "Origine non autorisée -> refusée", r.status_code == 401, r.text)
other = SoftAuthenticator()
other.credential_id = auth.credential_id   # même identifiant, mais mauvaise clé privée
other.user_handle = auth.user_handle
other.counter = 50
s5, r, _ = passkey_login(other)
check("W11", "Signature faite avec une autre clé -> refusée", r.status_code == 401, r.text)

# ---------------------------------------------------------------- COMPTE DÉSACTIVÉ (U04)
admin = login_password("admin@cityfix.tn", "Admin@2026")
html = admin.get(url("users", q=EMAIL)).text
m = re.search(r"action=user_show&amp;id=(\d+)", html)
uid = m.group(1) if m else "0"
admin.post(url("user_toggle"), data={"csrf_token": csrf(admin, "users"), "id": uid})
s6, r, _ = passkey_login(auth)
check("W12", "Compte désactivé -> connexion par Passkey refusée", r.status_code == 401 and s6.get(url("profile"), allow_redirects=False).status_code == 302, r.text)
admin.post(url("user_toggle"), data={"csrf_token": csrf(admin, "users"), "id": uid})

# ---------------------------------------------------------------- SUPPRESSION
user = login_password(EMAIL, PASSWORD)
m = re.search(r'name="credential_id" value="(\d+)"', user.get(url("profile")).text)
user.post(url("passkey_remove"), data={"csrf_token": csrf(user, "profile"), "credential_id": m.group(1) if m else "0"})
check("W13", "Suppression de la Passkey depuis le profil", "Aucune Passkey n’est enregistrée" in user.get(url("profile")).text)
s7, r, _ = passkey_login(auth)
check("W14", "Passkey supprimée -> connexion refusée", r.status_code == 401, r.text)

ok = sum(RESULTS)
print(f"\n{ok}/{len(RESULTS)} tests réussis")
sys.exit(0 if ok == len(RESULTS) else 1)
