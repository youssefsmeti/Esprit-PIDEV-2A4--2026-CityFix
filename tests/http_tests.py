#!/usr/bin/env python3
"""
CITYFIX — Tests HTTP automatisés des modules 1 (Utilisateurs) et 4 (Documents).

Couvre : authentification + vérification en deux étapes (U09), sessions, rôles, permissions,
CRUD utilisateurs, sécurité (CSRF, injection SQL, XSS), Passkeys (points d'entrée JSON),
catalogue, demandes et traitement des documents administratifs.

Prérequis :
  - base « cityfix » de TEST, importée dans cet ordre (voir README, section 4) :
      cityfix.sql, demo_data.sql, migration_user_passkeys.sql, migration_user_two_factor.sql,
      module_documents.sql, migration_documents_permissions.sql
  - config/app.php : APP_ENV = 'local' et MAIL_MODE = 'log' (le code 2FA est lu dans storage/logs/mail.log)
  - config/passkeys.local.php présent (copie de passkeys.example.php)
  - Python 3 + bibliothèque : pip install requests
Lancement (depuis le dossier CityFix) :
  python tests/http_tests.py http://localhost/CityFix
  (2e argument facultatif : chemin de storage/logs/mail.log s'il est ailleurs)
Durée : environ 2 minutes (dont 61 s d'attente pour tester la fin du blocage 2FA).
"""
import os
import re
import sys
import time

import requests

BASE = (sys.argv[1] if len(sys.argv) > 1 else "http://localhost/CityFix").rstrip("/")
MAIL_LOG = sys.argv[2] if len(sys.argv) > 2 else os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "storage", "logs", "mail.log")
RESULTS = []


def url(action, **params):
    q = "&".join(f"{k}={v}" for k, v in params.items())
    return f"{BASE}/index.php?action={action}" + (f"&{q}" if q else "")


def check(test_id, label, condition, detail=""):
    RESULTS.append((test_id, label, bool(condition), detail))
    print(f"[{'OK ' if condition else 'ÉCHEC'}] {test_id} — {label}" + (f"  ({detail})" if detail and not condition else ""))


def csrf(session, action, **params):
    html = session.get(url(action, **params)).text
    m = re.search(r'name="csrf_token" value="([a-f0-9]{64})"', html)
    return m.group(1) if m else ""


def last_code(email):
    """Dernier code 2FA écrit pour cette adresse dans storage/logs/mail.log (mode test local)."""
    try:
        with open(MAIL_LOG, encoding="utf-8") as f:
            entries = f.read().split("\n\n")
    except OSError:
        return ""
    for entry in reversed(entries):
        if f"<{email}>" in entry:
            m = re.search(r"Code de vérification CITYFIX : (\d{6})", entry)
            if m:
                return m.group(1)
    return ""


def password_step(email, password, session=None):
    """Étape 1 : e-mail + mot de passe. Renvoie (session, réponse)."""
    s = session or requests.Session()
    token = csrf(s, "login")
    r = s.post(url("login"), data={"csrf_token": token, "email": email, "password": password}, allow_redirects=False)
    return s, r


def submit_code(session, code):
    """Étape 2 : code de vérification reçu par e-mail."""
    token = csrf(session, "two_factor")
    return session.post(url("two_factor_verify"), data={"csrf_token": token, "code": code}, allow_redirects=False)


def login(email, password):
    """Connexion complète : mot de passe puis code 2FA lu dans le journal local.
    Renvoie (session, réponse finale) ; si le mot de passe est refusé, c'est la réponse de la connexion."""
    s, r = password_step(email, password)
    if r.status_code == 302 and "action=two_factor" in r.headers.get("Location", ""):
        r = submit_code(s, last_code(email))
    return s, r


def user_id_by_email(session, email):
    html = session.get(url("users", q=email)).text
    m = re.search(r'name="id" value="(\d+)"', html) or re.search(r"action=user_show&amp;id=(\d+)", html)
    return int(m.group(1)) if m else 0


def no_php_error(html):
    return not re.search(r"(Warning|Notice|Deprecated|Fatal error|Uncaught)\b.*on line", html)


# ---------------------------------------------------------------- PAGES PUBLIQUES
for action in ["home", "about", "login", "register", "forgot_password"]:
    r = requests.get(url(action))
    check("P0", f"Page publique « {action} » accessible sans erreur PHP", r.status_code == 200 and no_php_error(r.text))
r = requests.get(url("inexistante"))
check("P1", "Action inconnue -> 404", r.status_code == 404)
r = requests.get(url("home"))
check("S1", "En-têtes de sécurité présents (CSP, X-Frame-Options, nosniff)",
      "default-src 'self'" in r.headers.get("Content-Security-Policy", "")
      and r.headers.get("X-Frame-Options") == "DENY" and r.headers.get("X-Content-Type-Options") == "nosniff")
cookie = r.headers.get("Set-Cookie", "")
check("S2", "Cookie de session HttpOnly + SameSite=Lax", "HttpOnly" in cookie and "SameSite=Lax" in cookie, cookie)

# ---------------------------------------------------------------- INSCRIPTION
s = requests.Session()
t = csrf(s, "register")
r = s.post(url("register"), data={"csrf_token": t, "nom": "Testeur", "prenom": "Iyed", "email": "iyed.test@exemple.com",
                                  "telephone": "20 111 222", "password": "Secret123", "password_confirm": "Secret123",
                                  "role_id": "3", "role": "admin"}, allow_redirects=False)
check("T1", "Inscription valide -> redirection vers la connexion", r.status_code == 302 and "action=login" in r.headers.get("Location", ""))
s2, r = login("iyed.test@exemple.com", "Secret123")
check("T3", "Inscription : role_id=3 injecté ignoré -> rôle citoyen (redirigé vers le profil)",
      "action=profile" in r.headers.get("Location", ""), r.headers.get("Location", ""))

s = requests.Session()
t = csrf(s, "register")
r = s.post(url("register"), data={"csrf_token": t, "nom": "A", "prenom": "Iyed1", "email": "pas-un-email",
                                  "password": "faible", "password_confirm": "autre"})
check("T2a", "Inscription invalide -> erreurs affichées, pas de redirection",
      r.status_code == 200 and "Format d&#039;adresse e-mail invalide" in r.text and "entre 2 et 50" in r.text)
t = csrf(s, "register")
r = s.post(url("register"), data={"csrf_token": t, "nom": "Double", "prenom": "Compte", "email": "iyed.test@exemple.com",
                                  "password": "Secret123", "password_confirm": "Secret123"})
