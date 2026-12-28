# Esprit-PIDEV-2A4--2026-CityFix
This project was developed as part of the PIDEV – 2nd Year Engineering Program at Esprit School of Engineering – Tunisia (Academic Year 2026–2027).

---

# CITYFIX — Plateforme intelligente de services citoyens

Projet Technologies Web 2A — ESPRIT (2026-2027).

CITYFIX permet aux citoyens d'effectuer leurs démarches auprès de la municipalité, aux agents municipaux de traiter les demandes et aux administrateurs de superviser la plateforme.

> **État actuel (30/11/2026)**
> - **Module 1 — Gestion des utilisateurs** : terminé (inscription, connexion avec code e-mail 2FA, Passkeys, profil, CRUD, rôles et permissions).
> - **Module 4 — Documents administratifs** : catalogue public, demandes citoyennes et traitement par les agents municipaux ; l'administrateur gère les types, sans accès aux demandes.
> - Modules 2 (signalements) et 3 (interventions) : non développés (hors de cette phase).
>
> Présentation détaillée pour la soutenance : [`docs/PRESENTATION_MODULES_1_4.md`](docs/PRESENTATION_MODULES_1_4.md)

> **Correctif du 30/11/2026 (modules 1 et 4)** — Ces corrections ont été livrées sous forme d'un **correctif**
> (archive ZIP de 28 fichiers) à extraire **par-dessus le projet original `CityFix`** ; l'archive seule n'est
> **pas** un projet autonome. Ce README décrit le projet **complet après installation du correctif** :
> les fichiers cités ici (par exemple `UserModel.php`, `RoleModel.php`, `PermissionModel.php`,
> `DocumentTypeModel.php`, `index.php`, `Controller.php`, `cityfix.sql`) proviennent du projet original
> et ne sont pas tous contenus dans l'archive. Procédure : fichier `INSTALLATION.txt` fourni avec l'archive.

---

## 1. Fonctionnalités

### Module 1 — Gestion des utilisateurs

**Front Office**
- Inscription (rôle citoyen imposé par le serveur — U02), connexion, déconnexion (POST + CSRF)
- **Vérification en deux étapes (U09)** : après le mot de passe, un code à 6 chiffres est envoyé par e-mail ; valable 5 min, à usage unique, 5 essais puis blocage 60 s
- **Passkeys / WebAuthn (U07)** : connexion sans mot de passe, enregistrement et suppression depuis le profil
- Mot de passe oublié / réinitialisation par lien sécurisé (jeton haché, 30 min, usage unique)
- Espace personnel : consultation et modification du profil et du mot de passe (U05)

**Back Office (administrateur uniquement)**
- Tableau de bord ; liste des utilisateurs avec recherche, filtres (rôle, statut) et pagination
- Fiche détail, création, modification, activation / désactivation, suppression
- Rôles prédéfinis (citoyen, agent, admin) et **matrice des permissions modifiable** (U03, U08)
- Protection du **dernier administrateur actif** (U06)

### Module 4 — Documents administratifs

| Espace | Fonctionnalités |
|---|---|
| Public | Catalogue des types de documents actifs, fiche détaillée (pièces requises, délai), accès à la demande après connexion |
| Citoyen | Créer une demande, consulter **ses** demandes, filtrer par statut, détail et suivi (frise de progression), modifier (en attente), annuler (en attente ou complément requis), voir le motif d'un refus ou d'un complément |
| Agent municipal | Espace Front Office séparé avec une file commune des demandes disponibles et « Mes demandes » ; prise en charge atomique, puis traitement des seules demandes qui lui sont attribuées |
| Administrateur | Gestion des types de documents : ajout, consultation, modification, activation / désactivation ; aucun accès aux listes, détails ou actions des demandes |

## 2. Règles métier implémentées

