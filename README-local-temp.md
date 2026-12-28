# CITYFIX — Plateforme intelligente de signalement citoyen

Projet Technologies Web 2A — ESPRIT (2026-2027).

CITYFIX permet aux citoyens de signaler les problèmes urbains (nids-de-poule, éclairage en panne, déchets, fuites d'eau, espaces verts dégradés), aux agents municipaux de traiter les demandes et aux administrateurs de superviser la plateforme.

> **État actuel : Module 1 — U07/U09 intégrés au code.** Les Passkeys nécessitent la migration additive et la configuration RP/origine ; la connexion par mot de passe nécessite un SMTP fonctionnel pour l’envoi du code 2FA. Ces prérequis ne sont pas appliqués automatiquement.
> Les modules 2 (signalements), 3 (services et interventions) et 4 (documents administratifs) figurent dans la conception générale mais ne sont pas encore développés (aucune table, aucune page).

---

## 1. Fonctionnalités du Module 1

**Front Office (citoyens)**
- Page d'accueil (hero, concept Smart City, services, étapes) et page « À propos »
- Inscription (rôle citoyen imposé par le serveur), connexion, déconnexion
- Mot de passe oublié / réinitialisation par lien sécurisé (mode test local ou envoi SMTP)
- Espace citoyen : modification du profil et du mot de passe
- Authentification par Passkey/WebAuthn et gestion des Passkeys depuis le profil
- Vérification à deux étapes par code e-mail après une connexion par mot de passe

**Back Office (agents et administrateurs, selon les permissions)**
- Tableau de bord : statistiques (total, par rôle, comptes inactifs), derniers inscrits
- Liste des utilisateurs avec recherche, filtres (rôle, statut) et pagination
- Fiche détail, création, modification, activation / désactivation, suppression
- Rôles et permissions : 3 rôles prédéfinis, matrice de permissions modifiable par l'administrateur

**Sécurité**
- Mots de passe hachés avec `password_hash()` et vérifiés avec `password_verify()`
- Sessions sécurisées (`use_strict_mode`, `cookie_httponly`, `cookie_samesite=Lax`), `session_regenerate_id(true)` à la connexion, expiration après 30 min d'inactivité
- Contrôle d'accès **côté serveur** avant chaque opération ; compte relu en base à chaque requête (un compte désactivé perd l'accès immédiatement)
- Protection CSRF (jeton par session, `hash_equals()`), XSS (`htmlspecialchars` partout + CSP), injections SQL (PDO, requêtes préparées natives)
- En-têtes HTTP : Content-Security-Policy, X-Frame-Options, X-Content-Type-Options, Referrer-Policy
- Protection du **dernier administrateur actif** (ni suppression, ni désactivation, ni rétrogradation) ; un administrateur ne peut pas modifier son propre rôle/statut ni se supprimer ; seul un administrateur peut agir sur un compte administrateur
- Limitation des tentatives de connexion (5 échecs → 60 s d'attente)
- Passkeys : challenge à usage unique, validation de l'origine/RP ID/signature, credential stocké côté serveur et clé privée conservée par l'authentificateur
- Connexion par mot de passe : aucun accès avant validation d'un code e-mail temporaire, haché et limité dans le temps ; nécessite un SMTP configuré
- Dossiers internes (`config/`, `database/`, `storage/`, `vendor/`, `tests/`) inaccessibles depuis le navigateur (`.htaccess`)

**Validation des formulaires** : côté serveur (PHP, toujours) et côté client (JavaScript) — champs obligatoires, format e-mail, longueurs, téléphone, règles du mot de passe, confirmation, messages clairs sous chaque champ.

## 2. Technologies

| Élément | Choix |
|---|---|
| Back-end | PHP 8.2 (sans framework), architecture MVC |
| Base de données | MySQL / MariaDB via PDO |
| Front-end | HTML5, CSS3 (design original, sans template ni framework CSS), JavaScript natif |
| Polices | Inter et Plus Jakarta Sans, hébergées localement (licence OFL) |
| Icônes | SVG intégrés |
| E-mails | PHPMailer via Composer |
| WebAuthn | web-auth/webauthn-lib 5.x (PHP 8.2+) |
| Environnement | XAMPP (Apache + MySQL) |
| Versionnement | Git / GitHub |

## 3. Architecture (MVC — conforme aux ateliers du professeur)

```
CityFix/
├── index.php                 point d'entrée unique, routage ?action=, session, en-têtes, expiration
├── config/
│   ├── database.php          classe Database (Singleton PDO, getConnexion())
│   ├── app.php               constantes (session, e-mail, pagination) + fonctions e(), url(), asset()
│   ├── mail.example.php      modèle de configuration SMTP (copier en mail.local.php)
│   └── passkeys.example.php  modèle RP/origines WebAuthn (copier en passkeys.local.php)
├── Controllers/
│   ├── Controller.php        contrôleur de base : render() avec layout, redirection, flash, validation
│   ├── AuthController.php    inscription, connexion, déconnexion, réinitialisation, 2FA, sessions, permissions, CSRF
│   ├── PasskeyController.php cérémonies WebAuthn, stockage et suppression des credentials
│   ├── UserController.php    profil + CRUD des utilisateurs (Back Office)
│   ├── RoleController.php    matrice des permissions
│   ├── DashboardController.php
│   └── HomeController.php    accueil, à propos
├── Models/                   entités : attributs privés, getters/setters, fromArray() (aucun SQL)
│   ├── UserModel.php · RoleModel.php · PermissionModel.php
├── Views/
│   ├── layout.php            habillage Front Office  ($title, $currentPage, $content)
│   ├── layout_admin.php      habillage Back Office
│   ├── includes/             head, spinner, navbar, footer, scripts, flash,
│   │                         admin_head, admin_sidebar, admin_header, admin_footer, admin_scripts,
│   │                         icons.php, form_helpers.php, auth_aside.php
│   ├── index.php · about.php · login.php · two_factor.php · register.php · forgot_password.php
│   ├── reset_password.php · profile.php · 403.php · 404.php
│   └── admin/ dashboard.php · users/{index,show,create,edit,_form}.php · roles/index.php
├── public/assets/            css/ (base, components, front, admin) · js/ (main, validation, admin, passkeys) · img/ · fonts/
├── database/                 cityfix.sql · migration_user_passkeys.sql (migration additive non exécutée) · demo_data.sql
├── storage/logs/             mail.log (mode test des e-mails)
├── vendor/                   dépendances Composer (PHPMailer, WebAuthn et autoloader)
└── tests/                    http_tests.py · TESTS.md · résultats
```

**Circuit d'une requête** : navigateur → `index.php?action=…` → contrôleur (contrôle d'accès, validation, SQL préparé) → modèle (entité) → vue affichée dans `layout.php` ou `layout_admin.php`.

