# CITYFIX — Cahier de tests des modules 1 (Utilisateurs), 4 (Documents) et 6 (Marchés)

Mise à jour : 30/11/2026.

Trois niveaux de tests, à ne pas confondre :

| Niveau | Où | Statut |
|---|---|---|
| **A. Tests automatiques** (`http_tests.py`, `webauthn_tests.py`) | Environnement de test isolé : PHP 8.3, MariaDB 10.11, serveur PHP intégré, base neuve | ✅ **140/140** et **15/15** le 30/11/2026 |
| **B. Vérifications ponctuelles** (expiration, production, migrations absentes) | Même environnement isolé, modifications temporaires | ✅ voir section 4 |
| **C. Tests manuels sur votre ordinateur** (XAMPP, vrai navigateur, vrai SMTP) | Votre PC | ⏳ **à faire** — procédure section 5 |

> Les tests A et B n'ont **pas** été exécutés sur XAMPP ni dans un vrai navigateur. Ils prouvent la logique serveur ; la section 5 reste nécessaire.
> Les résultats datés de 30/11/2026 précèdent la séparation des espaces agent/administrateur. Les tests actualisés de cette fonctionnalité n'ont pas encore été exécutés.

## 1. Préparer une base de TEST (jamais la base réelle)

1. phpMyAdmin › exporter la base `cityfix` existante (sauvegarde), ou travailler sur une installation de test.
2. Sur une base vide, importer dans l'ordre : `cityfix.sql`, `demo_data.sql`, `migration_user_passkeys.sql`, `migration_user_two_factor.sql`, `module_documents.sql`, `migration_documents_permissions.sql`, `markets.sql`, `market_requests.sql`.
3. `config/app.php` : `APP_ENV = 'local'`, `MAIL_MODE = 'log'`.
4. `config/passkeys.local.php` : copie de `passkeys.example.php` (origine `http://localhost`).
5. Les tests modifient les données : réimporter une base vide avant chaque campagne.

## 2. Comptes de test (demo_data.sql)

| Rôle | E-mail | Mot de passe | Statut |
|---|---|---|---|
| Administrateur | admin@cityfix.tn | Admin@2026 | actif |
| Agent municipal | agent@cityfix.tn | Agent@2026 | actif |
| Citoyen | citoyen@cityfix.tn | Citoyen@2026 | actif |
| Citoyen | inactif@cityfix.tn | Citoyen@2026 | **inactif** |

En mode local, le **code de vérification** de chaque connexion par mot de passe se lit dans `storage/logs/mail.log` (dernier bloc « Code de vérification CITYFIX »).

## 3. Contenu des tests automatiques

```
pip install requests cbor2 cryptography
python tests/http_tests.py http://localhost/CityFix
python tests/webauthn_tests.py http://localhost/CityFix
python tests/markets_http_tests.py http://localhost/CityFix
python tests/market_requests_http_tests.py http://localhost/CityFix
```

| Domaine | Identifiants | Ce qui est vérifié |
|---|---|---|
| Pages publiques, en-têtes, cookie | P0, P1, S1, S2 | 200 sans erreur PHP, 404, CSP / X-Frame-Options / nosniff, HttpOnly + SameSite |
| Inscription | T1–T3 | U02 (role_id injecté ignoré), validation, U01 (e-mail en double) |
| Connexion | T4–T6, S3 | redirection par rôle, message générique, U04 compte inactif, `session_regenerate_id`, blocage après 5 échecs |
| Déconnexion, accès | T8–T11 | GET refusé (405), 302 sans connexion, Back Office réservé à l'administrateur, accès agent/citoyen séparés, déconnexion |
| CRUD utilisateurs | C1–C8 | création, recherche, filtres, fiche, modification, désactivation, suppression |
| Dernier administrateur | T12–T13 | U06 : auto-suppression, rétrogradation, formulaire verrouillé |
| Sécurité | T14–T16 | CSRF, injection SQL, XSS |
| Profil | F1–F2 | U05, ancien mot de passe obligatoire |
| Réinitialisation | T17–T18 | lien valable, usage unique, jeton inventé, message identique |
| Permissions | R1–R4 | U03/U08 : attribution, réservée admin, effet immédiat |
| Passkeys (JSON) | U07a–U07f | options, réponse inventée, CSRF, 401 JSON sans connexion |
| **2FA (U09)** | U09a–U09k | aucune session avant le code, code incorrect + essais restants, code correct, rejeu, ancien code, blocage après 5 erreurs, reconnexion bloquée, fin du blocage après 60 s |
| **Documents — public** | DP1–DP2, DA3 | catalogue, fiche, redirection des visiteurs |
| **Documents — types** | DA1–DA6, DS3–DS7 | création, validation serveur, modification, XSS, suppression refusée si utilisé, désactivation |
| **Documents — citoyen** | DC0–DC9 | création, liste, filtre, accès / modification / annulation de la demande d'un autre (404), CSRF, 405 |
| **Documents — droits (D1)** | DR1–DR9, DS10–DS11 | Back Office réservé à l'administrateur, espace agent réservé aux agents, citoyen refusé, GET/POST protégés, menus par rôle |
| **Documents — traitement** | DT1–DT17, DA7–DA11 | file commune visible aux agents, prise en charge SQL conditionnelle, demande retirée de la file, second agent refusé, accès direct/POST interdit, transitions et supervision admin |
| **Documents — règles** | DS1–DS2, DS8–DS9 | demande non attribuée de l'agent auteur inaccessible, D4 suppression d'un citoyen ayant des demandes, D7 pagination |
| **WebAuthn complet** | W0–W14 | enregistrement, doublon, connexion, rejeu, compteur, mauvaise origine, mauvaise clé, compte désactivé, suppression |

