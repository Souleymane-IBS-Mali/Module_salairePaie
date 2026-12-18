<?php
/** Paramétrage de la facturation par société, contrat et mois d'effet. */

function paieFacturationH($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function paieFacturationPeutLire($user)
{
    return empty($user->socid) && (!empty($user->admin)
        || !empty($user->rights->paiementsalaire->societe->read));
}

function paieFacturationPeutEcrire($user)
{
    return paieFacturationPeutLire($user) && (!empty($user->admin)
        || !empty($user->rights->paiementsalaire->societe->write));
}

function paieFacturationRequete($db, $sql)
{
    $res = $db->query($sql);
    if ($res === false) {
        if (function_exists('dol_syslog')) {
            dol_syslog('Facturation paie : '.$db->lasterror(), LOG_ERR);
        }
        throw new RuntimeException('Impossible de lire ou enregistrer les paramètres. Vérifiez la table salairepaie_facturation et les journaux du serveur.');
    }
    return $res;
}

function paieFacturationLignes($db, $sql)
{
    $res = paieFacturationRequete($db, $sql);
    $rows = array();
    while ($row = $db->fetch_object($res)) {
        $rows[] = $row;
    }
    $db->free($res);
    return $rows;
}

function paieFacturationSociete($db, $entity, $idSociete)
{
    if ((int) $entity <= 0 || (int) $idSociete <= 0) {
        throw new InvalidArgumentException('Sélectionnez une société valide.');
    }
    $rows = paieFacturationLignes($db, 'SELECT * FROM '.MAIN_DB_PREFIX.'societe WHERE rowid='.(int) $idSociete.' AND entity='.(int) $entity);
    if (count($rows) !== 1) {
        throw new RuntimeException('Société introuvable dans l’entité courante ou accès non autorisé.');
    }
    return $rows[0];
}

/** Sociétés de paie accessibles : même périmètre que la liste fournie. */
function paieFacturationSocietesAccessibles($db, $user, $entity, $idSociete = 0)
{
    if (!paieFacturationPeutLire($user) || (int) $entity <= 0) {
        throw new RuntimeException('Accès non autorisé aux sociétés.');
    }
    $sql = 'SELECT sc.rowid, sc.nom, sc.name_alias, sce.conv FROM '.MAIN_DB_PREFIX.'societe AS sc'
        .' INNER JOIN '.MAIN_DB_PREFIX.'societe_extrafields AS sce ON sce.fk_object=sc.rowid'
        .' WHERE sce.grp=1 AND sc.entity='.(int) $entity;
    if ((int) $idSociete > 0) {
        $sql .= ' AND sc.rowid='.(int) $idSociete;
    }
    if (empty($user->admin)) {
        $sql .= ' AND EXISTS (SELECT 1 FROM '.MAIN_DB_PREFIX.'societe_commerciaux AS sca'
            .' WHERE sca.fk_soc=sc.rowid AND sca.fk_user='.(int) $user->id.')';
    }
    $sql .= ' ORDER BY sc.nom, sc.rowid';
    return paieFacturationLignes($db, $sql);
}

function paieFacturationVerifierSociete($db, $user, $entity, $idSociete)
{
    if ((int) $idSociete <= 0) {
        throw new InvalidArgumentException('Sélectionnez une société valide.');
    }
    $rows = paieFacturationSocietesAccessibles($db, $user, $entity, $idSociete);
    if (count($rows) !== 1) {
        throw new RuntimeException('Société introuvable ou non autorisée dans cette entité.');
    }
    return $rows[0];
}

function paieFacturationTypes($db)
{
    // Ces deux colonnes sont celles utilisées dans la page contrat.php du module.
    return paieFacturationLignes($db, 'SELECT rowid, libelle FROM '.MAIN_DB_PREFIX.'type_contrat ORDER BY libelle, rowid');
}

function paieFacturationVersions($db, $entity, $idSociete)
{
    return paieFacturationLignes($db, 'SELECT numero_version, date_effet, MAX(date_creation) AS date_creation, MAX(fk_user_creat) AS fk_user_creat'
        .' FROM '.MAIN_DB_PREFIX.'salairepaie_facturation WHERE entity='.(int) $entity.' AND fk_societe='.(int) $idSociete
        .' GROUP BY numero_version, date_effet ORDER BY date_effet DESC, numero_version DESC');
}

function paieFacturationDerniereVersion($versions)
{
    $version = 0;
    foreach ($versions as $v) {
        $version = max($version, (int) $v->numero_version);
    }
    return $version;
}

function paieFacturationVersionAu($versions, $dateReference)
{
    // Les versions sont classées par mois d'effet, puis par révision décroissante.
    foreach ($versions as $v) {
        if (substr($v->date_effet, 0, 10) <= $dateReference) {
            return (int) $v->numero_version;
        }
    }
    return 0;
}

function paieFacturationChargerVersion($db, $entity, $idSociete, $version)
{
    if ((int) $version <= 0) {
        return array();
    }
    $rows = paieFacturationLignes($db, 'SELECT * FROM '.MAIN_DB_PREFIX.'salairepaie_facturation WHERE entity='.(int) $entity
        .' AND fk_societe='.(int) $idSociete.' AND numero_version='.(int) $version.' ORDER BY fk_type_contrat');
    $rules = array();
    foreach ($rows as $row) {
        $rules[(int) $row->fk_type_contrat] = (array) $row;
    }
    return $rules;
}

/** Point de lecture pour le raccordement ultérieur de l'export. */
function paieFacturationChargerAu($db, $entity, $idSociete, $dateReference, $versionFigee = 0)
{
    if (!is_string($dateReference) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dateReference)
        || !checkdate((int) substr($dateReference, 5, 2), (int) substr($dateReference, 8, 2), (int) substr($dateReference, 0, 4))) {
        throw new InvalidArgumentException('Date de référence invalide.');
    }
    paieFacturationSociete($db, $entity, $idSociete);
    $version = (int) $versionFigee;
    if ($version <= 0) {
        $version = paieFacturationVersionAu(paieFacturationVersions($db, $entity, $idSociete), $dateReference);
    }
    $rules = paieFacturationChargerVersion($db, $entity, $idSociete, $version);
    if (!$rules) {
        throw new RuntimeException('Aucune configuration de facturation pour cette société et cette période.');
    }
    $first = reset($rules);
    if (substr($first['date_effet'], 0, 10) > $dateReference) {
        throw new RuntimeException('La configuration sélectionnée prend effet après la période demandée.');
    }
    return array('numero_version' => $version, 'date_effet' => $first['date_effet'], 'contrats' => $rules);
}