check("T2b", "Inscription avec e-mail déjà utilisé -> refusée", "déjà utilisée" in r.text)
t = csrf(s, "register")
r = s.post(url("register"), data={"csrf_token": t, "nom": "Mdp", "prenom": "Diff", "email": "mdp.diff@exemple.com",
                                  "password": "Secret123", "password_confirm": "Secret124"})
check("T2c", "Inscription : confirmation différente -> refusée", "ne correspondent pas" in r.text)

# ---------------------------------------------------------------- CONNEXION
for email, pwd, target, label in [("citoyen@cityfix.tn", "Citoyen@2026", "profile", "citoyen -> profil"),
                                  ("agent@cityfix.tn", "Agent@2026", "agent_requests", "agent -> espace agent"),
                                  ("admin@cityfix.tn", "Admin@2026", "dashboard", "admin -> dashboard")]:
    sess, r = login(email, pwd)
    check("T4", f"Connexion valide {label}", r.status_code == 302 and f"action={target}" in r.headers.get("Location", ""))

sess, r = login("admin@cityfix.tn", "MauvaisMdp1")
check("T5a", "Mauvais mot de passe -> refus, pas de session",
      r.status_code == 200 and "incorrect" in r.text and sess.get(url("dashboard"), allow_redirects=False).status_code == 302)
sess, r = login("inactif@cityfix.tn", "Citoyen@2026")
check("T5b", "Compte inactif -> connexion refusée", r.status_code == 200 and "désactivé" in r.text)
sess, r = login("inconnu@exemple.com", "Secret123")
check("T5c", "E-mail inconnu -> même message générique", "E-mail ou mot de passe incorrect" in r.text)

s = requests.Session()
s.get(url("login"))
before = s.cookies.get("PHPSESSID")
password_step("citoyen@cityfix.tn", "Citoyen@2026", s)
submit_code(s, last_code("citoyen@cityfix.tn"))
after = s.cookies.get("PHPSESSID")
check("T6", "Identifiant de session régénéré après connexion", before and after and before != after, f"{before} / {after}")

# Limitation des tentatives
s = requests.Session()
for _ in range(5):
    t = csrf(s, "login")
    s.post(url("login"), data={"csrf_token": t, "email": "agent@cityfix.tn", "password": "Faux12345"})
t = csrf(s, "login")
r = s.post(url("login"), data={"csrf_token": t, "email": "agent@cityfix.tn", "password": "Agent@2026"})
check("S3", "Après 5 échecs : blocage temporaire même avec le bon mot de passe", "Trop de tentatives" in r.text)

# ---------------------------------------------------------------- DÉCONNEXION
s, _ = login("citoyen@cityfix.tn", "Citoyen@2026")
r = s.get(url("logout"), allow_redirects=False)
check("T8a", "Déconnexion en GET refusée (405)", r.status_code == 405)
t = csrf(s, "profile")
s.post(url("logout"), data={"csrf_token": t})
r = s.get(url("profile"), allow_redirects=False)
check("T8b", "Après déconnexion : page protégée inaccessible", r.status_code == 302 and "action=login" in r.headers.get("Location", ""))
agent_session, _ = login("agent@cityfix.tn", "Agent@2026")
t = csrf(agent_session, "agent_requests")
agent_session.post(url("logout"), data={"csrf_token": t})
check("T8c", "Après déconnexion : espace agent inaccessible",
      agent_session.get(url("agent_requests"), allow_redirects=False).status_code == 302)

# ---------------------------------------------------------------- ACCÈS ET PERMISSIONS
anon = requests.Session()
for action in ["dashboard", "users", "roles", "profile", "user_create"]:
    r = anon.get(url(action), allow_redirects=False)
    check("T9", f"Sans connexion : « {action} » -> redirection connexion", r.status_code == 302)

cit, _ = login("citoyen@cityfix.tn", "Citoyen@2026")
check("T10a", "Citoyen : accès à son espace autorisé", cit.get(url("profile")).status_code == 200)
for action in ["dashboard", "users", "roles", "user_create", "agent_requests"]:
    r = cit.get(url(action), allow_redirects=False)
    check("T10", f"Citoyen : « {action} » -> 403", r.status_code == 403)

agent, _ = login("agent@cityfix.tn", "Agent@2026")
check("T11a", "Agent : espace Front Office dédié accessible", agent.get(url("agent_requests")).status_code == 200)
for action in ["dashboard", "users", "roles", "user_create", "admin_document_types"]:
    check("T11b", f"Agent : accès direct Back Office « {action} » refusé",
          agent.get(url(action), allow_redirects=False).status_code == 403)
check("T11b-requests", "Agent : ancienne route Back Office des demandes absente",
      agent.get(url("admin_document_requests"), allow_redirects=False).status_code == 404)
agent_home = agent.get(url("agent_requests")).text
check("T11c", "Agent : menu vers ses demandes, sans lien Back Office",
      "action=agent_requests" in agent_home and "Back Office" not in agent_home)

admin, _ = login("admin@cityfix.tn", "Admin@2026")
check("T11-admin", "Administrateur : accès au Back Office autorisé",
      admin.get(url("dashboard")).status_code == 200
      and admin.get(url("admin_document_types")).status_code == 200
      and admin.get(url("admin_document_requests"), allow_redirects=False).status_code == 404)
admin_dashboard = admin.get(url("dashboard")).text
admin_request_post = admin.post(url("admin_document_request_process"),
                                data={"id": 1, "status": "acceptee"},
                                allow_redirects=False)
check("T11-admin-requests", "Administrateur : anciennes routes GET/POST et lien de gestion absents",
      admin.get(url("admin_document_request_show", id=1), allow_redirects=False).status_code == 404
      and admin_request_post.status_code == 404
      and "action=admin_document_requests" not in admin_dashboard)
victim_id = user_id_by_email(admin, "rania.kefi@exemple.com")
t = csrf(agent, "users")
r = agent.post(url("user_delete"), data={"csrf_token": t, "id": victim_id}, allow_redirects=False)
check("T11d", "Agent : POST user_delete forgé -> 403, rien n'est supprimé",
      r.status_code == 403 and admin.get(url("user_show", id=victim_id)).status_code == 200)
t = csrf(agent, "users")
r = agent.post(url("user_toggle"), data={"csrf_token": t, "id": victim_id}, allow_redirects=False)
check("T11e", "Agent : POST user_toggle forgé -> 403", r.status_code == 403)

