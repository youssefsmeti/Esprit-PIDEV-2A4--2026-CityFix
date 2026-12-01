-- =====================================================================
--  CITYFIX — Migration additive Module 4 (D1) : permissions du module Documents
--
--  À exécuter MANUELLEMENT, APRÈS une sauvegarde de la base, et APRÈS
--  database/module_documents.sql. Cette migration :
--    - ne supprime rien et ne modifie aucune ligne existante ;
--    - peut être relancée sans risque (INSERT IGNORE : aucun doublon).
--
--  Permissions ajoutées (modifiables ensuite dans Back Office › Rôles & permissions) :
--    documents.types.manage     : gérer les types de documents      -> administrateur
--    documents.requests.process : consulter et traiter les demandes -> agent + administrateur
--  L'administrateur possède de toute façon toutes les permissions (verrouillé).
-- =====================================================================

SET NAMES utf8mb4;

INSERT IGNORE INTO permissions (cle, libelle, reserve_admin) VALUES
    ('documents.types.manage',     'Gérer les types de documents',          0),
    ('documents.requests.process', 'Consulter et traiter les demandes',     0);

-- Agent municipal : traitement des demandes (et accès au Back Office, déjà accordé par défaut)
INSERT IGNORE INTO role_permission (role_id, permission_id)
SELECT r.id, p.id
  FROM roles r JOIN permissions p ON p.cle = 'documents.requests.process'
 WHERE r.nom = 'agent';

-- Administrateur : les deux permissions (cohérence de la matrice affichée)
INSERT IGNORE INTO role_permission (role_id, permission_id)
SELECT r.id, p.id
  FROM roles r JOIN permissions p ON p.cle IN ('documents.types.manage', 'documents.requests.process')
 WHERE r.nom = 'admin';
