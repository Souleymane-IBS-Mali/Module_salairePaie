<?php
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/custom/paiementsalaire/lib/paiementsalaire.lib.php';

/** Journal métier du module : même table et mêmes colonnes que contrat.php. */
function paieAuditJournaliser($action, $resultat, $contexte = array())
{
    global $db, $user, $conf;
    $actions = array(
        'apercu_excel' => 'Visualisation de l’audit de paie',
        'export_excel' => 'Export Excel de l’audit de paie'
    );
    $objets = array(
        'apercu_excel' => 'Visualisation audit paie',
        'export_excel' => 'Export audit paie'
    );
    // Seuls un aperçu ou un export générés avec succès alimentent le log métier.
    if (!isset($actions[$action]) || $resultat !== 'genere') {
        return false;
    }
    // Une erreur du journal ne doit ni masquer l’erreur initiale ni corrompre un export.
    try {
        $idSociete = (int) GETPOST('id_societe', 'int');
        $idConvention = (int) GETPOST('id_convention', 'int');
        $nomSociete = '#'.$idSociete;
        if ($idSociete > 0) {
            $resSociete = $db->query('SELECT nom FROM '.MAIN_DB_PREFIX.'societe WHERE rowid='.$idSociete.' AND entity='.(int) $conf->entity);
            if ($resSociete) {
                $societe = $db->fetch_object($resSociete);
                if ($societe) {
                    $nomSociete = $societe->nom.' (#'.$idSociete.')';
                }
            }
        }
        $actionEffectuee = $actions[$action].' — généré — société '.$nomSociete;
        $actionEffectuee .= ' ; entité '.(int) $conf->entity.' ; convention '.$idConvention;
        if (isset($contexte['periode_1'], $contexte['periode_2'])) {
            $actionEffectuee .= ' ; mois audités : '.$contexte['periode_1'].' / '.$contexte['periode_2'];
        }
        if (isset($contexte['nombre_salaries'])) {
            $actionEffectuee .= ' ; salariés : '.(int) $contexte['nombre_salaries'];
        }
        if (isset($contexte['duree_ms'])) {
            $actionEffectuee .= ' ; durée : '.(int) $contexte['duree_ms'].' ms';
        }
        if (isset($contexte['motif'])) {
            $actionEffectuee .= ' ; motif : '.$contexte['motif'];
        }
        // Identité de l’utilisateur connecté, comme dans contrat.php.
        $nom = isset($user->lastname) ? $user->lastname : '';
        $prenom = isset($user->firstname) ? $user->firstname : '';
        $sqlLog = 'INSERT INTO '.MAIN_DB_PREFIX.'log (fk_user, nom, prenom, quand, action_effectue, object_concerne)';
        $sqlLog .= " VALUES(".(int) $user->id.", '".$db->escape($nom)."', '".$db->escape($prenom)."', now(), '".$db->escape($actionEffectuee)."', '".$db->escape($objets[$action])."')";
        if ($db->query($sqlLog)) {
            return true;
        }
    } catch (Throwable $e) {
        // Ne pas envoyer de détails SQL ou de données personnelles dans le fichier téléchargé.
    }
    if (function_exists('dol_syslog')) {
        dol_syslog('PAIE_AUDIT : enregistrement impossible dans '.MAIN_DB_PREFIX.'log (action '.$action.').', LOG_ERR);
    } else {
        error_log('PAIE_AUDIT : enregistrement impossible dans la table log.');
    }
    return false;
}

// ===== DÉBUT FONCTIONS AUDIT EXCEL =====
/** Données de paie en lecture seule ; actions enregistrées dans la table log. */

function paieAuditPeriodePrecedente($mois, $annee)
{
    $mois = (int) $mois;
    $annee = (int) $annee;
    if ($mois < 1 || $mois > 12 || $annee < 1900 || $annee > 9999) {
        throw new InvalidArgumentException('Choisissez un mois civil de 1 à 12 et une année valide.');
    }
    return $mois === 1 ? array(12, $annee - 1) : array($mois - 1, $annee);
}

function paieAuditNombre($value)
{
    if ($value === null || trim((string) $value) === '') {
        return null;
    }
    if (!is_numeric($value)) {
        throw new RuntimeException('Montant non numérique dans un bulletin : '.(string) $value);
    }
    return round((float) $value, 2);
}

function paieAuditFormat($value)
{
    return $value === null ? 'Non disponible' : number_format((float) $value, 2, ',', ' ');
}

function paieAuditDifferent($a, $b, $numeric)
{
    if ($numeric) {
        return paieAuditNombre($a) !== paieAuditNombre($b);
    }
    return trim((string) $a) !== trim((string) $b);
}

/** Colonnes réellement écrites par le générateur fourni. Pas de filtre affiche_bulletin. */
function paieAuditTablesDetails()
{
    return array(
        'prime' => array('table' => 'bulletin_prime', 'id' => 'fk_prime', 'label' => 'Prime', 'fields' => array('montant', 'pourcentage')),
        'exceptionnelle' => array('table' => 'bulletin_prime_exceptionnelle', 'id' => 'fk_prime', 'label' => 'Prime exceptionnelle', 'fields' => array('montant', 'pourcentage')),
        'indemnite' => array('table' => 'bulletin_indemnite', 'id' => 'fk_indemnite', 'label' => 'Indemnité', 'fields' => array('montant', 'pourcentage')),
        'anciennete' => array('table' => 'bulletin_anciennete', 'id' => 'fk_prime', 'label' => 'Ancienneté', 'fields' => array('anciennete', 'taux')),
        'hs' => array('table' => 'bulletin_heure_sup', 'id' => 'fk_heur_sup', 'label' => 'Heures supplémentaires', 'fields' => array('base', 'taux', 'nombre_heure_sup', 'montant')),
        'avance' => array('table' => 'bulletin_avance', 'id' => 'fk_avance', 'label' => 'Avance / acompte', 'fields' => array('montant')),
        'cotisation' => array('table' => 'bulletin_cotisation', 'id' => 'fk_cotisation', 'label' => 'Cotisation', 'fields' => array('taux_employe', 'taux_employeur', 'montant_employe', 'montant_employeur')),
        'its' => array('table' => 'bulletin_taxe', 'id' => 'fk_taxe', 'label' => 'Impôt', 'fields' => array('taux', 'montant')),
        'taxe2' => array('table' => 'bulletin_taxe2', 'id' => 'fk_taxe', 'label' => 'Taxe complémentaire', 'fields' => array('taux_employe', 'taux_employeur', 'montant_employe', 'montant_employeur'))
    );
}

