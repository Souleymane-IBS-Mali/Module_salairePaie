<?php
/** Ajout du détail de facturation après construction de l'état de salaire existant. */
require_once __DIR__.'/facturation.lib.php';

function paieFacturationExportNormaliser($text)
{
    $text = strtr(trim((string) $text), array('É'=>'e','È'=>'e','Ê'=>'e','é'=>'e','è'=>'e','ê'=>'e',
        'À'=>'a','Â'=>'a','à'=>'a','â'=>'a','Î'=>'i','Ï'=>'i','î'=>'i','ï'=>'i','Ô'=>'o','ô'=>'o',
        'Û'=>'u','Ù'=>'u','û'=>'u','ù'=>'u','Ç'=>'c','ç'=>'c','’'=>"'"));
    return strtolower(preg_replace('/\s+/u', ' ', $text));
}

function paieFacturationExportContrat($bulletin, $types)
{
    // Ne pas consulter le contrat actif actuel : le bulletin porte l'historique du mois.
    if (isset($bulletin->fk_type_contrat) && (int) $bulletin->fk_type_contrat > 0) {
        $id = (int) $bulletin->fk_type_contrat;
        if (!isset($types[$id])) {
            throw new RuntimeException('Le type de contrat historique ID '.$id.' n’existe plus dans type_contrat.');
        }
        return $id;
    }
    $libelle = isset($bulletin->contrat) ? trim((string) $bulletin->contrat) : '';
    if ($libelle === '') {
        throw new RuntimeException('Le contrat n’est pas renseigné sur le bulletin.');
    }
    $normalise = paieFacturationExportNormaliser($libelle);
    $matches = array();
    foreach ($types as $id => $label) {
        if (paieFacturationExportNormaliser($label) === $normalise) { $matches[] = (int) $id; }
    }
    if (count($matches) === 1) { return $matches[0]; }
    if (count($matches) > 1) {
        throw new RuntimeException('Plusieurs types de contrat ont le même libellé : '.$libelle.'.');
    }
    $cdi = preg_match('/\bcdi\b/', $normalise) || strpos($normalise, 'indetermine') !== false;
    $cdd = preg_match('/\bcdd\b/', $normalise) || (!$cdi && strpos($normalise, 'determine') !== false);
    if ($cdi && $cdd) { throw new RuntimeException('Le contrat historique est ambigu : '.$libelle.'.'); }
    $id = $cdi ? 2 : ($cdd ? 1 : 0); // IDs confirmés : CDD = 1, CDI = 2.
    if ($id && isset($types[$id])) { return $id; }
    throw new RuntimeException('Impossible de rattacher le contrat historique « '.$libelle.' » à un type existant.');
}

function paieFacturationExportPreparer($db, $user, $entity, $idSociete, $mois, $annee, $versionFigee = 0)
{
    if (!paieFacturationPeutLire($user)) {
        throw new RuntimeException('Vous n’avez pas le droit de consulter la facturation.');
    }
    if ((int) $mois < 1 || (int) $mois > 13 || (int) $annee < 1900 || (int) $annee > 9999) {
        throw new InvalidArgumentException('Mois ou année de bulletin invalide.');
    }
    $societe = paieFacturationVerifierSociete($db, $user, $entity, $idSociete);
    $bulletins = paieFacturationLignes($db, 'SELECT * FROM '.MAIN_DB_PREFIX.'bulletin WHERE fk_societe='.(int) $idSociete
        .' AND annee='.(int) $annee.' AND mois='.(int) $mois.' ORDER BY rowid');
    $context = array('societe'=>$societe, 'mois'=>(int) $mois, 'annee'=>(int) $annee,
        'bulletins'=>array(), 'regles'=>array(), 'types'=>array(), 'numero_version'=>0);
    if (!$bulletins) { return $context; }
    // Le 13e mois utilise la configuration applicable en décembre de la même année.
    $dateReference = sprintf('%04d-%02d-01', (int) $annee, min((int) $mois, 12));
    $config = paieFacturationChargerAu($db, $entity, $idSociete, $dateReference, $versionFigee);
    $context['numero_version'] = $config['numero_version'];
    $context['date_effet'] = $config['date_effet'];
    $context['date_reference'] = $dateReference;
    $types = array();
    foreach (paieFacturationTypes($db) as $type) { $types[(int) $type->rowid] = $type->libelle; }
    foreach ($bulletins as $bulletin) {
        $identite = 'Bulletin '.(int) $bulletin->rowid;
        if (!empty($bulletin->matricule)) { $identite .= ' / matricule '.$bulletin->matricule; }
        try {
            $idType = paieFacturationExportContrat($bulletin, $types);
            if (!isset($config['contrats'][$idType]) || empty($config['contrats'][$idType]['configure'])) {
                throw new RuntimeException('Configurez le type de contrat '.$types[$idType].' pour cette société.');
            }
            $rule = $config['contrats'][$idType];
            $post = array();
            foreach (array_merge(paieFacturationChampsChoix(), paieFacturationChampsTaux()) as $key) {
                $post[$key][$idType] = isset($rule[$key]) ? $rule[$key] : '';
            }
            $validated = paieFacturationSaisie(array((object) array('rowid'=>$idType, 'libelle'=>$types[$idType])), $post);
            $context['regles'][$idType] = $validated[$idType];
            $context['types'][$idType] = $types[$idType];
            $context['bulletins'][] = array('rowid'=>(int) $bulletin->rowid, 'type'=>$idType,
                'matricule'=>(string) $bulletin->matricule,
                'prenom'=>isset($bulletin->prenom) ? (string) $bulletin->prenom : '',
                'nom'=>isset($bulletin->nom) ? (string) $bulletin->nom : '');
        } catch (Throwable $e) {
            throw new RuntimeException($identite.' : '.$e->getMessage(), 0, $e);
        }
    }
    return $context;
}

