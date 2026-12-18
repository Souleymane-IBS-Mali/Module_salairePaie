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

CREATE TABLE llx_bulletin_regularisation_its
(
    rowid                           integer AUTO_INCREMENT PRIMARY KEY,
    fk_societe                      integer,
    fk_salarie                      integer,
    annee                           integer,
    mois                            integer,
    somme_brut_annuel               VARCHAR(20),
    prime_indemnite_non_imposable   VARCHAR(15),
    somme_retraite                  VARCHAR(15),
    avantage_nature                 VARCHAR(15),
    somme_brut_imposable_annuel     VARCHAR(20),
    taux_its_annuel                 VARCHAR(5),
    its_annuel                      VARCHAR(20),
    somme_its_mois                  VARCHAR(20),
    nb_mois                         integer,
    difference                      VARCHAR(15),
    date_creation                   timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)ENGINE=innodb;  