/** Requêtes SELECT uniquement. Une erreur interrompt l'audit, jamais assimilée à zéro. */
function paieAuditRequete($db, $sql)
{
    $res = $db->query($sql);
    if (!$res) {
        $error = method_exists($db, 'lasterror') ? $db->lasterror() : $db->error();
        if (function_exists('dol_syslog')) {
            dol_syslog('Audit paie : '.$error, LOG_ERR);
        }
        throw new RuntimeException('Lecture de l’audit impossible. Vérifiez les tables et les journaux Dolibarr.');
    }
    $rows = array();
    while ($obj = $db->fetch_object($res)) {
        $rows[] = (array) $obj;
    }
    return $rows;
}

function paieAuditSomme($details, $field, $idField = '', $idValue = null)
{
    $total = 0.0;
    foreach ($details as $row) {
        if ($idField !== '' && (string) $row[$idField] !== (string) $idValue) {
            continue;
        }
        $n = paieAuditNombre(isset($row[$field]) ? $row[$field] : null);
        if ($n === null) {
            return null;
        }
        $total += $n;
    }
    return round($total, 2);
}

/** Modèle financier explicite : les avances sont enregistrées à part dans la source. */
function paieAuditMesures($b, $d)
{
    $net = paieAuditNombre($b['net_payer']);
    $brut = paieAuditNombre($b['salaire_brut']);
    $avance = paieAuditSomme($d['avance'], 'montant');
    $patronales = paieAuditSomme($d['cotisation'], 'montant_employeur');
    // Même périmètre que l’export fourni : CFE (3,5 %) et TL (1 %).
    $taxesCfeTl = array_filter($d['taxe2'], function ($row) {
        $rate = paieAuditNombre(isset($row['taux_employeur']) ? $row['taux_employeur'] : null);
        return $rate === 3.5 || $rate === 1.0;
    });
    $taxesPatronales = paieAuditSomme($taxesCfeTl, 'montant_employeur');
    $itsRows = array_filter($d['its'], function ($r) { return (int) $r['fk_taxe'] === 1; });
    // La source insère toujours une ligne ITS : absence => donnée manquante, pas ITS nul.
    $its = count($itsRows) ? paieAuditSomme($itsRows, 'montant') : null;
    return array(
        'salaire_base' => paieAuditNombre($b['salaire_base']),
        'salaire_brut' => $brut,
        'its' => $its,
        'salaire_net' => $net,
        'net_a_payer' => $net === null || $avance === null ? null : round($net - $avance, 2),
        'cout_total' => $brut === null || $patronales === null || $taxesPatronales === null ? null : round($brut + $patronales + $taxesPatronales, 2)
    );
}

/** Multiensembles : même ID, plusieurs lignes possibles ; ordre et rowid ignorés. */
function paieAuditGroupes($rows, $config)
{
    $groups = array();
    foreach ($rows as $row) {
        $key = (string) $row[$config['id']];
        if (!isset($groups[$key])) {
            $groups[$key] = array('labels' => array(), 'signatures' => array(), 'rows' => array());
        }
        $label = isset($row['libelle']) ? trim((string) $row['libelle']) : '';
        $groups[$key]['labels'][$label] = $label;
        $signature = array($label);
        foreach ($config['fields'] as $field) {
            $signature[] = paieAuditNombre(isset($row[$field]) ? $row[$field] : null);
        }
        $groups[$key]['signatures'][] = json_encode($signature, JSON_UNESCAPED_UNICODE);
        $groups[$key]['rows'][] = $row;
    }
    foreach ($groups as &$group) {
        sort($group['signatures'], SORT_STRING);
        ksort($group['labels'], SORT_STRING);
    }
    unset($group);
    return $groups;
}

function paieAuditResumeGroupe($group, $config)
{
    $parts = array();
    if (count($group['rows']) > 1) {
        $parts[] = count($group['rows']).' lignes';
    }
    $names = array('montant' => 'montant', 'pourcentage' => 'pourcentage', 'taux' => 'taux', 'base' => 'base', 'anciennete' => 'ancienneté', 'nombre_heure_sup' => 'heures', 'taux_employe' => 'taux salarié', 'taux_employeur' => 'taux employeur', 'montant_employe' => 'part salarié', 'montant_employeur' => 'part employeur');
    foreach ($config['fields'] as $field) {
        $values = array();
        foreach ($group['rows'] as $row) {
            $values[] = paieAuditFormat(paieAuditNombre(isset($row[$field]) ? $row[$field] : null));
        }
        sort($values, SORT_STRING);
        $parts[] = $names[$field].' : '.implode(' + ', $values);
    }
    return implode(', ', $parts);
}

/** Un intitulé de quatre mots maximum, sans montants ni phrase explicative. */
function paieAuditLibelleCourt($label)
{
    $words = preg_split('/\s+/u', trim($label), -1, PREG_SPLIT_NO_EMPTY);
    if (!$words) {
        return 'Élément de paie';
    }
    return implode(' ', array_slice($words, 0, 4));
}