**Correspondance avec les ateliers**
- *Atelier Intégration Template* : découpage en includes (`head`, `spinner`, `navbar` avec lien actif, `footer` + retour en haut, `scripts`) ; Back Office découpé en `admin_*` ; `layout.php` + `Controller::render()` qui capture `$content`.
- *Workshop Sessions et Sécurité* : `Database` Singleton, modèles sans SQL, `AuthController` (`requireAuth`, `hasRole`, `requireRole`, CSRF), `index.php` + `switch ($action)`, `password_hash`/`password_verify`, sessions sécurisées, expiration, en-têtes HTTP.
- Écarts justifiés : table `roles` (relation 1,N) au lieu d'un ENUM ; permissions en base (modifiables par l'admin) ; page 403 au lieu de `die()` ; assets dans `public/assets/` ; design original (pas de template eLearning/TailAdmin).

## 4. Base de données

```
roles (id, nom UNIQUE, libelle, description)
users (id, #role_id, nom, prenom, email UNIQUE, telephone, password, statut,
       reset_token_hash, reset_expires_at, created_at, updated_at)
permissions (id, cle UNIQUE, libelle, reserve_admin)
role_permission (#role_id, #permission_id)
user_passkeys (migration optionnelle : user_id, credential_id_hash, credential_id,
               user_handle, credential_record, created_at, last_used_at)
```