# ---------------------------------------------------------------- CRUD ADMIN
t = csrf(admin, "user_create")
r = admin.post(url("user_store"), data={"csrf_token": t, "nom": "Nouvel", "prenom": "Agent", "email": "nouvel.agent@exemple.com",
                                        "telephone": "", "role_id": "2", "statut": "actif",
                                        "password": "Agent12345", "password_confirm": "Agent12345"}, allow_redirects=False)
check("C1", "Admin : création d'un utilisateur", r.status_code == 302 and "action=users" in r.headers.get("Location", ""))
new_id = user_id_by_email(admin, "nouvel.agent@exemple.com")
check("C2", "Admin : recherche par e-mail retrouve l'utilisateur créé", new_id > 0)
r = admin.get(url("users", role="agent", statut="actif"))
check("C3", "Admin : filtre rôle + statut", r.status_code == 200 and "nouvel.agent@exemple.com" in r.text and "mehdi.gharbi" not in r.text)
check("C4", "Admin : fiche détail", "nouvel.agent@exemple.com" in admin.get(url("user_show", id=new_id)).text)
t = csrf(admin, "user_edit", id=new_id)
r = admin.post(url("user_update"), data={"csrf_token": t, "id": new_id, "nom": "Modifié", "prenom": "Agent",
                                         "email": "nouvel.agent@exemple.com", "telephone": "71000000", "role_id": "1",
                                         "statut": "actif", "password": "", "password_confirm": ""}, allow_redirects=False)
check("C5", "Admin : modification (nom + rôle)", r.status_code == 302 and "Modifié" in admin.get(url("user_show", id=new_id)).text)
t = csrf(admin, "users")
admin.post(url("user_toggle"), data={"csrf_token": t, "id": new_id})
check("C6", "Admin : désactivation", "Inactif" in admin.get(url("user_show", id=new_id)).text)
t = csrf(admin, "users")
admin.post(url("user_delete"), data={"csrf_token": t, "id": new_id})
check("C7", "Admin : suppression", admin.get(url("user_show", id=new_id)).status_code == 404)
r = admin.get(url("user_delete"), allow_redirects=False)
check("C8", "Suppression par simple lien (GET) refusée", r.status_code == 405)

# ---------------------------------------------------------------- DERNIER ADMINISTRATEUR
admin_id = user_id_by_email(admin, "admin@cityfix.tn")
t = csrf(admin, "users")
admin.post(url("user_delete"), data={"csrf_token": t, "id": admin_id})
check("T13a", "Admin : auto-suppression refusée", admin.get(url("user_show", id=admin_id)).status_code == 200)

# Création d'un 2e admin, connexion avec lui, tentative sur le 1er (dernier actif après désactivation du 2e ?)
t = csrf(admin, "user_create")
admin.post(url("user_store"), data={"csrf_token": t, "nom": "Second", "prenom": "Admin", "email": "admin2@exemple.com",
                                    "role_id": "3", "statut": "actif", "password": "Admin2Pass", "password_confirm": "Admin2Pass"})
admin2, _ = login("admin2@exemple.com", "Admin2Pass")
admin2_id = user_id_by_email(admin, "admin2@exemple.com")
# admin1 désactive admin2 -> admin1 devient le dernier admin actif
t = csrf(admin, "users")
admin.post(url("user_toggle"), data={"csrf_token": t, "id": admin2_id})
r = admin2.get(url("dashboard"), allow_redirects=False)
check("T12", "Admin désactivé pendant sa session -> accès perdu à la requête suivante", r.status_code == 302)
# réactiver admin2, puis admin2 tente de rétrograder/supprimer admin1 alors qu'il y a 2 admins -> autorisé ? On teste le cas « dernier »
t = csrf(admin, "users")
admin.post(url("user_toggle"), data={"csrf_token": t, "id": admin2_id})   # réactivé
admin2, _ = login("admin2@exemple.com", "Admin2Pass")
t = csrf(admin2, "users")
admin2.post(url("user_toggle"), data={"csrf_token": t, "id": admin_id})   # admin1 désactivé -> admin2 seul admin actif
admin2_self = user_id_by_email(admin2, "admin2@exemple.com")
t = csrf(admin2, "user_edit", id=admin2_self)
r = admin2.post(url("user_update"), data={"csrf_token": t, "id": admin2_self, "nom": "Second", "prenom": "Admin",
                                          "email": "admin2@exemple.com", "role_id": "1", "statut": "actif",
                                          "password": "", "password_confirm": ""})
check("T13b", "Dernier admin (soi-même) : rétrogradation refusée (403 ou message), rôle inchangé",
      (r.status_code == 403 or "propre rôle" in r.text or "dernier administrateur" in r.text)
      and admin2.get(url("roles"), allow_redirects=False).status_code == 200)
# admin1 (désactivé) réactivé par admin2 pour la suite
t = csrf(admin2, "users")
admin2.post(url("user_toggle"), data={"csrf_token": t, "id": admin_id})
# admin1 supprime admin2 -> ok (2 admins actifs)
admin, _ = login("admin@cityfix.tn", "Admin@2026")
t = csrf(admin, "users")
admin.post(url("user_delete"), data={"csrf_token": t, "id": admin2_id})
check("T13c", "Suppression d'un admin possible quand il en reste un autre", admin.get(url("user_show", id=admin2_id)).status_code == 404)
# Dernier admin : une autre session admin ne peut plus le désactiver -> vérifié via un agent promu ? Vérification directe :
r = admin.get(url("user_edit", id=admin_id))
check("T13d", "Dernier admin : formulaire verrouillé (rôle/statut désactivés)", "Dernier administrateur actif" in r.text)

# ---------------------------------------------------------------- CSRF / INJECTION SQL / XSS
r = admin.post(url("user_toggle"), data={"id": victim_id}, allow_redirects=True)
check("T14a", "POST sans jeton CSRF refusé", "Jeton de sécurité invalide" in r.text)
r = admin.post(url("user_delete"), data={"csrf_token": "0" * 64, "id": victim_id}, allow_redirects=True)
check("T14b", "POST avec faux jeton CSRF refusé", "Jeton de sécurité invalide" in r.text and admin.get(url("user_show", id=victim_id)).status_code == 200)