| Règle | Où | Comment |
|---|---|---|
| U01 E-mail unique | `Controller::validateIdentity()` + index `UNIQUE` | Vérifié avant l'écriture et par la base |
| U02 Inscription = citoyen | `AuthController::register()` | Rôle lu en base, jamais dans le formulaire |
| U03 Modification des rôles réservée | `UserController::update()` | Permission `roles.manage` + administrateur |
| U04 Compte inactif bloqué | `login()`, `establishLoginSessionById()`, `currentUser()` | Refus à la connexion (mot de passe ou Passkey) et perte d'accès immédiate |
| U05 Son propre profil uniquement | `UserController::profile*()` | L'identifiant vient de la session, jamais du formulaire |
| U06 Dernier admin actif protégé | `UserController` (transactions `FOR UPDATE`) | Ni suppression, ni désactivation, ni rétrogradation |
| U07 Passkeys | `PasskeyController` + `web-auth/webauthn-lib` | Challenge unique, origine/RP ID, signature, compteur |
| U08 Permissions avancées | `RoleController`, table `role_permission` | Matrice modifiable ; permissions Back Office réservées à l'administrateur |
| U09 2FA | `AuthController` + table `user_two_factor_challenges` | Code haché, 5 min, usage unique, 5 essais, blocage 60 s |
| Documents : chacun ses demandes | `DocumentController` | `WHERE user_id = :owner_id` dans toutes les requêtes citoyennes |
| Documents : agent ≠ auteur | `processingBlockReason()` | Un agent ne traite jamais sa propre demande (403) |
| Documents : attribution | `claimRequest()`, `processAssignedRequest()` | Premier agent à réclamer une demande non attribuée en devient responsable ; mise à jour SQL conditionnelle et atomique |
| Documents : transitions | constante `DocumentController::TRANSITIONS` | Seule source des transitions (contrôle + boutons) |
| Documents : motifs obligatoires | `REASON_REQUIRED` | Refus et complément exigent un texte |
| Documents : type utilisé non supprimable | `deleteType()` + clé étrangère `RESTRICT` | Désactivation proposée à la place |
| Documents : historique conservé | Clé étrangère `document_requests.user_id` `RESTRICT` | Un citoyen ayant des demandes ne peut pas être supprimé (message explicite) |

## 3. Architecture MVC (conforme aux ateliers)

```
CityFix/
├── index.php            point d'entrée unique : session sécurisée, en-têtes HTTP, expiration, switch ($action)
├── config/              database.php (Singleton PDO) · app.php (constantes, e(), url(), mailLogAllowed())
│                        mail.example.php · passkeys.example.php (modèles des fichiers *.local.php)
├── Controllers/         Controller.php (render + layout, flash, validation) · AuthController (sessions,
│                        2FA, CSRF, rôles) · PasskeyController · UserController · RoleController
│                        · DashboardController · HomeController · DocumentController
├── Models/              entités sans SQL ni logique métier : UserModel, RoleModel, PermissionModel,
│                        DocumentTypeModel, DocumentRequestModel
├── Views/               layout.php / layout_admin.php + includes/ (head, spinner, navbar, footer, scripts,
│                        admin_*) + pages (documents/, admin/...)
├── public/assets/       css · js (main, validation, admin, passkeys) · img · fonts
├── database/            scripts SQL (voir section 4)
├── storage/logs/        mail.log (mode test local des e-mails) — inaccessible depuis le navigateur
├── tests/               http_tests.py · webauthn_tests.py · TESTS.md · résultats
└── vendor/              dépendances Composer (PHPMailer, WebAuthn) — inaccessible depuis le navigateur
```

- **Workshop Sessions et Sécurité** : `Database` Singleton + `ATTR_EMULATE_PREPARES = false` ; modèles avec attributs privés, getters et `fromArray()` sans SQL ; toute la logique (SQL préparé, hachage, sessions, CSRF, rôles) dans les contrôleurs ; vues avec `htmlspecialchars()` (fonction `e()`) ; `session_regenerate_id(true)`, cookies HttpOnly + SameSite=Lax, `use_strict_mode`, expiration 30 min ; en-têtes CSP, X-Frame-Options, nosniff, Referrer-Policy ; `requireAuth()` / `requireRole()` / `requirePermission()` sur chaque page sensible.
- **Atelier Intégration Template** : éléments communs dans `Views/includes/` (head, spinner, navbar avec lien actif via `$currentPage`, footer + retour en haut, scripts) et `admin_*` pour le Back Office (sidebar dynamique, header, footer) ; `layout.php` / `layout_admin.php` reçoivent `$title`, `$currentPage`, `$content` ; `Controller::render()` capture la vue avec `ob_start()`.
- Écarts justifiés : table `roles` (relation 1,N) au lieu d'un ENUM ; permissions en base ; page 403 au lieu de `die()` ; design original (pas de template eLearning/TailAdmin).

**Circuit d'une requête** : navigateur → `index.php?action=…` → contrôleur (contrôle d'accès, validation, SQL préparé) → modèle (entité) → vue dans `layout.php` ou `layout_admin.php`.

## 4. Base de données

```
roles (id, nom UNIQUE, libelle, description)
users (id, #role_id, nom, prenom, email UNIQUE, telephone, password, statut, reset_token_hash, reset_expires_at, ...)
permissions (id, cle UNIQUE, libelle, reserve_admin)          role_permission (#role_id, #permission_id)
user_passkeys (id, #user_id, credential_id_hash UNIQUE, credential_id, user_handle, credential_record, ...)
user_two_factor_challenges (#user_id PK, challenge_hash, code_hash, attempts, expires_at, locked_until, consumed_at)
document_types (id, name, description, required_documents, processing_delay, is_active, ...)
document_requests (id, #user_id, #document_type_id, #agent_id, status, rejection_reason, created_at, updated_at)
```