function paieAuditComparerDetails($before, $after, $config, &$libellesCourts)
{
    $a = paieAuditGroupes($before, $config);
    $b = paieAuditGroupes($after, $config);
    $keys = array_unique(array_merge(array_keys($a), array_keys($b)));
    sort($keys, SORT_STRING);
    $motifs = array();
    foreach ($keys as $key) {
        $current = isset($b[$key]) ? $b[$key] : $a[$key];
        $label = implode(' / ', array_filter($current['labels'], 'strlen'));
        $name = $config['label'].' « '.($label !== '' ? $label : '#'.$key).' »';
        $countBefore = count($motifs);
        if (!isset($a[$key])) {
            $motifs[] = $name.' : ajout en N ('.paieAuditResumeGroupe($b[$key], $config).').';
        } elseif (!isset($b[$key])) {
            $motifs[] = $name.' : absence en N ; présent en N−1 ('.paieAuditResumeGroupe($a[$key], $config).').';
        } elseif ($a[$key]['signatures'] !== $b[$key]['signatures']) {
            $oldLabels = implode(' / ', array_filter($a[$key]['labels'], 'strlen'));
            $labelChange = $oldLabels !== $label ? ' ; libellé précédent : '.$oldLabels : '';
            $motifs[] = $name.' : '.paieAuditResumeGroupe($a[$key], $config).' → '.paieAuditResumeGroupe($b[$key], $config).$labelChange.'.';
        }
        if (count($motifs) > $countBefore) {
            // Le libellé métier (ex. Prime de transport) est plus parlant que son identifiant.
            $short = $label !== '' ? $label : $config['label'].' #'.$key;
            if ($label !== '' && in_array($config['id'], array('fk_prime', 'fk_indemnite'), true)
                && in_array($config['label'], array('Prime', 'Prime exceptionnelle', 'Indemnité'), true)
                && !preg_match('/^(prime|indemnit[ée])\b/iu', $label)) {
                $short = $config['label'].' '.$label;
            }
            if (in_array($config['label'], array('Ancienneté', 'Heures supplémentaires'), true)) {
                $short = $config['label'];
            }
            if ($config['table'] === 'bulletin_taxe' && (int) $key === 1) {
                $short = 'ITS';
            }
            $libellesCourts[] = paieAuditLibelleCourt($short);
        }
    }
    return $motifs;
}

function paieAuditLibellesMesures()
{
    return array('salaire_base' => 'Salaire de base', 'salaire_brut' => 'Salaire brut', 'its' => 'ITS (Impôt sur les Traitements et Salaires)', 'salaire_net' => 'Salaire net', 'net_a_payer' => 'Net à payer', 'cout_total' => 'Coût total');
}

function paieAuditComparerSalarie($before, $after)
{
    $motifs = array();
    $causes = array();
    $calcules = array();
    $mesuresModifiees = array();
    $missing = false;
    foreach (array('N−1' => $before, 'N' => $after) as $period => $snapshot) {
        if ($snapshot['status'] !== 'ok') {
            $missing = true;
            $motifs[] = $snapshot['status'] === 'duplicate' ? 'Plusieurs bulletins en '.$period.' : comparaison bloquée, contrôler les doublons.' : 'Bulletin absent en '.$period.' ; entrée, sortie ou génération à vérifier.';
        }
    }
    if ($missing) {
        return array('motifs' => $motifs, 'motifs_courts' => array(), 'status' => 'incomplet', 'modifie' => false);
    }
    $fields = array('categorie' => array('Catégorie', false), 'echelon' => array('Échelon', false), 'situation_familiale' => array('Situation matrimoniale', false), 'nombre_enfant' => array('Nombre d’enfants', true), 'nombre_enfant_hand' => array('Nombre d’enfants handicapés', true), 'sursalaire' => array('Sursalaire', true), 'pourcentage' => array('Coefficient de proratisation', true), 'nb_jour_travailler' => array('Jours travaillés', true), 'salaire_brut_cotisable' => array('Base cotisable', true), 'salaire_brut_imposable' => array('Base imposable', true), 'contrat' => array('Contrat', false), 'fonction' => array('Fonction', false));
    foreach ($fields as $key => $info) {
        $a = isset($before['bulletin'][$key]) ? $before['bulletin'][$key] : null;
        $b = isset($after['bulletin'][$key]) ? $after['bulletin'][$key] : null;
        if (paieAuditDifferent($a, $b, $info[1])) {
            if (in_array($key, array('salaire_brut_cotisable', 'salaire_brut_imposable'), true)) {
                $calcules[] = $info[0];
            } else {
                $causes[] = $info[0];
            }
            $motifs[] = $info[0].' : '.($info[1] ? paieAuditFormat(paieAuditNombre($a)) : (trim((string) $a) === '' ? 'Non renseigné' : $a)).' → '.($info[1] ? paieAuditFormat(paieAuditNombre($b)) : (trim((string) $b) === '' ? 'Non renseigné' : $b)).'.';
        }
    }
    foreach (paieAuditTablesDetails() as $key => $config) {
        $libelles = array();
        $motifs = array_merge($motifs, paieAuditComparerDetails($before['details'][$key], $after['details'][$key], $config, $libelles));
        if (in_array($key, array('cotisation', 'its', 'taxe2'), true)) {
            // Les montants des prélèvements suivent souvent les éléments de salaire.
            $calcules = array_merge($calcules, $libelles);
            // Une modification des taux de cotisation peut être indépendante du salaire.
            if ($libelles && $key !== 'its') {
                $rates = $config;
                $rates['fields'] = array('taux_employe', 'taux_employeur');
                $ratesChanged = array();
                paieAuditComparerDetails($before['details'][$key], $after['details'][$key], $rates, $ratesChanged);
                $causes = array_merge($causes, $ratesChanged);
            }
        } else {
            $causes = array_merge($causes, $libelles);
        }
    }
    $modifie = !empty($motifs);
    foreach (paieAuditLibellesMesures() as $key => $label) {
        $a = $before['mesures'][$key];
        $b = $after['mesures'][$key];
        if ($a === null || $b === null) {
            $motifs[] = $label.' : donnée incomplète, comparaison impossible.';
        } elseif (paieAuditDifferent($a, $b, true)) {
            $modifie = true;
            if ($key === 'salaire_base') {
                $causes[] = 'Salaire de base';
            } else {
                $mesuresModifiees[] = $key === 'its' ? 'ITS' : $label;
            }
            $motifs[] = $label.' : '.paieAuditFormat($a).' → '.paieAuditFormat($b).' (écart '.paieAuditFormat($b - $a).').';
        }
    }
    $incomplete = in_array(null, $before['mesures'], true) || in_array(null, $after['mesures'], true);
    // Priorité aux éléments de paie. À défaut, afficher les variations calculées
    // effectivement constatées, sans prétendre connaître une cause non enregistrée.
    $courts = $causes ? $causes : ($calcules ? $calcules : $mesuresModifiees);
    $courts = array_values(array_unique(array_map('paieAuditLibelleCourt', $courts)));
    return array('motifs' => $motifs ? $motifs : array('Aucune variation.'), 'motifs_courts' => $courts, 'status' => $incomplete ? 'incomplet' : ($motifs ? 'variation' : 'identique'), 'modifie' => $modifie);
}