s = requests.Session()
t = csrf(s, "login")
r = s.post(url("login"), data={"csrf_token": t, "email": "' OR '1'='1", "password": "' OR '1'='1"})
check("T15a", "Injection SQL dans la connexion sans effet", "incorrect" in r.text or "Veuillez" in r.text)
r = admin.get(url("users", q="%27%20OR%201%3D1%20--%20"))
check("T15b", "Injection SQL dans la recherche sans effet (0 résultat, pas d'erreur)", r.status_code == 200 and "Aucun utilisateur" in r.text)

s = requests.Session()
t = csrf(s, "register")
s.post(url("register"), data={"csrf_token": t, "nom": "<script>alert(1)</script>", "prenom": "Xss", "email": "xss@exemple.com",
                              "password": "Secret123", "password_confirm": "Secret123"})
check("T16a", "XSS : nom avec <script> refusé par la validation", user_id_by_email(admin, "xss@exemple.com") == 0)
r = admin.get(url("users", q="<script>alert(1)</script>"))
check("T16b", "XSS : terme de recherche réaffiché échappé", "<script>alert(1)</script>" not in r.text and "&lt;script&gt;" in r.text)

# ---------------------------------------------------------------- PROFIL
cit, _ = login("citoyen@cityfix.tn", "Citoyen@2026")
t = csrf(cit, "profile")
r = cit.post(url("profile_update"), data={"csrf_token": t, "nom": "Trabelsi", "prenom": "Amine", "email": "citoyen@cityfix.tn", "telephone": "29999999"}, allow_redirects=True)
check("F1", "Citoyen : mise à jour du profil", "Profil mis à jour" in r.text)
t = csrf(cit, "profile")
r = cit.post(url("password_update"), data={"csrf_token": t, "current_password": "Mauvais123", "new_password": "Nouveau123", "new_password_confirm": "Nouveau123"})
check("F2", "Citoyen : changement de mot de passe refusé si l'actuel est faux", "actuel est incorrect" in r.text)

# ---------------------------------------------------------------- RÉINITIALISATION DU MOT DE PASSE
s = requests.Session()
t = csrf(s, "forgot_password")
r = s.post(url("forgot_password"), data={"csrf_token": t, "email": "citoyen@cityfix.tn"})
m = re.search(r'href="([^"]*action=reset_password[^"]*)"', r.text)
check("T17a", "Mot de passe oublié : lien généré (mode test local)", m is not None)
t = csrf(s, "forgot_password")
r2 = s.post(url("forgot_password"), data={"csrf_token": t, "email": "inconnu@exemple.com"})
check("T18", "E-mail inconnu : même message de confirmation", "Vérifiez votre boîte mail" in r2.text and "Vérifiez votre boîte mail" in r.text)
if m:
    link = m.group(1).replace("&amp;", "&")
    token = re.search(r"token=([a-f0-9]{64})", link).group(1)
    page = s.get(url("reset_password", token=token)).text
    t = re.search(r'name="csrf_token" value="([a-f0-9]{64})"', page).group(1)
    r = s.post(url("reset_password"), data={"csrf_token": t, "token": token, "password": "Reinit2026", "password_confirm": "Reinit2026"}, allow_redirects=False)
    check("T17b", "Lien valide : nouveau mot de passe enregistré", r.status_code == 302)
    _, r = login("citoyen@cityfix.tn", "Reinit2026")
    check("T17c", "Connexion avec le nouveau mot de passe", "action=profile" in r.headers.get("Location", ""))
    r = s.get(url("reset_password", token=token))
    check("T17d", "Lien déjà utilisé -> refusé (usage unique)", "invalide ou expiré" in r.text)
r = s.get(url("reset_password", token="a" * 64))
check("T17e", "Jeton inventé -> refusé", "invalide ou expiré" in r.text)

# ---------------------------------------------------------------- PERMISSIONS MODIFIABLES
t = csrf(admin, "roles")
admin.post(url("roles_update"), data={"csrf_token": t, "perms[1][]": ["profile.manage"],
                                      "perms[2][]": ["profile.manage", "users.toggle", "roles.manage"]})
agent, _ = login("agent@cityfix.tn", "Agent@2026")
r = agent.get(url("users"))
check("R1", "Permission Back Office forgée dans la matrice -> accès utilisateurs toujours refusé",
      r.status_code == 403)
check("R2", "roles.manage (réservée admin) jamais attribuée à l'agent", agent.get(url("roles"), allow_redirects=False).status_code == 403)
t = csrf(agent, "users")
r = agent.post(url("user_toggle"), data={"csrf_token": t, "id": admin_id}, allow_redirects=False)
check("R3", "Agent ne peut pas agir sur un compte via une permission Back Office (403)", r.status_code == 403)
t = csrf(admin, "roles")
admin.post(url("roles_update"), data={"csrf_token": t, "perms[1][]": ["profile.manage"],
                                      "perms[2][]": ["profile.manage", "users.view", "documents.requests.process"]})
r = agent.get(url("users"))
check("R4", "Permissions Back Office non attribuables à l'agent", r.status_code == 403)

# ---------------------------------------------------------------- PASSKEYS (U07) : points d'entrée JSON
# (la cérémonie complète avec un authentificateur est testée par tests/webauthn_tests.py)
s = requests.Session()
t = csrf(s, "login")
r = s.post(url("passkey_login_options"), json={"csrf_token": t})
j = r.json() if "application/json" in r.headers.get("Content-Type", "") else {}
check("U07a", "Passkey : options de connexion renvoyées en JSON (challenge + RP ID)",
      r.status_code == 200 and bool(j.get("publicKey", {}).get("challenge")) and bool(j.get("publicKey", {}).get("rpId")), r.text[:120])
fake = {"id": "AAAA", "rawId": "AAAA", "type": "public-key",
        "response": {"clientDataJSON": "e30", "authenticatorData": "AAAA", "signature": "AAAA"}}
r = s.post(url("passkey_login_verify"), json={"csrf_token": t, "credential": fake})
check("U07b", "Passkey : réponse inventée refusée, aucune session ouverte",
      r.status_code in (400, 401) and s.get(url("profile"), allow_redirects=False).status_code == 302, str(r.status_code))
r = s.post(url("passkey_login_options"), json={"csrf_token": "0" * 64})
check("U07c", "Passkey : jeton CSRF invalide refusé (403)", r.status_code == 403)
r = requests.post(url("passkey_registration_options"), json={"csrf_token": "x"})
check("U07d", "Passkey : enregistrement sans connexion -> 401 en JSON",
      r.status_code == 401 and "application/json" in r.headers.get("Content-Type", ""), str(r.status_code))