- `users.role_id` → `roles.id` : **1,N** (un rôle, plusieurs utilisateurs), `ON DELETE RESTRICT`
- `role_permission` : association **N,N** entre rôles et permissions
- Rôles prédéfinis : `citoyen`, `agent`, `admin` (pas de CRUD des rôles)
- Permissions : `profile.manage`, `backoffice.access`, `users.view`, `users.create`, `users.edit`, `users.toggle`, `users.delete`, `roles.manage` (réservée à l'admin)

| Permission | Citoyen | Agent | Admin |
|---|:-:|:-:|:-:|
| profile.manage | ✅ | ✅ | ✅ |
| backoffice.access | — | ✅ | ✅ |
| users.view | — | ✅ | ✅ |
| users.create / edit / toggle / delete | — | — | ✅ |
| roles.manage | — | — | ✅ (verrouillé) |

(valeurs par défaut, modifiables dans *Back Office › Rôles & permissions*, sauf celles de l'admin)

## 5. Installation (sur un autre ordinateur)

**Prérequis** : XAMPP avec **PHP 8.2** ou plus (vérifier : `C:\xampp\php\php.exe -v`).

1. Copier le dossier `CityFix` dans `C:\xampp\htdocs\` (ou `git clone <url-du-depot> C:\xampp\htdocs\CityFix`).
2. Exécuter `composer install` depuis le dossier du projet.
3. Démarrer **Apache** et **MySQL** dans le panneau XAMPP.
4. Ouvrir `http://localhost/phpmyadmin` → onglet **Importer** → choisir `database/cityfix.sql` → **Exécuter**.
   (Crée la base `cityfix`, les tables, les rôles, les permissions et le compte administrateur.)
5. *(Facultatif)* Importer aussi `database/demo_data.sql` pour avoir des comptes agent et citoyen de test.
6. Si votre MySQL a un mot de passe ou un autre nom de base : modifier les constantes de `config/database.php`.
7. Ouvrir **`http://localhost/CityFix/`**.

**Compte administrateur initial** : `admin@cityfix.tn` / `Admin@2026` → **changer ce mot de passe** après la première connexion (*Mon profil*).

> ⚠️ Importer `cityfix.sql` **supprime et recrée** les tables : ne pas le faire sur une base contenant des données réelles.

## 6. Configuration

| Réglage | Fichier | Valeur par défaut |
|---|---|---|
| Connexion MySQL | `config/database.php` | localhost / cityfix / root / (vide) |
| Durée de session | `config/app.php` → `SESSION_TEST_MODE` | `false` = 30 min ; `true` = 10 s (test) |
| Envoi des e-mails | `config/app.php` → `MAIL_MODE` | `'log'` (mode test local) |
| Passkeys | `config/passkeys.local.php` (copier `config/passkeys.example.php`) | non configuré |
| Utilisateurs par page | `config/app.php` → `USERS_PER_PAGE` | 10 |

**Activer l'envoi réel des e-mails (PHPMailer + SMTP)**
1. Copier `config/mail.example.php` en `config/mail.local.php` (fichier exclu de Git).
2. Renseigner les paramètres SMTP (Gmail : `smtp.gmail.com`, port 587, TLS, *mot de passe d'application*).
3. Dans `config/app.php`, mettre `MAIL_MODE = 'smtp'`.
4. Vérifier que l'extension `openssl` est activée dans `C:\xampp\php\php.ini`.

En mode `'log'`, le lien de réinitialisation est écrit dans `storage/logs/mail.log` et affiché à l'écran (uniquement si `APP_ENV = 'local'`).
La 2FA ne bascule jamais sur le mode journal : en l'absence de SMTP configuré et fonctionnel, la connexion par mot de passe est refusée. Une connexion Passkey reste possible.

**Activer les Passkeys**
1. Copier `config/passkeys.example.php` vers `config/passkeys.local.php`.
2. Configurer `rp_id` comme nom d'hôte (sans chemin ni port) et `allowed_origins` comme origine exacte du site.
3. En production, utiliser HTTPS. `http://localhost` est accepté pour le développement local.
4. Après sauvegarde, appliquer manuellement `database/migration_user_passkeys.sql`. Cette migration n'est jamais exécutée par l'application.

## 7. Routes (`index.php?action=…`)

| Action | Méthode | Accès | Rôle |
|---|---|---|---|
| `home` (défaut) | GET | public | Accueil |
| `about` | GET | public | À propos |
| `register` | GET/POST | public | Inscription |
| `login` | GET/POST | public | Connexion |
| `two_factor` / `two_factor_verify` | GET / POST | session de vérification | Code e-mail temporaire |
| `passkey_login_options` / `passkey_login_verify` | POST | public + CSRF | Connexion Passkey |
| `passkey_registration_options` / `passkey_registration_verify` | POST | `profile.manage` + CSRF | Enregistrement Passkey |
| `passkey_remove` | POST | `profile.manage` + CSRF | Supprimer sa Passkey |
| `logout` | POST | connecté | Déconnexion |
| `forgot_password` | GET/POST | public | Demande de lien |
| `reset_password&token=…` | GET/POST | public (jeton valide) | Nouveau mot de passe |
| `profile` | GET | `profile.manage` | Espace citoyen |
| `profile_update` | POST | `profile.manage` | Modifier le profil |
| `password_update` | POST | `profile.manage` | Changer le mot de passe |
| `dashboard` | GET | `backoffice.access` | Tableau de bord |
| `users` (`&q=&role=&statut=&page=`) | GET | `users.view` | Liste, recherche, filtres |
| `user_show&id=` | GET | `users.view` | Détail |
| `user_create` / `user_store` | GET / POST | `users.create` | Création |
| `user_edit&id=` / `user_update` | GET / POST | `users.edit` | Modification |
| `user_toggle` | POST | `users.toggle` | Activer / désactiver |
| `user_delete` | POST | `users.delete` | Suppression |
| `roles` / `roles_update` | GET / POST | `roles.manage` | Permissions des rôles |

Toute action inconnue → page 404 ; permission insuffisante → page 403. Les actions qui modifient des données n'acceptent que POST avec un jeton CSRF.

## 8. Tests

- Cahier de tests complet : [`tests/TESTS.md`](tests/TESTS.md)
- Tests automatiques : `python tests/http_tests.py http://localhost/CityFix` (base fraîche requise) — **69/69 réussis** au 23/11/2026.
- Tester l'expiration de session : `SESSION_TEST_MODE = true` dans `config/app.php`, se connecter, attendre plus de 10 s, recharger → retour à la connexion. Remettre `false` ensuite.

## 9. Organisation du travail (Git / GitHub)

| Module | Responsable | Branche |
|---|---|---|
| 1 — Gestion des utilisateurs | Étudiant 1 | `feature/module1-utilisateurs` |
| 2 — Signalements citoyens | Étudiant 2 | `feature/module2-signalements` |
| 3 — Services et interventions | Étudiant 3 | `feature/module3-interventions` |
| 4 — Documents administratifs | Étudiant 4 | `feature/module4-documents` |

Bonnes pratiques : une branche par module, commits courts et explicites (`feat(users): filtre par statut`), *pull requests* vers `develop` puis `main`, suivi des tâches dans un **GitHub Project Board** (À faire / En cours / Terminé), intégration finale sur une seule machine.

Pour les modules suivants : réutiliser `Controller::render()`, les layouts, `AuthController::requirePermission()` et ajouter de nouvelles permissions dans la table `permissions`.

## 10. Fichiers temporaires

- `test_css.html` : page de test des styles (étape 1), conservée jusqu'à la validation finale.