function paieAuditSnapshot($bulletins, $details)
{
    if (count($bulletins) !== 1) {
        return array('status' => count($bulletins) ? 'duplicate' : 'missing', 'bulletin' => null, 'details' => array(), 'mesures' => array_fill_keys(array_keys(paieAuditLibellesMesures()), null));
    }
    $b = reset($bulletins);
    $d = array();
    foreach (paieAuditTablesDetails() as $key => $config) {
        $d[$key] = isset($details[$b['rowid']][$key]) ? $details[$b['rowid']][$key] : array();
    }
    return array('status' => 'ok', 'bulletin' => $b, 'details' => $d, 'mesures' => paieAuditMesures($b, $d));
}

/** Tous les salariés actuels + ceux présents sur au moins une des deux périodes. */
function paieAuditCharger($db, $idSociete, $mois, $annee, $moisAvant = null, $anneeAvant = null)
{
    list($previousMonth, $previousYear) = paieAuditPeriodePrecedente($mois, $annee);
    if ($moisAvant !== null || $anneeAvant !== null) {
        if ($moisAvant === null || $anneeAvant === null) {
            throw new InvalidArgumentException('La première période est incomplète.');
        }
        paieAuditPeriodePrecedente($moisAvant, $anneeAvant);
        $previousMonth = (int) $moisAvant;
        $previousYear = (int) $anneeAvant;
        if ($previousMonth === (int) $mois && $previousYear === (int) $annee) {
            throw new InvalidArgumentException('Choisissez deux mois différents.');
        }
    }
    $idSociete = (int) $idSociete;
    if ($idSociete <= 0) {
        throw new InvalidArgumentException('Société requise.');
    }
    $where = ' b.fk_societe='.$idSociete.' AND ((b.mois='.(int) $mois.' AND b.annee='.(int) $annee.') OR (b.mois='.$previousMonth.' AND b.annee='.$previousYear.'))';
    $bulletins = paieAuditRequete($db, 'SELECT b.* FROM '.MAIN_DB_PREFIX.'bulletin AS b WHERE'.$where.' ORDER BY b.rowid');
    $roster = paieAuditRequete($db, 'SELECT DISTINCT s.rowid AS fk_salarie, s.matricule, u.lastname AS nom, u.firstname AS prenom FROM '.MAIN_DB_PREFIX.'salarie AS s INNER JOIN '.MAIN_DB_PREFIX.'user AS u ON u.rowid=s.fk_user INNER JOIN '.MAIN_DB_PREFIX.'user_extrafields AS ue ON ue.fk_object=u.rowid WHERE ue.egp='.$idSociete);
    $employees = array();
    foreach ($roster as $r) {
        $employees[$r['fk_salarie']] = array('identite' => $r, 'before' => array(), 'after' => array());
    }
    foreach ($bulletins as $b) {
        $id = $b['fk_salarie'];
        if (!isset($employees[$id])) {
            $employees[$id] = array('identite' => $b, 'before' => array(), 'after' => array());
        }
        $period = (int) $b['mois'] === (int) $mois && (int) $b['annee'] === (int) $annee ? 'after' : 'before';
        $employees[$id][$period][] = $b;
        if ($period === 'after') {
            $employees[$id]['identite'] = $b;
        }
    }
    $details = array();
    if ($bulletins) {
        foreach (paieAuditTablesDetails() as $key => $config) {
            $sql = 'SELECT d.* FROM '.MAIN_DB_PREFIX.$config['table'].' AS d INNER JOIN '.MAIN_DB_PREFIX.'bulletin AS b ON b.rowid=d.fk_bulletin WHERE'.$where;
            foreach (paieAuditRequete($db, $sql) as $d) {
                $details[$d['fk_bulletin']][$key][] = $d;
            }
        }
    }
    foreach ($employees as &$e) {
        $e['before'] = paieAuditSnapshot($e['before'], $details);
        $e['after'] = paieAuditSnapshot($e['after'], $details);
        $e['comparaison'] = paieAuditComparerSalarie($e['before'], $e['after']);
    }
    unset($e);
    uasort($employees, function ($a, $b) { return strcasecmp($a['identite']['nom'].' '.$a['identite']['prenom'], $b['identite']['nom'].' '.$b['identite']['prenom']); });
    return $employees;
}