ines, _ = login("ines.bensalah@exemple.com", "Citoyen@2026")
t = csrf(ines, "profile")
r = ines.post(url("passkey_registration_options"), json={"csrf_token": t})
j = r.json() if "application/json" in r.headers.get("Content-Type", "") else {}
check("U07e", "Passkey : options d'enregistrement pour l'utilisateur connecté",
      r.status_code == 200 and j.get("publicKey", {}).get("user", {}).get("name") == "ines.bensalah@exemple.com", r.text[:120])
r = ines.get(url("profile"))
check("U07f", "Profil : rubrique Passkeys affichée (migration appliquée)", "Enregistrer une Passkey" in r.text)


# ---------------------------------------------------------------- MODULE 4 : DOCUMENTS
def status_of(session, action, req_id):
    html = session.get(url(action, id=req_id)).text
    m = re.search(r'cf-request__status-dot" aria-hidden="true"></span>\s*([^<]+?)\s*</span>', html)
    return m.group(1).strip() if m else ""


def type_id_by_name(session, name):
    html = session.get(url("admin_document_types")).text
    for row in re.findall(r"<tr>(.*?)</tr>", html, re.S):
        if name in row:
            m = re.search(r"action=admin_document_type_edit&amp;id=(\d+)", row)
            if m:
                return int(m.group(1))
    return 0


def register(email, nom, prenom, password="Secret123"):
    s = requests.Session()
    t = csrf(s, "register")
    s.post(url("register"), data={"csrf_token": t, "nom": nom, "prenom": prenom, "email": email,
                                  "password": password, "password_confirm": password}, allow_redirects=False)


def create_request(session, type_id):
    t = csrf(session, "request_create")
    r = session.post(url("request_store"), data={"csrf_token": t, "document_type_id": type_id}, allow_redirects=False)
    m = re.search(r"id=(\d+)", r.headers.get("Location", ""))
    return int(m.group(1)) if m else 0


def process(session, req_id, status, reason=None, follow=True):
    t = csrf(session, "agent_request_show", id=req_id)
    if not t:
        t = csrf(session, "agent_requests")
    data = {"csrf_token": t, "id": req_id, "status": status}
    if reason is not None:
        data["rejection_reason"] = reason
    return session.post(url("agent_request_process"), data=data, allow_redirects=follow)


def claim_request(session, req_id, follow=True):
    t = csrf(session, "agent_requests")
    return session.post(url("agent_request_claim"),
                        data={"csrf_token": t, "id": req_id},
                        allow_redirects=follow)


def section_html(page, title):
    match = re.search(
        r'<section[^>]*aria-label="' + re.escape(title) + r'".*?</section>',
        page,
        re.DOTALL,
    )
    return match.group(0) if match else ""


admin, _ = login("admin@cityfix.tn", "Admin@2026")
agent, _ = login("agent@cityfix.tn", "Agent@2026")

# --- Partie publique
anon = requests.Session()
r = anon.get(url("documents"))
check("DP1", "Catalogue public accessible sans erreur PHP", r.status_code == 200 and no_php_error(r.text))
anon_redirects = all(anon.get(url(a), allow_redirects=False).status_code == 302 for a in ["my_requests", "request_create"])
check("DP2", "Visiteur : « Mes demandes » et « Nouvelle demande » -> redirection connexion", anon_redirects)

# --- Administrateur : types de documents
t = csrf(admin, "admin_document_type_create")
r = admin.post(url("admin_document_type_store"), data={"csrf_token": t, "name": "Attestation de test",
               "description": "Type créé par les tests.", "required_documents": "Carte d'identité\nJustificatif de domicile",
               "processing_delay": "3"}, allow_redirects=False)
check("DA1", "Admin : création d'un type de document", r.status_code == 302 and "admin_document_types" in r.headers.get("Location", ""))
type_a = type_id_by_name(admin, "Attestation de test")
t = csrf(admin, "admin_document_type_create")
admin.post(url("admin_document_type_store"), data={"csrf_token": t, "name": "Second type de test",
           "description": "", "required_documents": "Carte d'identité", "processing_delay": "0"})
type_b = type_id_by_name(admin, "Second type de test")
t = csrf(admin, "admin_document_type_create")
admin.post(url("admin_document_type_store"), data={"csrf_token": t, "name": "Type jamais utilisé",
           "description": "", "required_documents": "Aucune", "processing_delay": "1"})
type_c = type_id_by_name(admin, "Type jamais utilisé")
check("DA2", "Types créés et visibles dans le catalogue public",
      type_a > 0 and type_b > 0 and type_c > 0 and "Attestation de test" in anon.get(url("documents")).text)
r = anon.get(url("document_type", id=type_a))
check("DA3", "Fiche d'un type : pièces requises + invitation à se connecter",
      r.status_code == 200 and "Justificatif de domicile" in r.text and "Connectez-vous pour demander" in r.text)
t = csrf(admin, "admin_document_type_create")
r = admin.post(url("admin_document_type_store"), data={"csrf_token": t, "name": "Attestation de test",
               "description": "", "required_documents": "", "processing_delay": "-1"})
check("DA4", "Validation serveur : nom en double, pièces vides, délai négatif -> refus",
      "porte déjà ce nom" in r.text and "Indiquez les pièces" in r.text and "entre 0 et 3650" in r.text)
t = csrf(admin, "admin_document_type_edit", id=type_b)
r = admin.post(url("admin_document_type_update"), data={"csrf_token": t, "id": type_b, "name": "Second type de test",
               "description": "Description modifiée", "required_documents": "Carte d'identité", "processing_delay": "5"})
check("DA5", "Admin : modification d'un type", "Description modifiée" in anon.get(url("document_type", id=type_b)).text)
t = csrf(admin, "admin_document_type_create")
admin.post(url("admin_document_type_store"), data={"csrf_token": t, "name": "<script>alert(1)</script> Doc",
           "description": "", "required_documents": "x", "processing_delay": "0"})
r = anon.get(url("documents"))
check("DA6", "XSS : nom de type affiché échappé dans le catalogue", "<script>alert(1)</script>" not in r.text and "&lt;script&gt;" in r.text)

