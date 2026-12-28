# CITYFIX — Smart City Digital Services Platform

CITYFIX is a PHP MVC web application developed for the Esprit PIDEV 2nd Year Engineering Program (Academic Year 2026–2027). It provides municipal online services for citizens, municipal agents, and administrators.

The platform centralizes identity management, administrative document requests, and municipal market reservation workflows. It aims to reduce in-person handling, provide clearer service statuses, and give authorized municipal staff a structured environment for processing requests.

## Table of Contents

- [Project Overview](#project-overview)
- [Implemented Modules](#implemented-modules)
- [Technology Stack](#technology-stack)
- [Project Architecture](#project-architecture)
- [Database](#database)
- [Security](#security)
- [Installation and Configuration](#installation-and-configuration)
- [Routes](#routes)
- [Testing](#testing)
- [Git and Team Collaboration](#git-and-team-collaboration)
- [Team Members](#team-members)
- [Academic Context](#academic-context)

## Project Overview

### Objectives

- Give citizens a single account for accessing municipal services.
- Publish administrative document types and their supporting requirements.
- Allow citizens to submit, review, update, or cancel eligible requests.
- Allow authorized agents to process document requests and market reservation requests.
- Allow administrators to manage users, permissions, document types, markets, and locations.
- Preserve server-side authorization and audit information for administrative decisions.

### Target Users

| User group | Main use |
|---|---|
| Citizens | Register and sign in, manage their profile, submit document requests, submit market reservation requests, and follow request statuses |
| Municipal agents | Manage assigned document requests and process market reservation requests within the Back Office or authorized Front Office views |
| Administrators | Manage accounts, roles and permissions, document types, markets, locations, and supervision pages |
| Public visitors | Browse the home page, document catalogue, active markets, and public market details |

## Implemented Modules

### Module 1 — User Management

**Purpose**

Manage accounts, roles, permissions, authentication, and personal profiles.

**Front Office**

- Citizen registration.
- Login and logout.
- Password-based login with optional email verification in two-factor mode.
- WebAuthn/Passkey registration and login.
- Forgot-password and reset-password workflows.
- Profile consultation and update.
- Password change.
- Session inactivity logout.

**Back Office**

- Dashboard.
- Paginated, searchable user list.
- Filters by role and account status.
- User detail, creation, editing, activation, and deactivation.
- User deletion, with server-side protections.
- Role and permission matrix for configurable non-administrator roles.
- Protection of the last active administrator against unsafe removal or role/status changes.

**Implemented roles**

- `citoyen`
- `agent`
- `admin`

**Interactions**

User accounts are referenced by document requests, market reservation requests, document attachments, request history, and processing fields.

### Document Management

This repository historically references this implementation as Module 4 in tests and presentation documentation.

**Purpose**

Provide an administrative document catalogue and a complete lifecycle for document requests.

**Public Front Office**

- Catalogue of active document types.
- Document type details.
- Required supporting documents and expected processing delay.
- Public attestation verification route.

**Citizen Front Office**

- Create a document request.
- Upload PDF, JPG, JPEG, or PNG attachments.
- View only the citizen's own requests.
- Filter requests by status and priority.
- View request details and progress.
- Edit or cancel eligible requests.
- Download the generated attestation PDF.
- Download or remove eligible supporting attachments.

**Agent interface**

- View the shared request queue.
- Claim an available request atomically.
- Work only on requests assigned to the agent.
- Update status, priority, and add required rejection/complement reasons.

**Administrator interface**

- Create, view, edit, activate, and deactivate document types.
- Prevent deletion of a document type that is already referenced by requests.
- Does not receive the citizen document-request administration role from the default document permissions.

**Implemented advanced document features**

- Request prioritization: `urgente`, `normale`, `faible`.
- Generated attestations with a unique reference, verification token, file hash, and PDF download.
- Supporting attachments with server-side extension, MIME, image/PDF signature, and size checks.
- Automated attachment analysis with statuses such as valid technical, incomplete, invalid, or human verification.

**Interactions**

Document requests reference a citizen, an assigned agent, and a document type. The module uses the common authentication, role, permission, CSRF, and layout infrastructure.

### Municipal Markets Management

**Purpose**

Publish municipal markets and manage their commercial locations and reservation requests.

**Public Front Office**

- Browse active markets.
- View market details.
- View the market's locations, available totals, occupied totals, surface area, and price.

**Citizen Front Office**

- Submit a reservation request for an available location.
- View only their own requests.
- Edit or cancel a request while it is pending.
- View request status history and rejection reasons.

**Back Office**

- Manage market CRUD operations.
- Manage location CRUD operations.
- Prevent deletion of a market that still has locations.
- Filter reservation requests by status, market, and date.
- Accept or reject pending reservation requests.
- Prevent conflicting or concurrent allocation of the same location.

**CRUD summary**

| Entity | Public read | Citizen operations | Agent operations | Administrator operations |
|---|:-:|:-:|:-:|:-:|
| Markets | Active markets | None | No market CRUD | Full CRUD |
| Locations | Active-market locations | Request an eligible location | No location CRUD | Full CRUD |
| Reservation requests | No direct public access | Create, view own, edit pending, cancel pending | View/filter/process where permission is granted | View/filter/process with `markets.requests.manage` |

**Interactions**

Reservation requests reference a citizen, a location, an optional processor, and a market through the location relation. Status changes are stored in `market_request_history`.

### Other Implemented Areas

- Public home and about pages.
- Citizen profile.
- Shared Front Office navigation and footer.
- Shared administrator sidebar and header.
- 403 and 404 pages.
- Responsive Poppins/Inter design system with light and dark theme support.

No active signalement or intervention module is currently implemented in the source tree. SQL and test references mentioning Modules 2 or 3 should not be interpreted as completed features unless corresponding controllers, models, routes, and views exist.

## Technology Stack

| Area | Technology |
|---|---|
| Server | PHP 8.2.12 confirmed locally; Composer declares PHP `>=8.2` |
| Database | MySQL/MariaDB, InnoDB, `utf8mb4` |
| Database access | Native PDO, prepared statements with emulated prepares disabled |
| Web server | Apache under XAMPP |
| Front end | HTML5, CSS, JavaScript |
| Email | PHPMailer through Composer for SMTP mode |
| Passkeys | WebAuthn library: `web-auth/webauthn-lib` |
| Dependency manager | Composer |
| HTTP testing | Python 3 with `requests`; WebAuthn tests may require additional Python dependencies |

The project does not include a JavaScript build tool or frontend framework. CSS and JavaScript are served directly from `public/assets`.

## Project Architecture

CITYFIX follows a conventional MVC architecture with a single front controller.

```text
CityFix/
├── index.php                 # Routes requests by ?action=...
├── Controllers/
│   ├── Controller.php        # Rendering, redirects, flash messages, validation, CSRF
│   ├── AuthController.php
│   ├── PasskeyController.php
│   ├── UserController.php
│   ├── RoleController.php
│   ├── DashboardController.php
│   ├── HomeController.php
│   ├── DocumentController.php
│   ├── MarketController.php
│   ├── LocationController.php
│   └── MarketRequestController.php
├── Models/
│   ├── UserModel.php
│   ├── RoleModel.php
│   ├── PermissionModel.php
│   ├── DocumentTypeModel.php
│   ├── DocumentRequestModel.php
│   ├── DocumentAttachmentModel.php
│   ├── DocumentAttestationModel.php
│   ├── MarketModel.php
│   ├── LocationModel.php
│   └── MarketRequestModel.php
├── Services/
│   └── AttachmentAnalyzer.php
├── Views/
│   ├── layout.php
│   ├── layout_admin.php
│   ├── includes/
│   ├── admin/
│   ├── documents/
│   ├── market_requests/
│   ├── markets.php
│   └── market.php
├── config/
│   ├── app.php
│   ├── database.php
│   └── example configuration templates
├── database/
│   └── SQL schemas and migrations
├── public/
│   └── assets/
│       ├── css/
│       ├── js/
│       ├── img/
│       └── fonts/
├── storage/
│   ├── attachments/
│   ├── attestations/
│   └── logs/
├── tests/
├── vendor/
├── composer.json
└── composer.lock
```

The request lifecycle is:

`HTTP request -> index.php action switch -> controller authorization/validation -> PDO query -> model mapping -> layout/view rendering`

SQL is not embedded in the model classes. Models primarily represent mapped entity data and expose getters.

## Database

The primary database name is `cityfix`.

### Core Tables

| Table | Purpose |
|---|---|
| `roles` | Predefined technical roles: citizen, agent, and administrator |
| `users` | Accounts, profile data, password hash, status, and role |
| `permissions` | Named permissions and administrator-only restrictions |
| `role_permission` | Many-to-many assignments between roles and permissions |
| `user_passkeys` | WebAuthn credential records |
| `user_two_factor_challenges` | Two-factor challenge state for password login |
| `document_types` | Document type catalogue and required supporting documents |
| `document_requests` | Citizen document requests and processing status |
| `document_attestations` | One digital attestation per document request |
| `document_attachments` | Uploaded supporting documents and automated analysis results |
| `markets` | Municipal markets and active/inactive status |
| `market_locations` | Locations, surface area, price, and availability |
| `market_requests` | Citizen reservation requests and decision state |
| `market_request_history` | Status changes and processing actors |

### Important Relationships

- `users.role_id -> roles.id`: many users to one role.
- `role_permission.role_id -> roles.id` and `role_permission.permission_id -> permissions.id`: many-to-many permissions.
- `document_requests.user_id -> users.id`: deleting a citizen is restricted if document requests exist.
- `document_requests.agent_id -> users.id`: assigned agent is set to `NULL` if the user is deleted.
- `document_requests.document_type_id -> document_types.id`: deletion is restricted while a request exists.
- `document_attestations.request_id -> document_requests.id`: one attestation per request and cascading deletion.
- `document_attachments.request_id -> document_requests.id`: cascading deletion.
- `document_attachments.uploaded_by -> users.id`: uploader deletion is restricted.
- `market_locations.id_marche -> markets.id`: location deletion is constrained by its market.
- `market_requests.user_id -> users.id`: cascading deletion.
- `market_requests.location_id -> market_locations.id`: location deletion is restricted.
- `market_requests.processed_by -> users.id`: processor is set to `NULL` if the account is deleted.
- `market_request_history.request_id -> market_requests.id`: cascading deletion.
- `market_request_history.changed_by -> users.id`: actor is set to `NULL` if the account is deleted.

### SQL Import Order

Use a disposable/test database and create a backup before applying migrations.

For a new installation:

1. `database/cityfix.sql` — creates `cityfix`, core user/role tables, initial permissions, and the initial administrator account.
2. `database/migration_user_passkeys.sql` — creates `user_passkeys`.
3. `database/migration_user_two_factor.sql` — creates `user_two_factor_challenges`.
4. `database/module_documents.sql` — creates document types and requests.
5. `database/migration_documents_permissions.sql` — adds document permissions.
6. `database/migration_documents_advanced.sql` — adds priorities, attestations, and attachments.
7. `database/markets.sql` — creates markets and locations and adds `markets.manage`.
8. `database/market_requests.sql` — creates reservation and history tables and adds `markets.requests.manage`.

Optional demonstration data:

- `database/demo_data.sql` — additional demonstration accounts.
- `database/demo_documents.sql` — demonstration document types.

Do not re-import `database/cityfix.sql` into a database containing application data. It recreates and drops core tables. Migrations marked additive should be reviewed and applied only when their tables or columns are absent.

## Security

The following mechanisms are implemented in the current source.

- **Password hashing:** `password_hash()` and `password_verify()` for account passwords.
- **SQL injection mitigation:** PDO native prepared statements, disabled emulated prepares, and bound parameters.
- **Server-side validation:** identity, password, role, status, document, market, location, and reservation input validation.
- **CSRF protection:** generated session token and verification for mutating POST actions.
- **POST-only mutations:** destructive and data-changing actions use POST rather than links.
- **Role and permission checks:** server-side `requireAuth()`, `requireRole()`, and `requirePermission()` checks.
- **User isolation:** citizen queries restrict data to the authenticated user's ID.
- **Account status enforcement:** inactive accounts are blocked from authentication and lose access if disabled during an active session.
- **Protected administrator account:** server-side safeguards protect the last active administrator.
- **Session security:** strict session mode, cookie-only sessions, HttpOnly cookies, SameSite=Lax, session ID regeneration, and inactivity expiration.
- **Security headers:** X-Frame-Options, nosniff, Referrer-Policy, and a CSP in `index.php`.
- **Password reset:** random token, SHA-256 storage, expiration, and usage control.
- **Two-factor authentication:** six-digit codes with hashing, expiration, attempt limit, temporary lock, and consumption state.
- **Passkeys:** WebAuthn challenge and origin validation, credential record storage, and credential usage tracking.
- **File upload security:** allowed extensions and real MIME types, PDF/image signatures, size limits, path/character restrictions, randomized stored names, and out-of-public storage.
- **File hash verification:** attachments and attestations keep SHA-256 hashes.
- **Output escaping:** values are escaped with `e()`/`htmlspecialchars()` before rendering.

Access to internal directories is also intended to be protected through Apache `.htaccess` rules. Internal directory configuration should still be verified on the deployed server.

## Installation and Configuration

### Prerequisites

- XAMPP
- Apache
- PHP 8.2 or newer
- MySQL or MariaDB
- Composer
- PHP extensions required by the project, including `openssl`, `mbstring`, `fileinfo`, and typical PDO MySQL support

This project was locally verified with PHP 8.2.12. Composer requires PHP 8.2 or newer.

### Install

1. Place or clone the project under XAMPP's web root:

   ```text
   C:\xampp\htdocs\CITYFIX\CityFix
   ```

2. Start Apache and MySQL in XAMPP.

3. Install Composer dependencies:

   ```powershell
   cd C:\xampp\htdocs\CITYFIX\CityFix
   composer install
   ```

4. Import the SQL files in the order listed in [SQL Import Order](#sql-import-order).

5. Configure `config/database.php` if the MySQL host, database name, user, or password differs from the defaults.

6. Create local configuration files from the available example/template files if SMTP or Passkey settings are needed.

7. Open:

   ```text
   http://localhost/CITYFIX/CityFix/
   ```

Use `localhost` rather than `127.0.0.1` when testing Passkeys unless the configuration explicitly allows the other origin.

### Database Configuration

The default connection in `config/database.php` uses:

- Host: `localhost`
- Database: `cityfix`
- User: `root`
- Password: empty
- Charset: `utf8mb4`

Do not use real credentials or secrets in committed configuration files.

### Application Configuration

`config/app.php` defines:

- Application name and environment.
- Session lifetime.
- Email mode.
- Reset-token lifetime.
- Two-factor lifetime, attempt count, and lock duration.

Local email delivery can write to `storage/logs/mail.log`. SMTP settings are separated into local configuration. Production must not use the local mail-log mode.

For a disposable HTTP test database, `Database::getConnexion()` may use the `CITYFIX_TEST_DB` environment variable when `APP_ENV` is local and the database name matches the permitted character format.

## Routes

All application routes use the `?action=...` convention in `index.php`.

| Area | Example actions |
|---|---|
| Public | `home`, `about`, `documents`, `document_type`, `attestation_verify` |
| Authentication | `register`, `login`, `logout`, `forgot_password`, `reset_password`, `two_factor`, `two_factor_verify` |
| Passkeys | `passkey_login_options`, `passkey_login_verify`, `passkey_registration_options`, `passkey_registration_verify`, `passkey_remove` |
| Citizen profile | `profile`, `profile_update`, `password_update` |
| Document requests | `my_requests`, `request_create`, `request_store`, `request_show`, `request_edit`, `request_update`, `request_cancel` |
| Document attachments | `request_attachment_store`, `request_attachment_delete`, `request_attachment_download`, `attestation_download` |
| Document agents | `agent_requests`, `agent_request_show`, `agent_request_claim`, `agent_request_process`, `agent_request_priority` |
| User administration | `dashboard`, `users`, `user_show`, `user_create`, `user_store`, `user_edit`, `user_update`, `user_toggle`, `user_delete` |
| Roles | `roles`, `roles_update` |
| Document administration | `admin_document_types`, `admin_document_type_create`, `admin_document_type_store`, `admin_document_type_edit`, `admin_document_type_update`, `admin_document_type_toggle`, `admin_document_type_delete` |
| Public markets | `markets`, `market_show` |
| Market administration | `admin_markets`, `admin_market_show`, `admin_market_create`, `admin_market_store`, `admin_market_edit`, `admin_market_update`, `admin_market_delete` |
| Location administration | `admin_locations`, `admin_location_show`, `admin_location_create`, `admin_location_store`, `admin_location_edit`, `admin_location_update`, `admin_location_delete` |
| Citizen reservation requests | `market_requests`, `market_request_show`, `market_request_create`, `market_request_store`, `market_request_edit`, `market_request_update`, `market_request_cancel` |
| Reservation administration | `admin_market_requests`, `admin_market_request_show`, `admin_market_request_edit`, `admin_market_request_update`, `admin_market_request_accept`, `admin_market_request_reject` |

Unknown actions return 404. Insufficient permissions return 403.

## Testing

The repository contains automated HTTP and WebAuthn test scripts, but only existing recorded results are considered verified documentation.

### Recorded Automated Results

The report `tests/resultats_tests_auto_2026-11-30.txt` records:

- `tests/http_tests.py`: 140 of 140 checks passed.
- `tests/webauthn_tests.py`: 15 of 15 checks passed.

That campaign ran with PHP 8.3.6, MariaDB 10.11.14, a fresh database, and the PHP built-in server. It did not include the later municipal markets merge or all later UI changes.

The current repository does not contain a recorded pass/fail result for:

- `tests/markets_http_tests.py`
- `tests/market_requests_http_tests.py`
- `tests/module2_advanced_tests.py`

These scripts must therefore be described as present and mutation-capable, not as verified as passing.

### Test Safety

Market and reservation test scripts create and modify database records. Use only a disposable test database. Follow `tests/TESTS.md` and configure test environment variables instead of changing application source or production data.

Examples:

```powershell
python tests/http_tests.py http://localhost/CityFix
python tests/webauthn_tests.py http://localhost/CityFix
python tests/markets_http_tests.py http://localhost/CityFix
python tests/market_requests_http_tests.py http://127.0.0.1:8090
```

Run Python and browser tests only after importing the required schemas and configuring a local test environment.

### Features Still Requiring Manual Validation

- Real SMTP delivery.
- Real Passkey registration and login in a browser.
- Browser validation of the latest responsive UI at 375, 768, and 1440 px.
- Complete document and market workflows against a disposable XAMPP database.
- Municipal market and reservation HTTP suites.
- Confirmation that Apache `.htaccess` rules block direct access to internal directories on each deployment.
- Two-factor login handling in HTTP test suites that currently use password-login redirects.

## Git and Team Collaboration

The latest integration work combines the document branch and the municipal markets branch.

- Document branch: `Gestion-Des-Documents`
- Municipal markets branch: `module-marches-municipaux`
- Integration commit: `0423d91` (`merge: integrate municipal markets module`)
- Commit 0423d91 verified parents:
  - `3ccf331349d3db4149511a6b901f942f1712d770`
  - `c8ce07f2b3dae1f196286e699d48257d5eb3ff9b`
- Parent `3ccf331` represents the completed document management work.
- Parent `c8ce07f` represents the municipal markets implementation.

The merge commit proves that the source branches were integrated. It does not by itself prove that every market, document, UI, or security workflow has passed an automated campaign.

## Team Members

| Name | Verified responsibility |
|---|---|
| Youssef Smeti | User management, document management, integration work, and repository merge commit |
| Rayan Somai | Municipal markets module |
| `[To be confirmed]` | Other team member names and responsibilities |

Names and responsibilities are limited to information verifiable from Git history and repository documentation.

## Academic Context

CITYFIX is a web application project developed as part of the PIDEV — 2nd Year Engineering Program at Esprit School of Engineering, Tunisia, for the 2026–2027 academic year.