function paieFacturationExportErreur($e, $idSociete)
{
    http_response_code(400);
    header('Content-Type: text/html; charset=UTF-8');
    print '<!doctype html><html lang="fr"><meta charset="UTF-8"><title>Facturation à compléter</title><body>';
    print '<h2>Export de facturation non généré</h2><p>'.paieFacturationH($e->getMessage()).'</p>';
    print '<p><a href="facturation_societe.php?mainmenu=paiementsalaire&amp;leftmenu=reglage&amp;action=configurer&amp;id_societe='.(int) $idSociete.'">Ouvrir les paramètres de la société</a></p></body></html>';
}

function paieFacturationExportChoixValide($sheet, $cell)
{
    $validation = $sheet->getCell($cell)->getDataValidation();
    $validation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_LIST)
        ->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP)
        ->setAllowBlank(false)->setShowDropDown(true)->setShowErrorMessage(true)
        ->setErrorTitle('Choix invalide')->setError('Saisir 1 pour activer ou 0 pour désactiver.')
        ->setFormula1('"0,1"');
}

function paieFacturationExportTauxValide($sheet, $cell, $allowBlank)
{
    $validation = $sheet->getCell($cell)->getDataValidation();
    $validation->setType(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::TYPE_DECIMAL)
        ->setErrorStyle(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::STYLE_STOP)
        ->setOperator(\PhpOffice\PhpSpreadsheet\Cell\DataValidation::OPERATOR_BETWEEN)
        ->setAllowBlank($allowBlank)->setShowErrorMessage(true)
        ->setErrorTitle('Taux invalide')->setError('Saisir un pourcentage entre 0% et 100%.')
        ->setFormula1('0')->setFormula2('1');
}