| Relation | Cardinalité | Suppression |
|---|---|---|
| users → roles | N,1 | RESTRICT (rôle utilisé non supprimable) |
| roles ↔ permissions | N,N via role_permission | CASCADE |
| user_passkeys / user_two_factor_challenges → users | N,1 / 1,1 | CASCADE |
| document_requests → users (demandeur) | N,1 | **RESTRICT** (historique conservé) |
| document_requests → users (agent) | N,1 | SET NULL |
| document_requests → document_types | N,1 | **RESTRICT** (type utilisé non supprimable) |

### Ordre d'exécution des scripts SQL (phpMyAdmin › Importer)

⚠️ Aucun script n'est exécuté par l'application. **Faites toujours un export (sauvegarde) de la base avant.**

**A. Nouvelle installation (base vide)**

| # | Fichier | Rôle |
|---|---|---|
| 1 | `cityfix.sql` | Crée la base, les tables du module 1, les rôles, les permissions et l'admin. ⚠️ Contient des `DROP TABLE` : **uniquement sur une base vide** |
| 2 | `demo_data.sql` | *(facultatif)* comptes agent et citoyens de test |
| 3 | `migration_user_passkeys.sql` | Table des Passkeys (U07) |
| 4 | `migration_user_two_factor.sql` | Table des codes 2FA (U09) — **obligatoire pour se connecter par mot de passe** |
| 5 | `module_documents.sql` | Tables du module Documents |
| 6 | `migration_documents_permissions.sql` | Permissions du module Documents |
| 7 | `demo_documents.sql` | *(facultatif)* trois types de documents de démonstration |

**B. Base existante contenant des données** : ne **jamais** réimporter `cityfix.sql`. Appliquer seulement les fichiers 3 à 6 qui manquent : ils sont additifs (`CREATE TABLE IF NOT EXISTS`, `INSERT IGNORE`) et peuvent être relancés sans risque.

Si une migration manque, l'application l'indique au lieu de planter : connexion par mot de passe refusée avec un message (table 2FA), rubrique Passkeys signalée dans le profil, page « Documents indisponibles » (tables ou permissions du module 4).

## 5. Installation sur un ordinateur

**Prérequis** : XAMPP avec **PHP 8.2+** (vérifier : `C:\xampp\php\php.exe -v`), extensions `openssl` et `mbstring` activées dans `php.ini`.

1. Placer le dossier `CityFix` dans `C:\xampp\htdocs\` (Apache ne sert que ce dossier).
2. Installer les dépendances avec `composer install` depuis le dossier du projet.
3. Démarrer **Apache** et **MySQL** dans XAMPP.
4. Importer les scripts SQL dans l'ordre de la section 4.
5. Si MySQL a un mot de passe ou un autre nom de base : adapter `config/database.php`.
6. Copier `config/passkeys.example.php` en `config/passkeys.local.php` (voir section 6).
7. Ouvrir **`http://localhost/CityFix/`** (utiliser `localhost`, pas `127.0.0.1`, pour les Passkeys).

Compte administrateur initial : consulter les instructions du script SQL. Ne jamais publier ni utiliser un mot de passe par défaut en production.

## 6. Configuration

| Réglage | Fichier | Valeur par défaut |
|---|---|---|
| Connexion MySQL | `config/database.php` | localhost / cityfix / root / (vide) |
| Environnement | `config/app.php` → `APP_ENV` | `'local'` (mettre `'production'` en ligne) |
| Envoi des e-mails | `config/app.php` → `MAIL_MODE` | `'log'` (mode test local) |
| Durée de session | `config/app.php` → `SESSION_TEST_MODE` | `false` = 30 min ; `true` = 10 s (test) |
| 2FA | `config/app.php` → `TWO_FACTOR_*` | 300 s, 5 essais, blocage 60 s |
| Passkeys | `config/passkeys.local.php` | `rp_id = localhost`, origine `http://localhost` |