# --- Citoyens
register("doc.citoyen1@exemple.com", "Ben Ali", "Sami")
register("doc.citoyen2@exemple.com", "Jaziri", "Lina")
c1, _ = login("doc.citoyen1@exemple.com", "Secret123")
c2, _ = login("doc.citoyen2@exemple.com", "Secret123")
check("DC0", "Citoyen : lien « Mes demandes » dans le menu", "action=my_requests" in c1.get(url("home")).text)
req1 = create_request(c1, type_a)
check("DC1", "Citoyen : création d'une demande (statut En attente)", req1 > 0 and status_of(c1, "request_show", req1) == "En attente")
r = c1.get(url("my_requests"))
check("DC2", "Citoyen : sa demande apparaît dans « Mes demandes »", f"#{req1}" in r.text)
r = c1.get(url("my_requests", status="terminee"))
check("DC3", "Citoyen : filtre par statut", f"#{req1}" not in r.text and r.status_code == 200)
check("DC4", "Citoyen : impossible de voir la demande d'un autre (404)", c2.get(url("request_show", id=req1)).status_code == 404)
t = csrf(c2, "my_requests")
r = c2.post(url("request_update"), data={"csrf_token": t, "id": req1, "document_type_id": type_b}, allow_redirects=False)
check("DC5", "Citoyen : impossible de modifier la demande d'un autre (404)", r.status_code == 404)
t = csrf(c2, "my_requests")
c2.post(url("request_cancel"), data={"csrf_token": t, "id": req1})
check("DC6", "Citoyen : impossible d'annuler la demande d'un autre", status_of(c1, "request_show", req1) == "En attente")
t = csrf(c1, "request_edit", id=req1)
r = c1.post(url("request_update"), data={"csrf_token": t, "id": req1, "document_type_id": type_b}, allow_redirects=True)
check("DC7", "Citoyen : modification autorisée en attente (changement de type)", "mise à jour" in r.text and "Second type de test" in r.text)
t = csrf(c1, "request_edit", id=req1)
c1.post(url("request_update"), data={"csrf_token": t, "id": req1, "document_type_id": type_a})
t = csrf(c1, "request_create")
r = c1.post(url("request_store"), data={"document_type_id": type_a}, allow_redirects=True)
check("DC8", "Création de demande sans jeton CSRF refusée", "Jeton de sécurité invalide" in r.text)
check("DC9", "Annulation par simple lien (GET) refusée (405)", c1.get(url("request_cancel"), allow_redirects=False).status_code == 405)

# --- Droits par rôle (D1)
for action in ["admin_document_types", "admin_document_type_create"]:
    check("DR1", f"Citoyen : « {action} » -> 403", c1.get(url(action), allow_redirects=False).status_code == 403)
check("DR1b", "Citoyen : anciennes routes administrateur des demandes absentes",
      c1.get(url("admin_document_requests"), allow_redirects=False).status_code == 404
      and c1.get(url("admin_document_request_show", id=1), allow_redirects=False).status_code == 404)
check("DR2", "Agent : espace Front Office dédié accessible", agent.get(url("agent_requests")).status_code == 200)
check("DR2b", "Agent : liste Back Office refusée même par URL directe",
      agent.get(url("admin_document_requests"), allow_redirects=False).status_code == 404)
check("DR3", "Agent : gestion des types refusée par défaut (403)", agent.get(url("admin_document_types"), allow_redirects=False).status_code == 403)
t = csrf(agent, "agent_requests")
r = agent.post(url("admin_document_type_store"), data={"csrf_token": t, "name": "Forgé", "required_documents": "x", "processing_delay": "0"}, allow_redirects=False)
check("DR4", "Agent : POST forgé de création de type -> 403", r.status_code == 403 and type_id_by_name(admin, "Forgé") == 0)
check("DR5", "Agent : création d'une demande citoyenne refusée (403)", agent.get(url("request_create"), allow_redirects=False).status_code == 403)
check("DR6", "Menu agent : espace de demandes visible, aucun lien Back Office",
      "action=agent_requests" in agent.get(url("agent_requests")).text and "Back Office" not in agent.get(url("agent_requests")).text)
check("DR7", "Citoyen : espace agent refusé (403)",
      c1.get(url("agent_requests"), allow_redirects=False).status_code == 403)
check("DR8", "Agent : prise en charge en GET refusée (405)",
      agent.get(url("agent_request_claim"), allow_redirects=False).status_code == 405)
check("DR9", "Citoyen : route de prise en charge refusée en GET et POST",
      c1.get(url("agent_request_claim"), allow_redirects=False).status_code == 403
      and c1.post(url("agent_request_claim"), data={"id": req1}, allow_redirects=False).status_code == 403)

t = csrf(admin, "user_create")
admin.post(url("user_store"), data={"csrf_token": t, "nom": "Second", "prenom": "Agent", "email": "doc.agent2@exemple.com",
                                    "telephone": "", "role_id": "2", "statut": "actif", "password": "Agent22026", "password_confirm": "Agent22026"})
agent2, _ = login("doc.agent2@exemple.com", "Agent22026")

queue1 = section_html(agent.get(url("agent_requests")).text, "Nouvelles demandes disponibles")
queue2 = section_html(agent2.get(url("agent_requests")).text, "Nouvelles demandes disponibles")
check("DA7", "La demande citoyenne apparaît dans la file commune des deux agents",
      f"#{req1}<" in queue1 and f"#{req1}<" in queue2)
check("DA7b", "Un agent ne peut pas consulter le détail avant sa prise en charge",
      agent.get(url("agent_request_show", id=req1), allow_redirects=False).status_code == 404)
r = process(agent, req1, "en_cours", follow=False)
check("DA7c", "Un agent ne peut pas traiter une demande avant sa prise en charge", r.status_code == 404)
r = claim_request(agent, req1)
check("DA8", "Le premier agent prend la demande en charge atomiquement",
      r.status_code == 200 and "prise en charge" in r.text and status_of(agent, "agent_request_show", req1) == "En cours")
r = claim_request(agent2, req1)
check("DA9", "Le second agent est refusé avec un message clair et la file est rechargée",
      r.status_code == 200 and "n’est plus disponible" in r.text and "action=agent_requests" in r.url)
queue1 = section_html(agent.get(url("agent_requests")).text, "Nouvelles demandes disponibles")
mine1 = section_html(agent.get(url("agent_requests")).text, "Mes demandes")
queue2 = section_html(agent2.get(url("agent_requests")).text, "Nouvelles demandes disponibles")
mine2 = section_html(agent2.get(url("agent_requests")).text, "Mes demandes")
check("DA10", "La demande quitte la file et apparaît uniquement dans les demandes du premier agent",
      f"#{req1}<" not in queue1 and f"#{req1}<" in mine1
      and f"#{req1}<" not in queue2 and f"#{req1}<" not in mine2)