## 4. Vérifications ponctuelles réalisées (environnement isolé)

| Vérification | Résultat |
|---|---|
| Code 2FA correct mais expiré (expiration forcée en base de test) | ✅ refusé, retour à la connexion, aucune session |
| `APP_ENV = 'production'` + `MAIL_MODE = 'log'` | ✅ connexion par mot de passe refusée, aucun lien affiché, `mail.log` **vide** |
| Table 2FA absente | ✅ message « vérification indisponible », pas d'erreur 500 |
| Tables Documents absentes | ✅ page « Documents indisponibles » (503), nom du fichier SQL masqué au public |
| Permissions Documents absentes | ✅ Back Office : 503 avec le nom de la migration à appliquer |
| Syntaxe PHP (`php -l`) de tous les fichiers | ✅ |
| Syntaxe JavaScript (`node --check`) | ✅ |
| `composer install` depuis `composer.lock` / `composer validate` | ✅ (simple avertissement : pas de licence déclarée) |
| Journal PHP pendant la campagne finale | ✅ 0 avertissement, 0 erreur |

## 5. Tests à réaliser sur votre ordinateur (non exécutables ici)

| # | Test | Procédure | Résultat attendu |
|---|---|---|---|
| M1 | Installation XAMPP | Section 1, puis `http://localhost/CityFix/` | Accueil sans erreur |
| M2 | Tests automatiques sur XAMPP | Commandes de la section 3 | 140/140 et 15/15 |
| M3 | Connexion 2FA « à la main » | Se connecter en admin, ouvrir `storage/logs/mail.log`, saisir le code | Tableau de bord |
| M4 | **Passkey réelle** | Profil › « Enregistrer une Passkey » (Windows Hello / téléphone), se déconnecter, « Se connecter avec une Passkey » | Connexion sans code e-mail |
| M5 | Suppression de Passkey | Profil › Supprimer | Liste vide, connexion Passkey refusée |
| M6 | **E-mail réel** (facultatif) | `mail.local.php` avec **vos** identifiants SMTP, `MAIL_MODE = 'smtp'` | Code et lien reçus dans la boîte mail |
| M7 | Expiration du code | Attendre plus de 5 min avant de saisir le code | « La vérification a expiré » |
| M8 | Expiration de session | `SESSION_TEST_MODE = true`, attendre 12 s, recharger | Retour à la connexion |
| M9 | Accès direct aux dossiers internes | Ouvrir `http://localhost/CityFix/vendor/autoload.php`, `/storage/logs/mail.log`, `/config/app.php` | 403 Forbidden (Apache) |
| M10 | Parcours Documents complet en navigateur | Citoyen : demande → agent : complément → citoyen : lit le motif → agent : reprend, accepte, termine | Frise de progression à jour à chaque étape |
| M11 | Responsive et console | F12, largeurs 1366 / 820 / 390 px sur les pages Documents | Aucun débordement, aucune erreur console ni blocage CSP |
| M12 | Confirmation JavaScript | Annuler une demande, supprimer un type | Fenêtre de confirmation avant envoi |

## 6. Module 6 — Marchés municipaux

Exécuter `database/markets.sql`, puis `database/market_requests.sql`, après le schéma principal et sur une base de test dédiée. Ces migrations sont additives ; ne pas réimporter `database/cityfix.sql` sur une base contenant des données, car ce script recrée les tables principales.

La suite HTTP vérifie notamment :

- Visibilité publique des marchés actifs et masquage des marchés inactifs.
- CRUD des marchés et emplacements, disponibilité, occupation, prix et détails.
- Validation des superficies/prix, unicité des numéros par marché et protection des clés étrangères.
- Permissions administrateur, méthodes POST pour les suppressions et protection CSRF.

Lancer les tests contre une instance CityFix configurée sur cette base isolée :

```bash
python tests/markets_http_tests.py http://localhost/CityFix
```

Les variables `CITYFIX_TEST_ADMIN_EMAIL` et `CITYFIX_TEST_ADMIN_PASSWORD` peuvent remplacer les identifiants de démonstration. Les tests créent des enregistrements nommés de façon unique et les suppriment via le Back Office.

## 7. Module 6 — Demandes de réservation

Exécuter cette suite uniquement sur une base de test jetable : les demandes n'ont pas d'action de suppression et les tests créent des marchés, emplacements, demandes et historiques.

```bash
python tests/market_requests_http_tests.py http://127.0.0.1:8090
```

La suite vérifie la propriété des demandes, les modifications et annulations en attente, les permissions citoyen/agent/administrateur, les motifs de refus, le verrouillage d'un emplacement accepté, les acceptations concurrentes, les filtres et l'historique. Elle utilise les comptes de `demo_data.sql` ; les variables `CITYFIX_TEST_*` peuvent remplacer les identifiants.