**E-mails (lien de réinitialisation et code 2FA)**
- **Mode test local** (`APP_ENV = 'local'` et `MAIL_MODE = 'log'`) : aucun e-mail réel ; le message est écrit dans `storage/logs/mail.log` (protégé par `.htaccess` et exclu de Git). La page de vérification l'indique ; le lien de réinitialisation est aussi affiché à l'écran.
- **Envoi réel** : copier `config/mail.example.php` en `config/mail.local.php` (exclu de Git), renseigner **vos** paramètres SMTP (Gmail : `smtp.gmail.com`, 587, TLS, *mot de passe d'application*), puis `MAIL_MODE = 'smtp'`.
- **Production** : le mode `'log'` est refusé. Sans SMTP, aucun code ni lien n'est écrit dans un journal : la connexion par mot de passe et la réinitialisation sont refusées (la connexion Passkey reste possible).

**Passkeys** : `rp_id` = nom d'hôte sans port ni chemin ; `allowed_origins` = origine exacte du site. Si Apache n'écoute pas sur le port 80, écrire par ex. `http://localhost:8080`. En production : HTTPS obligatoire.

## 7. Routes (`index.php?action=…`)

| Action | Méthode | Accès |
|---|---|---|
| `home`, `about`, `documents`, `document_type&id=` | GET | public |
| `register`, `login`, `forgot_password`, `reset_password&token=` | GET/POST | public (+ CSRF) |
| `two_factor` / `two_factor_verify` | GET / POST | connexion en cours de vérification |
| `passkey_login_options` / `passkey_login_verify` | POST JSON | public + CSRF |
| `passkey_registration_options` / `_verify`, `passkey_remove` | POST | `profile.manage` + CSRF |
| `logout` | POST | connecté |
| `profile`, `profile_update`, `password_update` | GET / POST | `profile.manage` |
| `my_requests`, `request_create`, `request_show`, `request_edit` | GET | rôle citoyen (ses demandes) |
| `request_store`, `request_update`, `request_cancel` | POST | rôle citoyen + CSRF |
| `agent_requests`, `agent_request_show`, `agent_request_claim`, `agent_request_process` (POST) | GET/POST | rôle agent + `documents.requests.process`; file commune à la lecture, détail/traitement limités aux demandes attribuées |
| `dashboard` | GET | rôle admin + `backoffice.access` |
| `users`, `user_show` / `user_create`, `user_store` / `user_edit`, `user_update` / `user_toggle` / `user_delete` | GET/POST | rôle admin + `users.view` / `.create` / `.edit` / `.toggle` / `.delete` |
| `roles`, `roles_update` | GET / POST | `roles.manage` (admin) |
| `admin_document_types`, `admin_document_type_create/_edit` (GET), `_store/_update/_toggle/_delete` (POST) | GET/POST | rôle admin + `documents.types.manage` |

Action inconnue → 404 ; permission insuffisante → 403 ; modification de données → POST + jeton CSRF uniquement.
Les anciennes routes administrateur du module de demandes ne sont plus enregistrées et renvoient 404. La permission `documents.requests.process` est réservée au rôle agent.

**Permissions par défaut** (modifiables dans *Back Office › Rôles & permissions*, sauf l'admin, verrouillé) :

| Permission | Citoyen | Agent | Admin |
|---|:-:|:-:|:-:|
| profile.manage | ✅ | ✅ | ✅ |
| backoffice.access, users.view | — | — | ✅ |
| users.create / edit / toggle / delete | — | — | ✅ |
| roles.manage | — | — | ✅ (réservée) |
| documents.requests.process | — | ✅ | — |
| documents.types.manage | — | — | ✅ |

## 8. Tests

- Cahier de tests : [`tests/TESTS.md`](tests/TESTS.md)
- Tests automatiques (base de **test** fraîche, mode e-mail local) :
  ```
  pip install requests cbor2 cryptography
  python tests/http_tests.py http://localhost/CityFix
  python tests/webauthn_tests.py http://localhost/CityFix
  ```
- Dernier résultat antérieur à la séparation des espaces (30/11/2026, environnement de test isolé) : **140/140** et **15/15** — voir `tests/resultats_tests_auto_2026-11-30.txt`. Les tests ajoutés pour cette séparation doivent être exécutés sur une base isolée.

## 9. Organisation du travail (Git / GitHub)

| Module | Branche |
|---|---|
| 1 — Gestion des utilisateurs | `feature/module1-utilisateurs` |
| 2 — Signalements citoyens | `feature/module2-signalements` |
| 3 — Services et interventions | `feature/module3-interventions` |
| 4 — Documents administratifs | `feature/module4-documents` |

Pour les modules suivants : réutiliser `Controller::render()`, les layouts, `AuthController::requirePermission()` et ajouter les nouvelles permissions par une migration additive.

## 10. Module 6 — Marchés municipaux

Le module permet de consulter les marchés actifs, gérer marchés et emplacements, puis déposer et suivre des demandes de réservation. Les agents et administrateurs traitent les demandes ; la gestion des marchés et emplacements reste réservée à l'administrateur.

Pour installer sur une base existante, exécuter dans cet ordre les migrations additives `database/markets.sql`, puis `database/market_requests.sql`. Elles suivent les migrations déjà nécessaires aux modules Utilisateurs et Documents. Ne pas réimporter `database/cityfix.sql` sur une base contenant des données.

Les scripts HTTP du module sont `tests/markets_http_tests.py` et `tests/market_requests_http_tests.py`. Les procédures et limites des campagnes sont documentées dans [`tests/TESTS.md`](tests/TESTS.md) ; exécuter ces suites uniquement sur une base de test isolée.
