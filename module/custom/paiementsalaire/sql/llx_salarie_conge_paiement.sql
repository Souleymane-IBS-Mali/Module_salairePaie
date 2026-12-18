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


CREATE TABLE IF NOT EXISTS llx_salarie_conge_paiement (
    rowid INTEGER AUTO_INCREMENT PRIMARY KEY,
    fk_salarie INTEGER NOT NULL,
    ancien_solde DECIMAL(10,2) NOT NULL,
    jours_payes DECIMAL(10,2) NOT NULL,
    nouveau_solde DECIMAL(10,2) NOT NULL,
    date_paiement DATETIME NOT NULL,
    fk_user INTEGER NOT NULL,
    entity INTEGER NOT NULL DEFAULT 1,
    KEY idx_conge_paiement_salarie (fk_salarie),
    KEY idx_conge_paiement_date (date_paiement),
    KEY idx_conge_paiement_user (fk_user)
) ENGINE=InnoDB;