check("DA11", "Un agent perdant ne peut accéder au détail par URL directe",
      agent2.get(url("agent_request_show", id=req1), allow_redirects=False).status_code == 404)

# --- Traitement et transitions (D6)
process(agent, req1, "terminee")
check("DT1", "Transition interdite (en cours -> terminée) refusée", status_of(agent, "agent_request_show", req1) == "En cours")
r = process(agent, req1, "rejetee", "")
check("DT2", "Refus sans motif -> refusé", "motif est obligatoire" in r.text and status_of(agent, "agent_request_show", req1) == "En cours")
r = process(agent, req1, "complement_requis", "")
check("DT3", "Demande de complément sans motif -> refusée", "Précisez les pièces" in r.text)
process(agent, req1, "complement_requis", "Merci de fournir une facture d'électricité récente.")
html = agent.get(url("agent_request_show", id=req1)).text
check("DT4", "Complément demandé : statut et agent attribué affichés",
      status_of(agent, "agent_request_show", req1) == "Complément requis" and "Nour Hammami" in html)
html = c1.get(url("request_show", id=req1)).text
check("DT5", "Citoyen : motif du complément et consigne affichés, annulation possible",
      "facture d&#039;électricité" in html and "Transmettez-les à la municipalité" in html and "action=request_cancel" in html)
r = c1.get(url("request_edit", id=req1), allow_redirects=True)
check("DT6", "Citoyen : modification impossible pendant un complément", "ne peut plus être modifiée" in r.text)
t = csrf(c1, "my_requests")
r = c1.post(url("admin_document_request_process"), data={"csrf_token": t, "id": req1, "status": "acceptee"}, allow_redirects=False)
check("DT7", "Citoyen : ancienne route de traitement administrateur absente", r.status_code == 404)

# Un agent différent ne peut pas consulter ou traiter la demande après sa prise en charge.
html = agent2.get(url("agent_request_show", id=req1), allow_redirects=False)
check("DT8", "Autre agent : demande attribuée à un collègue masquée (404)", html.status_code == 404)
r = process(agent2, req1, "acceptee", follow=False)
check("DT9", "Autre agent : POST de traitement forgé refusé", r.status_code == 404)
check("DT10", "Mes demandes : la demande visible uniquement pour l'agent responsable",
      f"#{req1}<" in agent.get(url("agent_requests")).text
      and f"#{req1}<" not in agent2.get(url("agent_requests")).text)
check("DT11", "Agent : le filtre forgé ne change pas le périmètre attribué",
      f"#{req1}<" in agent.get(url("agent_requests", assigned="none")).text
      and f"#{req1}<" not in agent2.get(url("agent_requests", assigned="none")).text)

process(agent, req1, "en_cours")
process(agent, req1, "acceptee")
check("DT12", "Reprise puis acceptation (note de complément effacée)",
      status_of(c1, "request_show", req1) == "Acceptée" and "facture" not in c1.get(url("request_show", id=req1)).text)
process(agent, req1, "terminee")
html = agent.get(url("agent_request_show", id=req1)).text
check("DT13", "Terminée : demande clôturée, plus aucune action", status_of(agent, "agent_request_show", req1) == "Terminée"
      and "clôturée" in html and "agent_request_process" not in html)

req2 = create_request(c1, type_a)
r = claim_request(agent, req2)
check("DT14a", "Une seconde demande est prise en charge par l'agent",
      "prise en charge" in r.text and status_of(agent, "agent_request_show", req2) == "En cours")
admin_process = admin.post(url("admin_document_request_process"),
                           data={"id": req2, "status": "rejetee", "rejection_reason": "Pièces illisibles."},
                           allow_redirects=False)
check("DT14", "Administrateur : aucune liste, fiche ou action de traitement accessible",
      admin.get(url("admin_document_requests"), allow_redirects=False).status_code == 404
      and admin.get(url("admin_document_request_show", id=req2), allow_redirects=False).status_code == 404
      and admin_process.status_code == 404
      and status_of(agent, "agent_request_show", req2) == "En cours")

req3 = create_request(c1, type_a)
t = csrf(c1, "my_requests")
c1.post(url("request_cancel"), data={"csrf_token": t, "id": req3})
check("DT15", "Citoyen : annulation d'une demande en attente", status_of(c1, "request_show", req3) == "Annulée")
t = csrf(c1, "my_requests")
r = c1.post(url("request_cancel"), data={"csrf_token": t, "id": req3}, allow_redirects=True)
check("DT16", "Annulation d'une demande déjà annulée refusée", "ne permet pas l’annulation" in r.text)
r = process(agent, req3, "en_cours")
check("DT17", "Agent : demande non attribuée inaccessible même après annulation", r.status_code == 404)

# --- Agent auteur de sa propre demande (D2)
register("doc.futur.agent@exemple.com", "Riahi", "Omar")
fa, _ = login("doc.futur.agent@exemple.com", "Secret123")
req4 = create_request(fa, type_a)
fa_id = user_id_by_email(admin, "doc.futur.agent@exemple.com")
t = csrf(admin, "user_edit", id=fa_id)
admin.post(url("user_update"), data={"csrf_token": t, "id": fa_id, "nom": "Riahi", "prenom": "Omar", "email": "doc.futur.agent@exemple.com",
                                     "telephone": "", "role_id": "2", "statut": "actif", "password": "", "password_confirm": ""})
html = fa.get(url("agent_request_show", id=req4), allow_redirects=False)
queue_fa = section_html(fa.get(url("agent_requests")).text, "Nouvelles demandes disponibles")
own_request_row = re.search(r"<tr>\s*<td>#" + str(req4) + r"</td>.*?</tr>", queue_fa, re.DOTALL)
check("DS1", "La demande de l'agent reste visible dans la file mais n'est pas réclamable",
      html.status_code == 404 and own_request_row is not None
      and "Votre demande" in own_request_row.group(0) and "agent_request_claim" not in own_request_row.group(0))
r = claim_request(fa, req4)
check("DS1b", "Un agent ne peut pas prendre en charge sa propre demande",
      "elle vous appartient" in r.text)
r = process(fa, req4, "acceptee", follow=False)
check("DS2", "Agent auteur : POST de traitement forgé refusé",
      r.status_code == 404 and status_of(fa, "request_show", req4) == "En attente")

