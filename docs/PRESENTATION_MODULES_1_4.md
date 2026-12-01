# CITYFIX — Présenter les modules 1 et 4 au professeur

Ce document explique simplement comment fonctionnent les deux modules, puis propose un scénario de démonstration de 10 minutes.

---

## 1. Rappel : l'architecture demandée par les ateliers

| Couche | Rôle (Workshop Sessions et Sécurité) | Exemple dans CITYFIX |
|---|---|---|
| **Modèle** | Représente une donnée : attributs privés, getters, `fromArray()`. Pas de SQL. | `DocumentRequestModel` (une demande) |
| **Contrôleur** | Toute la logique : SQL préparé, validation, sessions, CSRF, rôles. | `DocumentController::processRequest()` |
| **Vue** | Affiche du HTML avec les données reçues, échappées par `e()`. | `Views/documents/requests/show.php` |

Une requête suit toujours le même chemin : `index.php?action=…` → `switch ($action)` → méthode du contrôleur → vue insérée dans `layout.php` (site) ou `layout_admin.php` (Back Office) par `Controller::render()` (Atelier Intégration Template, étape 8).

---

## 2. Module 1 — Gestion des utilisateurs

### Connexion par mot de passe + code e-mail (U09)

```
Formulaire login ──► mot de passe vérifié (password_verify) ──► compte actif ? (U04)
        │                                                              │
        │ 5 échecs = blocage 60 s                                      ▼
        │                                      code à 6 chiffres créé (random_int)
        │                                      haché (password_hash) dans user_two_factor_challenges
        │                                      envoyé par e-mail (ou écrit dans mail.log en local)
        ▼                                                              │
   page two_factor ◄──────────────────────────────────────────────────┘
        │  code saisi
        ▼
   vérifié en base : bon jeton de session ? non expiré (5 min) ? non utilisé ? non bloqué ?
        ├── faux : essai compté ; au 5e, code annulé + blocage 60 s
        └── juste : code marqué « utilisé », session_regenerate_id(true), session ouverte
```

Points à souligner :
- **Aucune session n'est ouverte avant le code.** La session ne contient qu'un jeton aléatoire, jamais le code.
- Le code est **haché** en base, comme un mot de passe.
- Se reconnecter ne remet pas le compteur d'essais à zéro, et un blocage en cours empêche d'obtenir un nouveau code.
- En **production**, aucun code ni lien n'est jamais écrit dans un fichier journal (`mailLogAllowed()`).

### Connexion par Passkey (U07)

1. Le serveur génère un **challenge aléatoire** à usage unique (`passkey_login_options`).
2. Le navigateur demande à l'appareil (empreinte, Windows Hello, téléphone) de **signer** ce challenge avec la clé privée, qui ne quitte jamais l'appareil.
3. Le serveur vérifie avec `web-auth/webauthn-lib` : origine du site, RP ID, signature avec la clé publique enregistrée, compteur, vérification de l'utilisateur.
4. Si le compte est actif, la session est ouverte par la **même méthode** que la connexion par mot de passe : `AuthController::establishLoginSessionById()`.

La Passkey remplace à la fois le mot de passe **et** le code e-mail : elle prouve déjà deux facteurs (l'appareil + l'empreinte ou le code PIN).

### Rôles et permissions (U03, U08)

- 3 rôles fixes (citoyen, agent, admin), une table `permissions` et une table d'association `role_permission` (N,N).
- L'administrateur coche les permissions de chaque rôle dans une **matrice** ; l'effet est immédiat, car les permissions sont relues à chaque requête.
- Chaque action vérifie la permission **côté serveur** (`requirePermission()`), même si le bouton est caché (réponse à la question de réflexion du workshop, Partie 6).

### Le dernier administrateur (U06)

Toute suppression, désactivation ou rétrogradation d'un administrateur se fait dans une **transaction** qui verrouille les comptes administrateurs (`SELECT … FOR UPDATE`) : deux administrateurs ne peuvent pas se désactiver mutuellement au même instant.

---

## 3. Module 4 — Documents administratifs

### Cycle de vie d'une demande

```
                     ┌───────────── Annulée (par le citoyen)
                     │                    ▲
  Citoyen crée ──► En attente ──► En cours ──► Acceptée ──► Terminée
                     │    │          │  ▲         ▲
                     │    │          ▼  │         │
                     │    └──► Complément requis ─┘  (motif obligatoire)
                     │                    │
                     └──────────► Rejetée ◄┘          (motif obligatoire)
```