function paieFacturationModele($idType)
{
    // Correspondance confirmée par l'utilisateur pour sa table type_contrat.
    if ((int) $idType === 1) { return 'CDD'; }
    if ((int) $idType === 2) { return 'CDI'; }
    return '';
}

function paieFacturationDefaut($idType)
{
    $type = paieFacturationModele($idType);
    $active = $type === 'CDD' ? 1 : 0;
    return array(
        'configure' => $type !== '' ? 1 : 0,
        'precarite_taux' => '2.5000', 'conge_taux' => '8.3300', 'treizieme_taux' => '8.3300',
        'honoraires_taux' => null, 'tva_taux' => '18.0000',
        'precarite_cout' => $active, 'conge_cout' => $active, 'treizieme_cout' => $active,
        'precarite_base' => $active, 'conge_base' => $active, 'treizieme_base' => $active,
    );
}

function paieFacturationTaux($raw, $libelle)
{
    if (is_array($raw) || is_object($raw)) {
        throw new InvalidArgumentException($libelle.' : valeur invalide.');
    }
    $value = trim((string) $raw);
    if ($value === '') {
        return null;
    }
    if (!preg_match('/^\d{1,3}(?:[.,]\d{1,4})?\s*%?$/uD', $value)) {
        throw new InvalidArgumentException($libelle.' : saisir un pourcentage entre 0 et 100, avec au plus quatre décimales.');
    }
    $number = (float) str_replace(',', '.', rtrim(trim($value), '% '));
    if ($number < 0 || $number > 100) {
        throw new InvalidArgumentException($libelle.' : le taux doit être compris entre 0 et 100 %.');
    }
    return sprintf('%.4F', $number);
}

function paieFacturationDateEffet($periode)
{
    if (!is_string($periode) || !preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/D', $periode, $matches)
        || (int) $matches[1] < 1900 || (int) $matches[1] > 9999) {
        throw new InvalidArgumentException('Le mois de prise d’effet est obligatoire et doit être valide.');
    }
    return $periode.'-01';
}

function paieFacturationChampsTaux()
{
    return array('precarite_taux', 'conge_taux', 'treizieme_taux', 'honoraires_taux', 'tva_taux');
}

function paieFacturationChampsChoix()
{
    return array('configure', 'precarite_cout', 'conge_cout', 'treizieme_cout', 'precarite_base', 'conge_base', 'treizieme_base');
}

/** Lecture des tableaux de formulaire par GETPOST, puis validation stricte. */
function paieFacturationSaisie($types, $post)
{
    $rules = array();
    foreach ($types as $type) {
        $id = (int) $type->rowid;
        $rule = array();
        foreach (paieFacturationChampsChoix() as $key) {
            $raw = isset($post[$key][$id]) ? $post[$key][$id] : '0';
            if (!is_scalar($raw) || !in_array((string) $raw, array('0', '1'), true)) {
                throw new InvalidArgumentException($type->libelle.' : choix invalide.');
            }
            $rule[$key] = (int) $raw;
        }
        foreach (paieFacturationChampsTaux() as $key) {
            $rule[$key] = paieFacturationTaux(isset($post[$key][$id]) ? $post[$key][$id] : '', $type->libelle.' / '.$key);
        }
        if ($rule['configure']) {
            foreach (array('honoraires_taux', 'tva_taux') as $key) {
                if ($rule[$key] === null) {
                    throw new InvalidArgumentException($type->libelle.' : renseignez les taux d’honoraires et de TVA (0 est une valeur valable).');
                }
            }
            foreach (array('precarite', 'conge', 'treizieme') as $key) {
                if (($rule[$key.'_cout'] || $rule[$key.'_base']) && $rule[$key.'_taux'] === null) {
                    throw new InvalidArgumentException($type->libelle.' : renseignez le taux de chaque provision sélectionnée.');
                }
            }
        }
        $rules[$id] = $rule;
    }
    if (!$rules) {
        throw new InvalidArgumentException('Aucun type de contrat n’est défini dans le module.');
    }
    return $rules;
}