# --- Types utilisés / désactivés
t = csrf(admin, "admin_document_types")
r = admin.post(url("admin_document_type_delete"), data={"csrf_token": t, "id": type_a}, allow_redirects=True)
check("DS3", "Type utilisé par des demandes : suppression refusée", "ne peut pas être supprimé" in r.text and type_id_by_name(admin, "Attestation de test") == type_a)
t = csrf(admin, "admin_document_types")
admin.post(url("admin_document_type_delete"), data={"csrf_token": t, "id": type_c})
check("DS4", "Type jamais utilisé : suppression autorisée", type_id_by_name(admin, "Type jamais utilisé") == 0)
t = csrf(admin, "admin_document_types")
admin.post(url("admin_document_type_toggle"), data={"csrf_token": t, "id": type_b})
check("DS5", "Type désactivé : retiré du catalogue et du formulaire de demande",
      "Second type de test" not in anon.get(url("documents")).text and "Second type de test" not in c1.get(url("request_create")).text)
req5 = create_request(c1, type_b)
check("DS6", "Type désactivé : création de demande refusée", req5 == 0)
check("DS7", "Type désactivé : les anciennes demandes restent consultables", c1.get(url("request_show", id=req1)).status_code == 200)
t = csrf(admin, "admin_document_types")
admin.post(url("admin_document_type_toggle"), data={"csrf_token": t, "id": type_b})

# --- Interaction avec le module Utilisateurs (D4) et pagination (D7)
c1_id = user_id_by_email(admin, "doc.citoyen1@exemple.com")
t = csrf(admin, "users")
r = admin.post(url("user_delete"), data={"csrf_token": t, "id": c1_id}, allow_redirects=True)
check("DS8", "Suppression d'un citoyen ayant des demandes : message compréhensible, compte conservé",
      "possède des demandes de documents" in r.text and admin.get(url("user_show", id=c1_id)).status_code == 200)
r = c1.get(url("my_requests", page=999))
check("DS9", "Pagination : numéro de page trop grand ramené à la dernière page", r.status_code == 200 and f"#{req1}" in r.text and no_php_error(r.text))

# --- Permissions modifiables (U08) appliquées au module Documents
t = csrf(admin, "roles")
admin.post(url("roles_update"), data={"csrf_token": t, "perms[1][]": ["profile.manage"],
                                      "perms[2][]": ["profile.manage", "users.view", "documents.requests.process", "documents.types.manage"]})
check("DS10", "Permission de gestion des types non attribuable à l'agent",
      agent.get(url("admin_document_types"), allow_redirects=False).status_code == 403
      and agent.get(url("agent_requests")).status_code == 200)
t = csrf(admin, "roles")
admin.post(url("roles_update"), data={"csrf_token": t, "perms[1][]": ["profile.manage"],
                                      "perms[2][]": ["profile.manage", "users.view"]})
check("DS11", "Permission de traitement retirée -> espace agent refusé immédiatement",
      agent.get(url("agent_requests"), allow_redirects=False).status_code == 403)
t = csrf(admin, "roles")
admin.post(url("roles_update"), data={"csrf_token": t, "perms[1][]": ["profile.manage"],
                                      "perms[2][]": ["profile.manage", "users.view", "documents.requests.process"]})


# ---------------------------------------------------------------- VÉRIFICATION EN DEUX ÉTAPES (U09)
# Compte dédié (rania.kefi) pour ne pas bloquer les comptes utilisés plus haut.
EMAIL_2FA, PWD_2FA = "rania.kefi@exemple.com", "Citoyen@2026"
s, r = password_step(EMAIL_2FA, PWD_2FA)
check("U09a", "Mot de passe correct -> page de vérification, aucune session ouverte avant le code",
      r.status_code == 302 and "action=two_factor" in r.headers.get("Location", "")
      and s.get(url("profile"), allow_redirects=False).status_code == 302)
code = last_code(EMAIL_2FA)
check("U09b", "Code à 6 chiffres écrit dans storage/logs/mail.log (mode test local)", re.fullmatch(r"\d{6}", code or "") is not None, MAIL_LOG)
wrong = "000000" if code != "000000" else "111111"
r = submit_code(s, wrong)
check("U09c", "Code incorrect -> refus avec le nombre d'essais restants", r.status_code == 200 and "Il vous reste 4 essais" in r.text)
r = submit_code(s, code)
check("U09d", "Code correct -> session ouverte", r.status_code == 302 and "action=profile" in r.headers.get("Location", ""))
t = csrf(s, "profile")
r = s.post(url("two_factor_verify"), data={"csrf_token": t, "code": code}, allow_redirects=False)
check("U09e", "Rejeu du même code -> refusé", r.status_code == 302 and "action=login" in r.headers.get("Location", ""))
s2, _ = password_step(EMAIL_2FA, PWD_2FA)
new_code = last_code(EMAIL_2FA)
r = submit_code(s2, code)
check("U09f", "Ancien code refusé après une nouvelle connexion", code != new_code and r.status_code == 200 and "invalide" in r.text)
wrong = "000000" if new_code != "000000" else "111111"
for _ in range(3):
    submit_code(s2, wrong)
r = submit_code(s2, wrong)
check("U09g", "5e code incorrect -> code invalidé, retour à la connexion", r.status_code == 302 and "action=login" in r.headers.get("Location", ""))
s3, r = password_step(EMAIL_2FA, PWD_2FA)
check("U09h", "Pendant le blocage : nouvelle connexion refusée", r.status_code == 200 and "Patientez une minute" in r.text)
r = submit_code(s3, new_code)
check("U09i", "Pendant le blocage : le dernier code n'ouvre aucune session", s3.get(url("profile"), allow_redirects=False).status_code == 302)
r = requests.get(url("two_factor"), allow_redirects=False)
check("U09j", "Page de vérification sans connexion en cours -> retour à la connexion", r.status_code == 302 and "action=login" in r.headers.get("Location", ""))
print("    (attente de 61 s : fin du blocage 2FA)")
time.sleep(61)
s4, r = login(EMAIL_2FA, PWD_2FA)
check("U09k", "Après 60 s : connexion de nouveau possible", r.status_code == 302 and "action=profile" in r.headers.get("Location", ""))

# ---------------------------------------------------------------- BILAN
ok = sum(1 for r in RESULTS if r[2])
print(f"\n{ok}/{len(RESULTS)} tests réussis")
sys.exit(0 if ok == len(RESULTS) else 1)
