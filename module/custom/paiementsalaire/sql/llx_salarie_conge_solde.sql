-- ========================================================================
-- Copyright (C) 2012-2017      Noé Cendrier  <noe.cendrier@altairis.fr>
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 2 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program. If not, see <http://www.gnu.org/licenses/>.
--
-- ========================================================================

CREATE TABLE IF NOT EXISTS llx_salarie_conge_solde (
    rowid INTEGER AUTO_INCREMENT PRIMARY KEY,
    fk_salarie INTEGER NOT NULL,
    solde_jours DECIMAL(10,2) NOT NULL DEFAULT 0,
    source_reference VARCHAR(20) NULL,
    date_reference DATE NULL,
    mois_calcules INTEGER NOT NULL DEFAULT 0,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tms TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_creat INTEGER NULL,
    fk_user_modif INTEGER NULL,
    entity INTEGER NOT NULL DEFAULT 1,
    UNIQUE KEY uk_salarie_conge_solde (fk_salarie, entity),
    KEY idx_salarie_conge_solde_fk_salarie (fk_salarie)
) ENGINE=InnoDB;