/** Nouvelle version complète et atomique ; les anciennes lignes ne sont jamais écrasées. */
function paieFacturationEnregistrer($db, $user, $entity, $idSociete, $dateEffet, $expectedVersion, $rules, $types)
{
    if (!paieFacturationPeutEcrire($user)) {
        throw new RuntimeException('Vous ne disposez pas du droit de modification des sociétés du module de paie.');
    }
    if ($dateEffet !== paieFacturationDateEffet(substr((string) $dateEffet, 0, 7))) {
        throw new InvalidArgumentException('La prise d’effet doit correspondre au premier jour du mois.');
    }
    // Revalider côté serveur, même si l'appelant n'est pas le formulaire de cette page.
    $post = array();
    foreach ($rules as $id => $rule) {
        foreach (array_merge(paieFacturationChampsChoix(), paieFacturationChampsTaux()) as $key) {
            $post[$key][$id] = isset($rule[$key]) ? $rule[$key] : '';
        }
    }
    $rules = paieFacturationSaisie($types, $post);
    $begin = $db->begin();
    if ($begin === false || $begin < 0) {
        throw new RuntimeException('Impossible de démarrer la transaction.');
    }
    try {
        // Le verrou sérialise les sauvegardes d'une même société sans toucher à son contenu.
        $res = paieFacturationRequete($db, 'SELECT rowid, nom FROM '.MAIN_DB_PREFIX.'societe WHERE rowid='.(int) $idSociete
            .' AND entity='.(int) $entity.' FOR UPDATE');
        $societe = $db->fetch_object($res);
        $db->free($res);
        if (!$societe) {
            throw new RuntimeException('Société introuvable dans l’entité courante.');
        }
        // Recontrôler aussi l'affectation commerciale lors de chaque écriture.
        paieFacturationVerifierSociete($db, $user, $entity, $idSociete);
        $versions = paieFacturationVersions($db, $entity, $idSociete);
        $latest = paieFacturationDerniereVersion($versions);
        if ($latest !== (int) $expectedVersion) {
            throw new RuntimeException('Les paramètres ont changé depuis l’ouverture de cette page. Rechargez la page avant d’enregistrer.');
        }
        $version = $latest + 1;
        $fields = array_merge(array('entity', 'fk_societe', 'fk_type_contrat', 'numero_version', 'date_effet', 'fk_user_creat', 'date_creation'),
            paieFacturationChampsChoix(), paieFacturationChampsTaux());
        $dateCreation = $db->idate(function_exists('dol_now') ? dol_now() : time());
        foreach ($rules as $id => $rule) {
            $values = array((int) $entity, (int) $idSociete, (int) $id, $version,
                "'".$db->escape($dateEffet)."'", (int) $user->id, "'".$db->escape($dateCreation)."'");
            foreach (paieFacturationChampsChoix() as $key) {
                $values[] = (int) $rule[$key];
            }
            foreach (paieFacturationChampsTaux() as $key) {
                $values[] = $rule[$key] === null ? 'NULL' : $rule[$key];
            }
            paieFacturationRequete($db, 'INSERT INTO '.MAIN_DB_PREFIX.'salairepaie_facturation ('.implode(', ', $fields).') VALUES ('.implode(', ', $values).')');
        }
        $action = 'Configuration de la facturation de la société '.$societe->nom.', version '.$version
            .', effet '.$dateEffet.', '.count($rules).' types de contrat';
        $log = 'INSERT INTO '.MAIN_DB_PREFIX.'log (fk_user, nom, prenom, quand, action_effectue, object_concerne) VALUES ('
            .(int) $user->id.", '".$db->escape(isset($user->lastname) ? $user->lastname : '')."', '"
            .$db->escape(isset($user->firstname) ? $user->firstname : '')."', '".$db->escape($dateCreation)."', '"
            .$db->escape($action)."', 'Facturation société')";
        paieFacturationRequete($db, $log);
        $commit = $db->commit();
        if ($commit === false || $commit < 0) {
            throw new RuntimeException('Impossible de valider l’enregistrement.');
        }
        return $version;
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

function paieFacturationFormatTaux($value)
{
    if ($value === null || $value === '') {
        return '';
    }
    return rtrim(rtrim(number_format((float) $value, 4, ',', ''), '0'), ',');
}
