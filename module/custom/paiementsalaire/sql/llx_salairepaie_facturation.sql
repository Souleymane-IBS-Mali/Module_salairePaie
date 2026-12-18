-- MySQL / MariaDB. Remplacer llx_ si MAIN_DB_PREFIX utilise un autre préfixe.
-- Exécuter une seule fois avant d'ouvrir facturation.php.
CREATE TABLE IF NOT EXISTS llx_salairepaie_facturation (
    rowid INTEGER NOT NULL AUTO_INCREMENT,
    entity INTEGER NOT NULL,
    fk_societe INTEGER NOT NULL,
    fk_type_contrat INTEGER NOT NULL,
    numero_version INTEGER NOT NULL,
    date_effet DATE NOT NULL,
    fk_user_creat INTEGER NOT NULL,
    date_creation DATETIME NOT NULL,
    configure TINYINT NOT NULL DEFAULT 0,
    precarite_cout TINYINT NOT NULL DEFAULT 0,
    conge_cout TINYINT NOT NULL DEFAULT 0,
    treizieme_cout TINYINT NOT NULL DEFAULT 0,
    precarite_base TINYINT NOT NULL DEFAULT 0,
    conge_base TINYINT NOT NULL DEFAULT 0,
    treizieme_base TINYINT NOT NULL DEFAULT 0,
    precarite_taux DECIMAL(9,4) NULL,
    conge_taux DECIMAL(9,4) NULL,
    treizieme_taux DECIMAL(9,4) NULL,
    honoraires_taux DECIMAL(9,4) NULL,
    tva_taux DECIMAL(9,4) NULL,
    PRIMARY KEY (rowid),
    UNIQUE KEY uk_facturation_version (entity, fk_societe, numero_version, fk_type_contrat),
    KEY idx_facturation_periode (entity, fk_societe, date_effet, numero_version),
    KEY idx_facturation_contrat (fk_type_contrat)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