- Toutes les transitions autorisées sont écrites **une seule fois**, dans la constante `DocumentController::TRANSITIONS`. Le contrôleur s'en sert pour **refuser** une transition interdite, et la vue pour **afficher** les bons boutons.
- Rejetée, Annulée et Terminée sont des états **définitifs**.
- Le citoyen peut **modifier** sa demande uniquement « En attente », et l'**annuler** « En attente » ou « Complément requis ».

### Qui fait quoi

| | Citoyen | Agent | Administrateur |
|---|---|---|---|
| Voir le catalogue | ✅ | ✅ | ✅ |
| Créer / modifier / annuler **ses** demandes | ✅ | — | — |
| Voir toutes les demandes | — | ✅ | ✅ |
| Traiter une demande | — | ✅ non attribuée ou attribuée à lui, **jamais la sienne** | ✅ toutes |
| Gérer les types de documents | — | — (sauf si l'admin le permet) | ✅ |

### Règles de sécurité importantes

- **Un citoyen ne voit que ses demandes** : chaque requête SQL de l'espace citoyen contient `WHERE user_id = :owner_id`, avec l'identifiant de la **session**. Changer l'`id` dans l'URL donne une page 404.
- **Attribution automatique** : le premier agent qui traite devient responsable (`agent_id = COALESCE(agent_id, :agent)`). Un autre agent reçoit un 403.
- **Traitement simultané** : la mise à jour contient `WHERE status = :statut_lu`. Si quelqu'un a agi entre-temps, rien n'est modifié et un message invite à recharger.
- **Historique conservé** : les clés étrangères `RESTRICT` empêchent de supprimer un type déjà utilisé ou un citoyen qui a des demandes (on propose de **désactiver** à la place).

### Le « complément requis »

Les ateliers ne décrivent pas de procédure de dépôt de pièces. **Aucun parcours n'a été inventé** : l'agent écrit les pièces attendues (motif obligatoire) ; le citoyen voit ce motif et une consigne, puis transmet les pièces à la municipalité ; l'agent clique ensuite sur « Reprendre le traitement ». Le citoyen peut aussi annuler. L'ajout d'un dépôt de fichiers en ligne serait une évolution à valider avec l'encadrant.

---

## 4. Scénario de démonstration (≈ 10 minutes)

Préparation : base de test importée (README, section 4, avec `demo_documents.sql`), `mail.log` ouvert dans un éditeur.

1. **Inscription** d'un citoyen → vérifier dans phpMyAdmin que le mot de passe commence par `$2y$` et que le rôle est « citoyen ».
2. **Connexion** du citoyen → page de code → lire le code dans `mail.log` → saisir un **faux** code (« Il vous reste 4 essais ») puis le bon.
3. **Profil** → enregistrer une **Passkey** → se déconnecter → se reconnecter avec la Passkey (sans mot de passe ni code).
4. **Documents** → catalogue → « Certificat de résidence » → créer une demande → frise « Demande reçue ».
5. Nouvel onglet en navigation privée, **agent** → « Demandes de documents » → filtre « À traiter » → « Demander un complément » **sans motif** (refusé), puis avec un motif.
6. Retour au **citoyen** → la demande affiche le motif et la consigne ; le bouton « Modifier » a disparu.
7. **Agent** → « Reprendre le traitement » → « Accepter » → « Marquer comme terminée » → plus aucune action possible.
8. **Sécurité en direct** : copier l'URL d'une demande du citoyen et l'ouvrir avec un autre citoyen → **404** ; ouvrir `index.php?action=admin_document_types` avec l'agent → **403**.
9. **Admin** → « Rôles & permissions » → donner « Gérer les types de documents » à l'agent → l'agent y accède immédiatement (U08) → retirer la permission.
10. **Admin** → tenter de supprimer un type utilisé → refus ; tenter de supprimer le citoyen → message « possède des demandes, désactivez-le ».

---

## 5. Questions probables et réponses

| Question | Réponse |
|---|---|
| Pourquoi le SQL est-il dans les contrôleurs ? | C'est la règle du Workshop : le modèle ne contient que les données, le contrôleur toute la logique. |
| Pourquoi stocker le code 2FA en base et pas en session ? | Le compteur d'essais et le blocage survivent à un changement de session : on ne peut pas contourner la limite en supprimant son cookie. |
| Pourquoi la Passkey n'a-t-elle pas besoin du code e-mail ? | Elle combine déjà deux facteurs (l'appareil + l'empreinte ou le PIN, « user verification required »). |
| Pourquoi `htmlspecialchars` alors que la saisie est validée ? | Deux barrières : validation en entrée **et** échappement en sortie (Workshop 7.3). |
| Que se passe-t-il si un agent devient citoyen ? | Ses permissions sont relues à chaque requête : il perd immédiatement l'accès au Back Office. |