/** Fonctions du formulaire et du rapport PDF. Intégrées dans audit.php à la livraison. */
function paieAuditHtml($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function paieAuditMoisNoms()
{
    return array(1 => 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre');
}

function paieAuditPeriodesDisponibles($db, $idSociete)
{
    global $conf;
    $rows = paieAuditRequete($db, 'SELECT DISTINCT b.annee, b.mois FROM '.MAIN_DB_PREFIX.'bulletin AS b INNER JOIN '.MAIN_DB_PREFIX.'societe AS so ON so.rowid=b.fk_societe WHERE b.fk_societe='.(int) $idSociete.' AND so.entity='.(int) $conf->entity.' AND b.mois BETWEEN 1 AND 12 AND b.annee BETWEEN 1900 AND 9999');
    $periods = array();
    $months = paieAuditMoisNoms();
    foreach ($rows as $row) {
        $month = (int) $row['mois'];
        $year = (int) $row['annee'];
        if ($month >= 1 && $month <= 12 && $year >= 1900 && $year <= 9999) {
            $periods[sprintf('%04d-%02d', $year, $month)] = array('mois' => $month, 'annee' => $year, 'label' => $months[$month].' '.$year);
        }
    }
    krsort($periods, SORT_STRING);
    return $periods;
}

function paieAuditPeriodesDemandees($available)
{
    $keys = array_keys($available);
    if (count($keys) < 2) {
        throw new InvalidArgumentException('Au moins deux mois de bulletins générés sont nécessaires pour effectuer une comparaison.');
    }
    $values = array(); $supplied = 0;
    foreach (array('audit_mois1', 'audit_annee1', 'audit_mois2', 'audit_annee2') as $name) {
        $raw = GETPOST($name, 'alphanohtml');
        if ($raw !== '' && $raw !== null) { $supplied++; }
        if ($raw !== '' && $raw !== null && (!is_scalar($raw) || !preg_match('/^[0-9]+$/D', (string) $raw))) {
            throw new InvalidArgumentException('Sélectionnez un mois et une année valides pour chaque date.');
        }
        $values[] = (int) $raw;
    }
    if ($supplied === 0) {
        return array($available[$keys[1]]['mois'], $available[$keys[1]]['annee'], $available[$keys[0]]['mois'], $available[$keys[0]]['annee']);
    }
    if ($supplied !== 4) {
        throw new InvalidArgumentException('Choisissez le mois et l’année pour chacune des deux dates.');
    }
    list($month1, $year1, $month2, $year2) = $values;
    $key1 = sprintf('%04d-%02d', $year1, $month1);
    $key2 = sprintf('%04d-%02d', $year2, $month2);
    if (!isset($available[$key1]) || !isset($available[$key2])) {
        throw new InvalidArgumentException('Un des mois sélectionnés ne possède aucun bulletin généré pour cette société.');
    }
    if ($key1 === $key2) { throw new InvalidArgumentException('Choisissez deux mois différents.'); }
    return $values;
}

function paieAuditAccesAutorise($user)
{
    return empty($user->socid) && (!empty($user->admin) || (!empty($user->rights->paiementsalaire->societe->read) && !empty($user->rights->paiementsalaire->salarie->voirDocument)));
}

function paieAuditAfficherFormulaire($idSociete, $idConvention, $error)
{
    global $user, $db, $paieAuditResultat;
    print '<hr>';
    if (!paieAuditAccesAutorise($user)) {
        print '<div class="error">Vous n’avez pas les droits pour consulter l’audit de paie.</div>';
        return;
    }
    try { $available = paieAuditPeriodesDisponibles($db, $idSociete); }
    catch (Throwable $e) { print '<div class="error">'.paieAuditHtml($e->getMessage()).'</div>'; return; }
    if (!$available) { print '<p>Aucun bulletin n’a encore été généré pour cette société sur les mois civils.</p>'; return; }
    $keys = array_keys($available);
    $selected = array($available[$keys[min(1, count($keys)-1)]]['mois'], $available[$keys[min(1, count($keys)-1)]]['annee'], $available[$keys[0]]['mois'], $available[$keys[0]]['annee']);
    if (count($available) >= 2) {
        try { $selected = paieAuditPeriodesDemandees($available); }
        catch (Throwable $e) { if ($error === '') { $error = $e->getMessage(); } }
    }
    $byYear = array();
    foreach ($available as $period) { $byYear[$period['annee']][$period['mois']] = paieAuditMoisNoms()[$period['mois']]; }
    krsort($byYear, SORT_NUMERIC);
    foreach ($byYear as &$months) { ksort($months, SORT_NUMERIC); } unset($months);
    print '<div class="paie-audit-formulaire">';
    if ($error !== '') { print '<div class="error">'.paieAuditHtml($error).'</div>'; }
    print '<h1>Contrôle des variations de paie</h1>';
    print '<style>.paie-audit-formulaire{max-width:100%;min-width:0}.paie-audit-selecteurs{display:flex;flex-wrap:wrap;gap:18px;align-items:end;margin:18px 0}.paie-audit-selecteurs fieldset{border:1px solid #ddd;padding:16px;width:420px;max-width:100%;min-width:0;box-sizing:border-box}.paie-audit-date{display:flex;gap:12px;flex-wrap:wrap}.paie-audit-date label{display:flex;flex-direction:column;gap:6px;flex:1;min-width:120px}.paie-audit-date select{width:100%;box-sizing:border-box}.paie-audit-actions{margin:18px 0}.paie-audit-salarie{border:1px solid #ddd;border-radius:8px;padding:18px;margin:16px 0}.paie-audit-salarie h3{margin-top:0}.paie-audit-salarie li{margin:8px 0;overflow-wrap:anywhere}.paie-audit-rapport{max-width:1100px}</style>';
    print '<form method="get" id="paie-audit-form">';
    print '<input type="hidden" name="mainmenu" value="paiementsalaire"><input type="hidden" name="leftmenu" value="societe">';
    print '<input type="hidden" name="id_societe" value="'.(int) $idSociete.'"><input type="hidden" name="id_convention" value="'.(int) $idConvention.'">';
    print '<div class="paie-audit-selecteurs">';
    foreach (array(1 => 'Date de référence', 2 => 'Date à auditer') as $index => $label) {
        $month = $selected[($index-1)*2]; $year = $selected[($index-1)*2+1];
        print '<fieldset><legend>'.paieAuditHtml($label).'</legend><div class="paie-audit-date">';
        print '<label for="audit-mois'.$index.'">Mois<select id="audit-mois'.$index.'" name="audit_mois'.$index.'" required>';
        foreach ($byYear[$year] as $m => $name) { print '<option value="'.(int) $m.'"'.((int) $m === $month ? ' selected' : '').'>'.paieAuditHtml($name).'</option>'; }
        print '</select></label><label for="audit-annee'.$index.'">Année<select id="audit-annee'.$index.'" name="audit_annee'.$index.'" required>';
        foreach ($byYear as $y => $months) { print '<option value="'.(int) $y.'"'.((int) $y === $year ? ' selected' : '').'>'.(int) $y.'</option>'; }
        print '</select></label></div></fieldset>';
    }
    $disabled = count($available) < 2 ? ' disabled' : '';
    print '</div><div class="paie-audit-actions"><button class="button" type="submit" name="action_audit" value="auditer"'.$disabled.'>Auditer</button></div></form>';
    if ($disabled !== '') { print '<p>Au moins deux mois de bulletins générés sont nécessaires pour effectuer une comparaison.</p>'; }
    $json = json_encode($byYear, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    print '<script>(function(){var periods='.$json.';[1,2].forEach(function(i){var year=document.getElementById("audit-annee"+i),month=document.getElementById("audit-mois"+i);if(!year||!month)return;year.addEventListener("change",function(){var previous=month.value;while(month.options.length)month.remove(0);var choices=periods[year.value]||{};Object.keys(choices).sort(function(a,b){return Number(a)-Number(b);}).forEach(function(m){var option=document.createElement("option");option.value=m;option.textContent=choices[m];month.appendChild(option);});if(Object.prototype.hasOwnProperty.call(choices,previous))month.value=previous;if(window.jQuery)window.jQuery(month).trigger("change");});});}());</script>';
    if (is_array($paieAuditResultat)) { paieAuditAfficherResultat($paieAuditResultat, $idSociete, $idConvention); }
    print '</div>';
}

/** Le filtre est commun à la visualisation et au fichier Excel. */
function paieAuditFiltrerChangements($employees)
{
    return array_filter($employees, function ($e) {
        return !empty($e['comparaison']['modifie']);
    });
}

function paieAuditAfficherResultat($result, $idSociete, $idConvention)
{
    $months = paieAuditMoisNoms(); $periods = $result['periodes'];
    $p1 = $months[$periods[0]].' '.$periods[1]; $p2 = $months[$periods[2]].' '.$periods[3];
    print '<section class="paie-audit-rapport" style="max-width:100%"><h2>Aperçu Excel — '.paieAuditHtml($p1).' / '.paieAuditHtml($p2).'</h2>';
    print '<p><strong>'.count($result['salaries']).' salarié(s) avec changement.</strong></p>';
    print '<iframe title="Aperçu Excel de l’audit de paie" sandbox="" style="display:block;width:100%;height:620px;border:1px solid #ddd;background:#fff" srcdoc="'.paieAuditHtml($result['apercu']).'"></iframe>';
    print '<form method="get" class="paie-audit-actions">';
    foreach (array('mainmenu'=>'paiementsalaire','leftmenu'=>'societe','id_societe'=>(int) $idSociete,'id_convention'=>(int) $idConvention,
        'audit_mois1'=>$periods[0],'audit_annee1'=>$periods[1],'audit_mois2'=>$periods[2],'audit_annee2'=>$periods[3],'action_audit'=>'excel') as $name=>$value) {
        print '<input type="hidden" name="'.paieAuditHtml($name).'" value="'.paieAuditHtml($value).'">';
    }
    print '<button class="button" type="submit">Exporter Excel (.xlsx)</button></form></section>';
    $context = $result['log']; $context['duree_ms'] = (int) round((microtime(true)-$result['debut'])*1000);
    paieAuditJournaliser('apercu_excel', 'genere', $context);
}

function paieAuditMotifPeriodes($motif, $label1, $label2)
{
    $text = str_replace('N−1', $label1, $motif);
    return preg_replace_callback('/(?<![\p{L}\p{N}])N(?![\p{L}\p{N}])/u', function () use ($label2) { return $label2; }, $text);
}

function paieAuditExcelColonne($index)
{
    $name = '';
    while ($index > 0) {
        $index--;
        $name = chr(65 + $index % 26).$name;
        $index = (int) floor($index / 26);
    }
    return $name;
}

function paieAuditRemplirExcel($book, $company, $employees, $periods, $apercu = false)
{
    $months = paieAuditMoisNoms();
    $p1 = $months[$periods[0]].' '.$periods[1];
    $p2 = $months[$periods[2]].' '.$periods[3];
    $book->getProperties()->setCreator('Dolibarr')->setTitle('Audit de paie — '.$p1.' / '.$p2)->setSubject($company['nom']);
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('Audit comparatif');
    $sheet->mergeCells('A1:X3');
    $sheet->setCellValueExplicit('A1', 'AUDIT COMPARATIF DE PAIE — '.$p1.' / '.$p2.' — '.$company['nom'], 's');
    $sheet->mergeCells('A4:X4');
    $sheet->setCellValueExplicit('A4', 'Montants en FCFA. Cellule vide : donnée manquante. Seuls les salariés ayant un changement constaté sont inclus ; voir les motifs détaillés.', 's');
    foreach (array('A' => 'MATRICULE', 'B' => 'PRÉNOM', 'C' => 'NOM') as $column => $label) {
        $sheet->mergeCells($column.'5:'.$column.'6');
        $sheet->setCellValueExplicit($column.'5', $label, 's');
    }
    $column = 4;
    foreach (paieAuditLibellesMesures() as $key => $label) {
        if ($key === 'its') {
            $label = 'ITS — Impôt sur les Traitements et Salaires';
        }
        $start = paieAuditExcelColonne($column);
        $end = paieAuditExcelColonne($column + 2);
        $sheet->mergeCells($start.'5:'.$end.'5');
        $sheet->setCellValueExplicit($start.'5', $label, 's');
        foreach (array($p1, $p2, 'Écart') as $subLabel) {
            $sheet->setCellValueExplicit(paieAuditExcelColonne($column).'6', $subLabel, 's');
            $column++;
        }
    }
    $sheet->mergeCells('V5:W5');
    $sheet->setCellValueExplicit('V5', 'Situation matrimoniale', 's');
    $sheet->setCellValueExplicit('V6', $p1, 's');
    $sheet->setCellValueExplicit('W6', $p2, 's');
    $sheet->mergeCells('X5:X6');
    $sheet->setCellValueExplicit('X5', 'Motif de variation', 's');

    $detail = $book->createSheet();
    $detail->setTitle('Motifs détaillés');
    foreach (array('Matricule', 'Prénom', 'Nom', 'Premier mois', 'Deuxième mois', 'Motif de variation') as $i => $label) {
        $detail->setCellValueExplicit(paieAuditExcelColonne($i + 1).'1', $label, 's');
    }
    $row = 7;
    $detailRow = 2;
    foreach ($employees as $e) {
        $premierElementColore = false;
        $premierElementLibelle = null;
        $before = $e['before']['status'] === 'ok' ? $e['before']['bulletin'] : array();
        $after = $e['after']['status'] === 'ok' ? $e['after']['bulletin'] : array();
        $identity = array($e['identite']['matricule'], $e['identite']['prenom'], $e['identite']['nom']);
        foreach ($identity as $i => $value) {
            $sheet->setCellValueExplicit(paieAuditExcelColonne($i + 1).$row, (string) $value, 's');
        }
        $column = 4;
        foreach (paieAuditLibellesMesures() as $key => $label) {
            $a = $e['before']['mesures'][$key];
            $b = $e['after']['mesures'][$key];
            foreach (array($a, $b, $a === null || $b === null ? null : round($b - $a, 2)) as $value) {
                if ($value !== null) {
                    $sheet->setCellValueExplicit(paieAuditExcelColonne($column).$row, (float) $value, 'n');
                }
                $column++;
            }
            if ($a !== null && $b !== null && paieAuditDifferent($a, $b, true)) {
                if (!$apercu) {
                    $sheet->getStyle(paieAuditExcelColonne($column - 3).$row.':'.paieAuditExcelColonne($column - 1).$row)->getFill()->setFillType('solid')->getStartColor()->setARGB('FFFFF2CC');
                } elseif (!$premierElementColore) {
                    // Uniquement la valeur du mois audité du premier élément différent.
                    $sheet->getStyle(paieAuditExcelColonne($column - 2).$row)->getFill()->setFillType('solid')->getStartColor()->setARGB('FFFFF2CC');
                    $premierElementColore = true;
                    $premierElementLibelle = $key === 'its' ? 'ITS' : paieAuditLibelleCourt($label);
                }
            }
        }
        foreach (array('V' => $before, 'W' => $after) as $cellColumn => $bulletin) {
            $value = isset($bulletin['situation_familiale']) ? $bulletin['situation_familiale'] : '';
            $sheet->setCellValueExplicit($cellColumn.$row, (string) $value, 's');
        }
        if ($before && $after && paieAuditDifferent($before['situation_familiale'], $after['situation_familiale'], false)) {
            if (!$apercu) {
                $sheet->getStyle('V'.$row.':W'.$row)->getFill()->setFillType('solid')->getStartColor()->setARGB('FFFFF2CC');
            } elseif (!$premierElementColore) {
                $sheet->getStyle('W'.$row)->getFill()->setFillType('solid')->getStartColor()->setARGB('FFFFF2CC');
                $premierElementColore = true;
                $premierElementLibelle = 'Situation matrimoniale';
            }
        }
        foreach ($e['comparaison']['motifs'] as $motif) {
            $motif = paieAuditMotifPeriodes($motif, $p1, $p2);
            $characters = preg_split('//u', $motif, -1, PREG_SPLIT_NO_EMPTY);
            if ($characters === false) {
                throw new RuntimeException('Un motif contient des caractères invalides.');
            }
            $chunks = array_chunk($characters, 30000);
            if (!$chunks) {
                $chunks = array(array());
            }
            foreach ($chunks as $chunk) {
                $values = array($e['identite']['matricule'], $e['identite']['prenom'], $e['identite']['nom'], $p1, $p2, implode('', $chunk));
                foreach ($values as $i => $value) {
                    $detail->setCellValueExplicit(paieAuditExcelColonne($i + 1).$detailRow, (string) $value, 's');
                }
                $detailRow++;
            }
        }
        $shortLabels = $e['comparaison']['motifs_courts'];
        $summary = $shortLabels ? paieAuditLibelleCourt(reset($shortLabels)) : 'Élément de paie';
        if ($apercu) {
            if ($premierElementLibelle !== null) { $summary = $premierElementLibelle; }
            if (!$premierElementColore) {
                // Prime, ancienneté ou autre détail sans variation des six totaux.
                $sheet->getStyle('X'.$row)->getFill()->setFillType('solid')->getStartColor()->setARGB('FFFFF2CC');
            }
        }
        $sheet->setCellValueExplicit('X'.$row, $summary, 's');
        $sheet->getRowDimension($row)->setRowHeight(24);
        $row++;
    }
    if (!$employees) {
        $sheet->mergeCells('A7:X7');
        $sheet->setCellValueExplicit('A7', 'Aucun changement constaté entre les bulletins comparables de ces deux dates.', 's');
    }
    $lastRow = max(7, $row - 1);
    $sheet->freezePane('D7');
    $sheet->getStyle('A1:X'.$lastRow)->getBorders()->getAllBorders()->setBorderStyle('thin');
    $sheet->getStyle('A1:X'.$lastRow)->getAlignment()->setVertical('center')->setWrapText(true);
    $sheet->getStyle('A1')->getAlignment()->setHorizontal('center');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
    $sheet->getStyle('A5:X6')->getFont()->setBold(true);
    $sheet->getStyle('A5:X6')->getAlignment()->setHorizontal('center');
    $sheet->getStyle('A5:X6')->getFill()->setFillType('solid')->getStartColor()->setARGB('FFE8EDF3');
    $sheet->getStyle('D7:U'.$lastRow)->getNumberFormat()->setFormatCode('#,##0.00');
    $sheet->getRowDimension(5)->setRowHeight(36);
    $sheet->getRowDimension(6)->setRowHeight(30);
    foreach (array('A' => 18, 'B' => 24, 'C' => 24, 'V' => 26, 'W' => 26, 'X' => 36) as $col => $width) {
        $sheet->getColumnDimension($col)->setWidth($width);
    }
    for ($col = 4; $col <= 21; $col++) {
        $sheet->getColumnDimension(paieAuditExcelColonne($col))->setWidth(20);
    }
    $detail->freezePane('D2');
    $detail->setAutoFilter('A1:F'.max(1, $detailRow - 1));
    $detail->getStyle('A1:F'.max(1, $detailRow - 1))->getAlignment()->setVertical('top')->setWrapText(true);
    $detail->getStyle('A1:F1')->getFont()->setBold(true);
    foreach (array('A', 'B', 'C', 'D', 'E') as $column) {
        $detail->getColumnDimension($column)->setWidth(24);
    }
    $detail->getColumnDimension('F')->setWidth(110);
    $book->setActiveSheetIndex(0);
}

function paieAuditCreerClasseurExcel($company, $employees, $periods, $apercu = false)
{
    // Chargement identique à export.php, avant l’envoi du fichier.
    require_once DOL_DOCUMENT_ROOT.'/includes/phpoffice/phpspreadsheet/src/autoloader.php';
    require_once DOL_DOCUMENT_ROOT.'/includes/Psr/autoloader.php';
    require_once PHPEXCELNEW_PATH.'Spreadsheet.php';
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    paieAuditRemplirExcel($spreadsheet, $company, $employees, $periods, $apercu);
    return $spreadsheet;
}

function paieAuditTraiterDocument()
{
    global $db, $conf, $user, $paieAuditResultat;
    $actionAudit = GETPOST('action_audit', 'alpha');
    if (!in_array($actionAudit, array('auditer', 'apercuexcel', 'excel'), true)) {
        return '';
    }
    $startedAt = microtime(true);
    $logAction = $actionAudit === 'excel' ? 'export_excel' : 'apercu_excel';
    $logContext = array();
    if (!paieAuditAccesAutorise($user)) {
        accessforbidden();
        exit;
    }
    try {
        $idSociete = (int) GETPOST('id_societe', 'int');
        $idConvention = (int) GETPOST('id_convention', 'int');
        if ($idSociete <= 0 || $idConvention <= 0) {
            throw new InvalidArgumentException('La société et la convention sont requises.');
        }
        $companies = paieAuditRequete($db, 'SELECT rowid, nom FROM '.MAIN_DB_PREFIX.'societe WHERE rowid='.$idSociete.' AND entity='.(int) $conf->entity);
        if (count($companies) !== 1) {
            accessforbidden();
            exit;
        }
        $available = paieAuditPeriodesDisponibles($db, $idSociete);
        $periods = paieAuditPeriodesDemandees($available);
        $logContext['periode_1'] = $available[sprintf('%04d-%02d', $periods[1], $periods[0])]['label'];
        $logContext['periode_2'] = $available[sprintf('%04d-%02d', $periods[3], $periods[2])]['label'];
        $employees = paieAuditCharger($db, $idSociete, $periods[2], $periods[3], $periods[0], $periods[1]);
        $total = count($employees);
        $nonComparables = count(array_filter($employees, function ($e) { return $e['before']['status'] !== 'ok' || $e['after']['status'] !== 'ok'; }));
        $employees = paieAuditFiltrerChangements($employees);
        $logContext['nombre_salaries'] = count($employees);
        if ($actionAudit !== 'excel') {
            $classeurApercu = paieAuditCreerClasseurExcel($companies[0], $employees, $periods, true);
            // Les versions de PhpSpreadsheet livrées avec Dolibarr ne
            // proposent pas toutes generateHtmlAll(). Utiliser save(), comme
            // pour l'export XLSX, et capturer le HTML sans l'envoyer à la page.
            $niveauBufferApercu = ob_get_level();
            try {
                $writerApercu = new \PhpOffice\PhpSpreadsheet\Writer\Html($classeurApercu);
                $writerApercu->setSheetIndex(0);
                if (!ob_start()) {
                    throw new RuntimeException('Impossible de préparer la visualisation Excel.');
                }
                $writerApercu->save('php://output');
                $htmlApercu = ob_get_contents();
                if (!is_string($htmlApercu) || trim($htmlApercu) === '') {
                    throw new RuntimeException('L’aperçu Excel généré est vide.');
                }
            } finally {
                // Nettoyer uniquement les buffers ouverts pour cet aperçu,
                // y compris en cas d'exception du writer.
                while (ob_get_level() > $niveauBufferApercu) {
                    if (!ob_end_clean()) {
                        break;
                    }
                }
                $classeurApercu->disconnectWorksheets();
            }
            $paieAuditResultat = array('salaries'=>$employees, 'periodes'=>$periods, 'total'=>$total,
                'non_comparables'=>$nonComparables, 'log'=>$logContext, 'debut'=>$startedAt, 'apercu'=>$htmlApercu);
            return '';
        }
        $spreadsheet = paieAuditCreerClasseurExcel($companies[0], $employees, $periods);
        if (headers_sent()) {
            throw new RuntimeException('La sortie du classeur est bloquée par du contenu envoyé avant le rapport.');
        }
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        $filename = sprintf('Audit_paie_societe_%d_%04d-%02d_%04d-%02d.xlsx', $idSociete, $periods[1], $periods[0], $periods[3], $periods[2]);
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        $writer->save('php://output');
        // Succès seulement après retour du writer ; ne garantit pas la réception par le navigateur.
        $logContext['duree_ms'] = (int) round((microtime(true) - $startedAt) * 1000);
        paieAuditJournaliser($logAction, 'genere', $logContext);
        $spreadsheet->disconnectWorksheets();
        exit;
    } catch (Throwable $e) {
        if (!headers_sent()) {
            header_remove('Content-Disposition');
            header('Content-Type: text/html; charset=UTF-8');
        }
        return $e->getMessage();
    }
}

$paieAuditResultat = null;
$paieAuditDocumentError = paieAuditTraiterDocument();
// ===== FIN FONCTIONS AUDIT EXCEL =====


llxHeader("", "Paiement | Salaire");
//Titre 
print load_fiche_titre($langs->trans("Comparatif des salaires"), '', '');
//print '';
$id_convention = GETPOST('id_convention','int');
$id_societe = GETPOST('id_societe','int');
$action = GETPOST("action", "alpha");
$id_prime = GETPOST("id_prime","int");

require_once DOL_DOCUMENT_ROOT.'/includes/phpoffice/phpspreadsheet/src/autoloader.php';
require_once DOL_DOCUMENT_ROOT.'/includes/Psr/autoloader.php';
require_once PHPEXCELNEW_PATH.'Spreadsheet.php';
use PhpOffice\PhpSpreadsheet\IOFactory;
$message = '';

$head = paiementsalaireSocieteHead($id_societe, $id_convention);
print dol_get_fiche_head($head, 'audit', "", -1, '');

if(!empty($id_convention)){
	$soc_sql = "SELECT * FROM ".MAIN_DB_PREFIX."societe WHERE rowid=".$id_societe;
	$soc_res = $db->query($soc_sql);//= $db->query($covSql);
	$obj_soc = $db->fetch_object($soc_res);
	$obj_soc->name = $obj_soc->nom;
	$obj_soc->element = "societe";			
	$obj_soc->conv = $id_convention;

	societe_preview_next($db, $id_societe, $obj_soc);
	entete_societe($obj_soc, 'societe');


	$trouve = false;
	$sql = "SELECT u.rowid, u.lastname, u.firstname, u.dateemployment, ue.fk_object, ue.egp FROM ".MAIN_DB_PREFIX."user as u";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."user_extrafields as ue ON u.rowid=ue.fk_object Where ue.egp=".$id_societe;
		$result = $db->query($sql);
		if($result){
			$num = $db->num_rows($result);
			if($num > 0){
				$a = 0;
				while ($a < $num) {
					$obj = $db->fetch_object($result);
					$sql1 = "SELECT fk_user FROM ".MAIN_DB_PREFIX."salarie where fk_user=".$obj->rowid;
					$result1 = $db->query($sql1);
					if($result1){
						$obj1 = $db->fetch_object($result1);
						if($obj1)
						$trouve = true;
					}
					$a ++;
				}
				
				
			}
		}


	if($trouve == true){

			// ===== DÉBUT FORMULAIRE AUDIT =====
			paieAuditAfficherFormulaire($id_societe, $id_convention, $paieAuditDocumentError);
			// ===== FIN FORMULAIRE AUDIT =====
			
		}else
		 print "<h2>Cette société n'a aucun salarié</h2>";

	if(!empty($message))
			print "<script>
			$.jnotify('".$message."', {delay : 5000, fadeSpeed: 500});
			</script>";
}else{
	print "<h2>Veuillez affecter une <b>convention</b> à cette société</h2>";
}