function paieFacturationExportFeuilleParametres($book, $context)
{
    $p = $book->createSheet();
    $p->setTitle('PARAMETRES FACTURATION');
    $p->setShowGridlines(false);
    $p->getColumnDimension('A')->setWidth(2);
    $p->setCellValue('B2', 'Paramètres de facturation utilisés');
    $p->getStyle('B2')->getFont()->setBold(true)->setSize(14);
    $p->setCellValueExplicit('B3', $context['societe']->nom, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $p->setCellValue('B4', 'Période du bulletin');
    $p->setCellValue('C4', ($context['mois'] === 13 ? '13e mois' : sprintf('%02d', $context['mois'])).' / '.$context['annee']);
    $p->setCellValue('B5', 'Version'); $p->setCellValue('C5', $context['numero_version']);
    $p->setCellValue('D5', 'Prise d’effet'); $p->setCellValue('E5', substr($context['date_effet'], 0, 10));
    $p->setCellValue('B6', 'Date de référence'); $p->setCellValue('C6', $context['date_reference']);
    $p->mergeCells('B7:N8');
    $p->setCellValue('B7', 'Copie des paramètres enregistrés. 1 = actif, 0 = inactif. Les taux sélectionnés sont calculés dans les colonnes O à T. Les modifications dans Excel ne changent pas Dolibarr.');
    $p->getStyle('B7:N8')->getAlignment()->setWrapText(true)->setVertical('center');
    $headers = array('B'=>'ID contrat','C'=>'Contrat','D'=>'Précarité (%)','E'=>'Congé (%)','F'=>'13e mois (%)',
        'G'=>'Honoraires (%)','H'=>'TVA (%)','I'=>'Précarité / coût','J'=>'Congé / coût','K'=>'13e mois / coût',
        'L'=>'Précarité / base','M'=>'Congé / base','N'=>'13e mois / base',
        'O'=>'Taux précarité coût','P'=>'Taux congé coût','Q'=>'Taux 13e mois coût',
        'R'=>'Taux précarité base','S'=>'Taux congé base','T'=>'Taux 13e mois base');
    foreach ($headers as $col=>$label) {
        $p->setCellValue($col.'10', $label);
        $p->getColumnDimension($col)->setWidth($col === 'C' ? 30 : 22);
    }
    $p->getStyle('B10:T10')->getFont()->setBold(true);
    $p->getStyle('B10:T10')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFE7E6E6');
    $p->getStyle('B10:T10')->getAlignment()->setWrapText(true);
    $p->getRowDimension(10)->setRowHeight(32);
    $rows = array(); $row = 11;
    $rules = $context['regles']; ksort($rules);
    foreach ($rules as $id=>$rule) {
        $rows[$id] = $row;
        $p->setCellValue('B'.$row, $id);
        $p->setCellValueExplicit('C'.$row, $context['types'][$id], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        foreach (array('D'=>'precarite_taux','E'=>'conge_taux','F'=>'treizieme_taux','G'=>'honoraires_taux','H'=>'tva_taux') as $col=>$key) {
            $p->setCellValue($col.$row, $rule[$key] === null ? null : ((float) $rule[$key])/100);
            paieFacturationExportTauxValide($p, $col.$row, in_array($col,array('D','E','F'),true));
        }
        foreach (array('I'=>'precarite_cout','J'=>'conge_cout','K'=>'treizieme_cout','L'=>'precarite_base','M'=>'conge_base','N'=>'treizieme_base') as $col=>$key) {
            $p->setCellValue($col.$row, (int) $rule[$key]);
            paieFacturationExportChoixValide($p, $col.$row);
        }
        foreach (array('O'=>array('I','D'),'P'=>array('J','E'),'Q'=>array('K','F'),'R'=>array('L','D'),'S'=>array('M','E'),'T'=>array('N','F')) as $dest=>$source) {
            $flag = $source[0].$row; $rate = $source[1].$row;
            $p->setCellValue($dest.$row, '=IF(AND(ISNUMBER('.$flag.'),OR('.$flag.'=0,'.$flag.'=1)),IF('.$flag.'=1,IF(ISNUMBER('.$rate.'),'.$rate.',NA()),0),NA())');
        }
        $p->getStyle('D'.$row.':H'.$row)->getNumberFormat()->setFormatCode('0.00%');
        $p->getStyle('O'.$row.':T'.$row)->getNumberFormat()->setFormatCode('0.00%');
        $p->getStyle('D'.$row.':N'.$row)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFFFF2CC');
        $p->getStyle('D'.$row.':N'.$row)->getFont()->getColor()->setARGB('FF0000FF');
        $row++;
    }
    $p->freezePane('D11');
    return $rows;
}

function paieFacturationExportAjouterColonnes($book, $context)
{
    if (empty($context['bulletins'])) { return; }
    $sheet = $book->getSheet(0);
    $initialColumnCount = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());
    $coutCol = 0; $brutCol = 0;
    for ($i=1;$i<=$initialColumnCount;$i++) {
        $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
        $header = trim((string) $sheet->getCell($col.'6')->getValue());
        if ($header === 'COUT') { $coutCol=$i; }
        if ($header === 'SAL. BRUT') { $brutCol=$i; }
    }
    if (!$coutCol || !$brutCol || $brutCol >= $coutCol) {
        throw new RuntimeException('Colonnes COUT et SAL. BRUT introuvables dans l’état existant.');
    }
    foreach ($context['bulletins'] as $index=>$bulletin) {
        $row = 7+$index;
        if ((string) $sheet->getCell('A'.$row)->getValue() !== $bulletin['matricule']
            || (string) $sheet->getCell('B'.$row)->getValue() !== $bulletin['prenom']
            || (string) $sheet->getCell('C'.$row)->getValue() !== $bulletin['nom']) {
            throw new RuntimeException('La ligne '.$row.' ne correspond pas au bulletin prévu. Export interrompu pour éviter une mauvaise affectation des taux.');
        }
        foreach (array($coutCol,$brutCol) as $i) {
            $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i).$row;
            if (!is_numeric($sheet->getCell($cell)->getValue())) {
                throw new RuntimeException('Montant salarial invalide dans '.$cell.'.');
            }
        }
    }
    $rowsParams = paieFacturationExportFeuilleParametres($book, $context);
    $firstCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($coutCol+1);
    $sheet->insertNewColumnBefore($firstCol, 10);
    $headers = array('contrat'=>'CONTRAT','precarite'=>'PROVISION PRECARITE','conge'=>'PROVISION CONGE','treizieme'=>'PROVISION 13EME MOIS',
        'cout_provisions'=>'COUT TOTAL + PROVISIONS','base_honoraires'=>'BASE HONORAIRES','honoraires'=>'HONORAIRES DE GESTION',
        'ht'=>'COUT TOTAL HT','tva'=>'TVA','ttc'=>'COUT TOTAL TTC FACTURE');
    $cols=array();$i=$coutCol+1;
    foreach ($headers as $key=>$label) {
        $col=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i++);$cols[$key]=$col;
        $sheet->setCellValue($col.'6',$label);$sheet->getColumnDimension($col)->setWidth(30);
        $sheet->getStyle($col.'6')->getFont()->setBold(true);
    }
    $coutLetter=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($coutCol);
    $brutLetter=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($brutCol);
    foreach ($context['bulletins'] as $index=>$bulletin) {
        $row=7+$index;$pr=$rowsParams[$bulletin['type']];
        $ref=function($col)use($pr){return "'PARAMETRES FACTURATION'!\$".$col.'$'.$pr;};
        $sheet->setCellValueExplicit($cols['contrat'].$row,$context['types'][$bulletin['type']],\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $formulas=array(
            'precarite'=>'=ROUND('.$coutLetter.$row.'*'.$ref('O').',0)',
            'conge'=>'=ROUND('.$coutLetter.$row.'*'.$ref('P').',0)',
            'treizieme'=>'=ROUND('.$coutLetter.$row.'*'.$ref('Q').',0)',
            'cout_provisions'=>'=SUM('.$coutLetter.$row.','.$cols['precarite'].$row.':'.$cols['treizieme'].$row.')',
            'base_honoraires'=>'=ROUND('.$brutLetter.$row.'*(1+SUM('.$ref('R').':$T$'.$pr.')),0)',
            'honoraires'=>'=IF(ISNUMBER('.$ref('G').'),ROUND('.$cols['base_honoraires'].$row.'*'.$ref('G').',0),NA())',
            'ht'=>'=SUM('.$cols['cout_provisions'].$row.','.$cols['honoraires'].$row.')',
            'tva'=>'=IF(ISNUMBER('.$ref('H').'),ROUND('.$cols['ht'].$row.'*'.$ref('H').',0),NA())',
            'ttc'=>'=SUM('.$cols['ht'].$row.','.$cols['tva'].$row.')',
        );
        foreach($formulas as $key=>$formula){$sheet->setCellValue($cols[$key].$row,$formula);}
    }
    $lastRow=6+count($context['bulletins']);$totalRow=$lastRow+1;
    $sheet->setCellValue($cols['contrat'].$totalRow,'TOTAL FACTURATION');
    foreach($cols as $key=>$col){if($key!=='contrat'){$sheet->setCellValue($col.$totalRow,'=SUM('.$col.'7:'.$col.$lastRow.')');}}
    $sheet->getStyle($cols['precarite'].'7:'.$cols['ttc'].$totalRow)->getNumberFormat()->setFormatCode('#,##0;[Red](#,##0);0');
    $sheet->getStyle($cols['precarite'].'7:'.$cols['ttc'].$totalRow)->getAlignment()->setHorizontal('right');
    $sheet->getStyle($cols['contrat'].$totalRow.':'.$cols['ttc'].$totalRow)->getFont()->setBold(true);
    $sheet->getStyle($cols['contrat'].$totalRow.':'.$cols['ttc'].$totalRow)->getBorders()->getTop()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
    $book->getProperties()->setCustomProperty('FacturationVersion',$context['numero_version']);
    $book->getProperties()->setCustomProperty('FacturationDateEffet',$context['date_effet']);
    $book->setActiveSheetIndex(0);
}
