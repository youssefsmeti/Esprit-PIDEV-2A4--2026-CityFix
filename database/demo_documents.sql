-- =====================================================================
--  CITYFIX — Données de démonstration du module Documents (FACULTATIF)
--
--  À importer APRÈS module_documents.sql, uniquement sur une base de test.
--  N'ajoute que des types absents (contrôle par le nom) : aucun doublon,
--  aucune suppression, aucune modification des types existants.
-- =====================================================================

SET NAMES utf8mb4;

INSERT INTO document_types (name, description, required_documents, processing_delay, is_active)
SELECT * FROM (SELECT 'Extrait d''acte de naissance' AS name,
                      'Copie officielle de l''acte de naissance délivrée par l''état civil.' AS description,
                      'Carte d''identité nationale\nLivret de famille (si disponible)' AS required_documents,
                      2 AS processing_delay, 1 AS is_active) AS t
 WHERE NOT EXISTS (SELECT 1 FROM document_types WHERE name = 'Extrait d''acte de naissance');

INSERT INTO document_types (name, description, required_documents, processing_delay, is_active)
SELECT * FROM (SELECT 'Certificat de résidence' AS name,
                      'Atteste que le demandeur réside sur le territoire de la commune.' AS description,
                      'Carte d''identité nationale\nFacture récente (eau ou électricité)\nContrat de location ou titre de propriété' AS required_documents,
                      3 AS processing_delay, 1 AS is_active) AS t
 WHERE NOT EXISTS (SELECT 1 FROM document_types WHERE name = 'Certificat de résidence');

INSERT INTO document_types (name, description, required_documents, processing_delay, is_active)
SELECT * FROM (SELECT 'Légalisation de signature' AS name,
                      'Authentification de la signature apposée sur un document.' AS description,
                      'Carte d''identité nationale\nDocument original à signer devant l''agent' AS required_documents,
                      0 AS processing_delay, 1 AS is_active) AS t
 WHERE NOT EXISTS (SELECT 1 FROM document_types WHERE name = 'Légalisation de signature');
