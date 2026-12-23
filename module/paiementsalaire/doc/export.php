<?php
// Inclure le chargement automatique de Composer
//require '../vendor/autoload.php';
require_once '../../main.inc.php';

//Import des fichiers spreadsheet implementé par dolibarr
require_once DOL_DOCUMENT_ROOT.'/includes/phpoffice/phpspreadsheet/src/autoloader.php';
require_once DOL_DOCUMENT_ROOT.'/includes/Psr/autoloader.php';
require_once PHPEXCELNEW_PATH.'Spreadsheet.php';
// Importer les classes nécessaires de PhpSpreadsheet
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

// Créer un nouvel objet Spreadsheet
$spreadsheet = new Spreadsheet();
// Définir les propriétés du document
$spreadsheet->getProperties()->setCreator("Votre Nom")
                             ->setLastModifiedBy("Votre Nom")
                             ->setTitle("Document de Test Dolibarr")
                             ->setSubject("Document de Test Dolibarr")
                             ->setDescription("Document de test généré pour Dolibarr en utilisant PhpSpreadsheet.")
                             ->setKeywords("dolibarr php phpspreadsheet")
                             ->setCategory("Fichier de test");

// Définir la valeur de la cellule fusionnée
//global $mois, $annee, $nom_soc;
$mois= GETPOST("mois", "int");
$annee= GETPOST("annee", "int");
$id_societe= GETPOST("id_societe", "int");

// DEBUT AJOUT FACTURATION
require_once DOL_DOCUMENT_ROOT.'/custom/paiementsalaire/lib/facturation_export.lib.php';
try {
    $paieFacturationExportContexte = null;
    // La facturation est facultative, les contrôles d’accès restent obligatoires.
    if (!paieFacturationPeutLire($user)) {
        throw new RuntimeException('Vous n’avez pas le droit de consulter cet export.');
    }
    if ((int) $mois < 1 || (int) $mois > 13 || (int) $annee < 1900 || (int) $annee > 9999) {
        throw new InvalidArgumentException('Mois ou année de bulletin invalide.');
    }
    paieFacturationVerifierSociete($db, $user, (int) $conf->entity, (int) $id_societe);
    $paieFacturationVersions = paieFacturationVersions($db, (int) $conf->entity, (int) $id_societe);
    $paieFacturationVersionDemandee = (int) GETPOST('facturation_version', 'int');
    $paieFacturationDateBulletin = sprintf('%04d-%02d-01', (int) $annee, min((int) $mois, 12));
    // Sans configuration applicable au mois exporté, conserver l’export de paie seul.
    // Une version explicitement demandée reste contrôlée, afin de ne pas l’ignorer.
    if ($paieFacturationVersionDemandee > 0 || paieFacturationVersionAu($paieFacturationVersions, $paieFacturationDateBulletin) > 0) {
        $paieFacturationExportContexte = paieFacturationExportPreparer($db, $user, (int) $conf->entity,
            (int) $id_societe, (int) $mois, (int) $annee, $paieFacturationVersionDemandee);
    }
} catch (Throwable $paieFacturationErreur) {
    paieFacturationExportErreur($paieFacturationErreur, (int) $id_societe);
    exit;
}
// FIN AJOUT FACTURATION

$mois_tab = array(" Janvier "," Février "," Mars "," Avril "," Mai "," Juin "," Juillet "," Août "," Septembre "," Octobre "," Novembre "," Décembre ", " 13è Mois ");

if($mois != 12){
      $soc_sql = "SELECT nom FROM ".MAIN_DB_PREFIX."societe WHERE rowid=".$id_societe;
      $res_soc = $db->query($soc_sql);
      if($res_soc)
            $nom_soc = $db->fetch_object($res_soc)->nom;
}else{
      $soc_sql = "SELECT soc.nom, salp.afficher_regularisation_its FROM ".MAIN_DB_PREFIX."societe as soc";
      $soc_sql .= " LEFT JOIN ".MAIN_DB_PREFIX."salairepaie_societe as salp on soc.rowid = salp.fk_societe WHERE soc.rowid=".$id_societe;
      $res_soc = $db->query($soc_sql);
      if($res_soc)
            $obj_soc = $db->fetch_object($res_soc);
      $nom_soc = $obj_soc->nom;
      $affiche_reg_its = $obj_soc->afficher_regularisation_its;
}
// Ajouter des données
$sheet = $spreadsheet->getActiveSheet();
// Fusionner les cellules de A1 à B1
$sheet->mergeCells('A1:H3');
//$sheet->mergeCells('A1:A2');

$info = "ETAT DE SALAIRE DE".strtoupper($mois_tab[$mois-1]).$annee." DE ".strtoupper($nom_soc);
$sheet->setCellValue('A1', $info);
$sheet->getStyle('A1')->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
      

      // Appliquer du style à la cellule fusionnée (optionnel)
$sheet->getStyle('A1')->getFont()->setBold(true);
$sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
$sheet->getStyle('A1')->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);


// Renommer la feuille de calcul
$sheet->setTitle('Exemple');

$bulletin_sql = "SELECT * FROM ".MAIN_DB_PREFIX."bulletin WHERE annee=".$annee." AND mois=".$mois." AND fk_societe=".$id_societe;
      $bulletin_sql .= " ORDER BY rowid";
      $res_bulletin = $db->query($bulletin_sql);
        if($res_bulletin)
            if($db->num_rows($res_bulletin)>0){
            //Les titre des colonnes
            //Matricule
                  $sheet->setCellValue('A6', 'MATRICULE');
                  $sheet->getStyle('A6')->getFont()->setBold(true);

                  $colonne_courante = "A";

                  //Prénom
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'PRENOM');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //NOM
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'NOM');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Date rentrée
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'DATE RENTREE');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Catégorie
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'CATEGORIE');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Situation matrimoniale
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'SITUAT. MAT');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Fonction
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'FONCTION');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Banque
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'BANQUE');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Compte
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'N° COMPTE');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Jours Travaillé
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'JOURS TRAV.');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Taux
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'TAUX');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'SAL. BASE');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', 'SURSALAIRE');
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Prime d'Aciennete
                  $bulletin_sql_anc = "SELECT bul.rowid, bul_an.libelle FROM ".MAIN_DB_PREFIX."bulletin as bul";
                  $bulletin_sql_anc .= " LEFT JOIN ".MAIN_DB_PREFIX."bulletin_anciennete as bul_an ON bul.rowid=bul_an.fk_bulletin";
                  $bulletin_sql_anc .= " WHERE annee=".$annee." AND mois=".$mois." AND fk_societe=".$id_societe;
                  $res_bulletin_an = $db->query($bulletin_sql_anc);
                  $obj_bulletin_an = $db->fetch_object($res_bulletin_an);
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne.'6', strtoupper($obj_bulletin_an->libelle));
                  $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  
                  $numero_colonne = 6;
                  //Selection des primes
                  $array_id_pr = array();
                  $array_id_ind = array();
                  $array_id_pr_exc = array();
                  $array_id_hs = array();
                  $array_libelle_av = array();

                  $bulletin_sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."bulletin";
                  $bulletin_sql .= " WHERE annee=".$annee." AND mois=".$mois." AND fk_societe=".$id_societe;
                  $res_bulletin = $db->query($bulletin_sql);
                  if($res_bulletin){
                        $i = 0;
                        $num_all = $db->num_rows($res_bulletin);
                        while ($i < ($num_all)){
                              $obj_bulletin = $db->fetch_object($res_bulletin);
                              $bulletin_pr = "SELECT DISTINCT fk_prime, libelle FROM ".MAIN_DB_PREFIX."bulletin_prime WHERE fk_bulletin=".$obj_bulletin->rowid;
                              $j = 0;
                              $res = $db->query($bulletin_pr);
                              while($j< $db->num_rows($res)){
                                    $obj_bulletin_pr = $db->fetch_object($res);
                                    if(!in_array($obj_bulletin_pr->libelle, $array_id_pr)){
                                          $array_id_pr[] = $obj_bulletin_pr->libelle;
                                          //$sheet->insertNewColumnBefore('I', 9);
                                          $nextcolonne = getNextColumnName($colonne_courante);
                                          $sheet->setCellValue($nextcolonne.'6', strtoupper($obj_bulletin_pr->libelle));
                                          $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  
                                          $colonne_courante = $nextcolonne;
                                    }
                                    $j ++;
                              }
                              $i ++;
                        }
                  }
  
                  //Selection des indemnités
                  $bulletin_sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."bulletin";
                  $bulletin_sql .= " WHERE annee=".$annee." AND mois=".$mois." AND fk_societe=".$id_societe;
                  $res_bulletin = $db->query($bulletin_sql);
                  if($res_bulletin){
                        $i = 0;
                        $num_all = $db->num_rows($res_bulletin);
                        while ($i < ($num_all)){
                              $obj_bulletin = $db->fetch_object($res_bulletin);
                              $bulletin_ind = "SELECT DISTINCT fk_indemnite, libelle FROM ".MAIN_DB_PREFIX."bulletin_indemnite WHERE fk_bulletin=".$obj_bulletin->rowid;
                              $j = 0;
                              $res = $db->query($bulletin_ind);
                              while($j < $db->num_rows($res)){
                                    $obj_bulletin_ind = $db->fetch_object($res);
                                    if(!in_array($obj_bulletin_ind->libelle, $array_id_ind)){
                                          $array_id_ind[] = $obj_bulletin_ind->libelle;
                                          //$sheet->insertNewColumnBefore('I', 9);
                                          $nextcolonne = getNextColumnName($colonne_courante);
                                          $sheet->setCellValue($nextcolonne.'6', strtoupper($obj_bulletin_ind->libelle));
                                          $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  
                                          $colonne_courante = $nextcolonne;
                                    }
                                    $j ++;
                              }
                              $i ++;
                        }
                  }


                  //Primes exceptionnelle
                  $bulletin_sql_exc = "SELECT rowid FROM ".MAIN_DB_PREFIX."bulletin";
                  $bulletin_sql_exc .= " WHERE annee=".$annee." AND mois=".$mois." AND fk_societe=".$id_societe;
                  $res_bulletin_exc = $db->query($bulletin_sql_exc);
                  if($res_bulletin_exc){
                        $i = 0;
                        $num_all = $db->num_rows($res_bulletin_exc);
                        while ($i < ($num_all)){
                              $obj_bulletin_exc = $db->fetch_object($res_bulletin_exc);
                              $bulletin_exc_pr = "SELECT DISTINCT fk_prime, libelle FROM ".MAIN_DB_PREFIX."bulletin_prime_exceptionnelle WHERE fk_bulletin=".$obj_bulletin_exc->rowid;
                              $res_pr_ex = $db->query($bulletin_exc_pr);
                              $num_ex = $db->num_rows($res_pr_ex);
                              $a = 0;
                              while ($a < $num_ex) {
                                    $obj_bulletin_pr_exc = $db->fetch_object($res_pr_ex);
                                    if(!in_array($obj_bulletin_pr_exc->libelle, $array_id_pr_exc)){
                                          $array_id_pr_exc[] = $obj_bulletin_pr_exc->libelle;
                                          //$sheet->insertNewColumnBefore('I', 9);
                                          $nextcolonne = getNextColumnName($colonne_courante);
                                          $sheet->setCellValue($nextcolonne.'6', strtoupper($obj_bulletin_pr_exc->libelle));
                                          $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  

                                          $colonne_courante = $nextcolonne;
                                    }
                                    $a ++;
                              }
                              $i ++;
                        }
                  }
                  
                  //Heures sup
                  $bulletin_sql_hs = "SELECT rowid FROM ".MAIN_DB_PREFIX."bulletin";
                  $bulletin_sql_hs .= " WHERE annee=".$annee." AND mois=".$mois." AND fk_societe=".$id_societe;
                  $res_bulletin_hs = $db->query($bulletin_sql_hs);
                  if($res_bulletin_hs){
                        $i = 0;
                        $num_all = $db->num_rows($res_bulletin_hs);
                        while ($i < ($num_all)){
                              $obj_bulletin_hs = $db->fetch_object($res_bulletin_hs);
                              $bulletin_hs = "SELECT DISTINCT fk_heur_sup, libelle FROM ".MAIN_DB_PREFIX."bulletin_heure_sup WHERE fk_bulletin=".$obj_bulletin_hs->rowid;
                              
                              if($db->num_rows($db->query($bulletin_hs))>0){
                                    $obj_bulletin_heure_sup = $db->fetch_object($db->query($bulletin_hs));
                                    if(!in_array($obj_bulletin_heure_sup->libelle, $array_id_hs)){
                                          $array_id_hs[] = $obj_bulletin_heure_sup->libelle;

                                          $hs_sql = "SELECT taux, commentaire FROM ".MAIN_DB_PREFIX."heure_sup WHERE rowid=".$obj_bulletin_heure_sup->fk_heur_sup;
                                          $type_sal_heure_sup = $db->query($hs_sql);
                                          $obj_sal_heure_sup = $db->fetch_object($sal_heure_sup);

                                          //$sheet->insertNewColumnBefore('I', 9);
                                          //Nombre d'heure sup
                                          $nextcolonne = getNextColumnName($colonne_courante);
                                          $sheet->setCellValue($nextcolonne.'6', "Nombre HS à ".$obj_sal_heure_sup->taux);
                                          $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  
                                          $colonne_courante = $nextcolonne;

                                          //Montant heure sup
                                          $nextcolonne = getNextColumnName($colonne_courante);
                                          $sheet->setCellValue($nextcolonne.'6', "Montant HS à ".$obj_sal_heure_sup->taux);
                                          $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                  
                                          $colonne_courante = $nextcolonne;
                                    }
                              }
                              $i ++;
                        }
                  }
                  
                  //Salaire brut
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "SAL. BRUT");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Salaire brut Cotisable
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "SAL. COTIS");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Salaire brut Imp
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "SAL. IMP.");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //INPS SALARIALE
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "INPS SAL.");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //INPS PATRONALE
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "INPS PATRO.");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //ITS
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "ITS.");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //AMO
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "AMO SAL.");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //AMO Patronale
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "AMO PATRO.");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Base CFE
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "BASE CFE");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Montant CFE
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "MONTANT CFE.");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Base TL
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "BASE TL.");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Montant TL
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "MONTANT TL.");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Salaire net
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "SALAIRE NET");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;


                  //Liste des avance
                  $bulletin_sql_av = "SELECT rowid FROM ".MAIN_DB_PREFIX."bulletin";
                  $bulletin_sql_av .= " WHERE annee=".$annee." AND mois=".$mois." AND fk_societe=".$id_societe;
                  $res_bulletin_av = $db->query($bulletin_sql_av);
                  if($res_bulletin_av){
                        while ($obj_bulletinav = $db->fetch_object($res_bulletin_av)){
                              $bulletin_av_sql = "SELECT libelle FROM ".MAIN_DB_PREFIX."bulletin_avance WHERE fk_bulletin=".$obj_bulletinav->rowid;
                              $res_avance_bul = $db->query($bulletin_av_sql);
                              while ($obj_bulletin_av = $db->fetch_object($res_avance_bul)) {
                                    if(!in_array($obj_bulletin_av->libelle, $array_libelle_av)){
                                          $array_libelle_av[] = $obj_bulletin_av->libelle;
                                          //$sheet->insertNewColumnBefore('I', 9);
                                                $nextcolonne = getNextColumnName($colonne_courante);
                                                $sheet->setCellValue($nextcolonne.'6', strtoupper($obj_bulletin_av->libelle));
                                                $sheet->getStyle($nextcolonne.'6')->getFont()->setBold(true);
                        

                                                $colonne_courante = $nextcolonne;
                                    }
                              }
                        }
                  }

                  //Total des avances
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "TOTAL AVANCE");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Salaire net
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "NET PAYE");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  //Cout Total
                  $nextcolonne = getNextColumnName($colonne_courante);
                  $sheet->setCellValue($nextcolonne."6", "COUT");
                  $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                  $colonne_courante = $nextcolonne;

                  if($mois == 12 && $affiche_reg_its == 1){
                        //salaires bruts
                        $nextcolonne = getNextColumnName($colonne_courante);
                        $sheet->setCellValue($nextcolonne."6", "Mt salaire et autres retrib.Brut");
                        $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                        $colonne_courante = $nextcolonne;

                        //retraites
                        $nextcolonne = getNextColumnName($colonne_courante);
                        $sheet->setCellValue($nextcolonne."6", "Retraite");
                        $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                        $colonne_courante = $nextcolonne;

                        //Allocations & Indem. non Imposables
                        $nextcolonne = getNextColumnName($colonne_courante);
                        $sheet->setCellValue($nextcolonne."6", "Allocations & Indem. non Imposables");
                        $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                        $colonne_courante = $nextcolonne;

                        //Montages réel   Avantages   En Nature
                        $nextcolonne = getNextColumnName($colonne_courante);
                        $sheet->setCellValue($nextcolonne."6", "Montages réel Avantages En Nature");
                        $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                        $colonne_courante = $nextcolonne;

                        //Base Imposition
                        $nextcolonne = getNextColumnName($colonne_courante);
                        $sheet->setCellValue($nextcolonne."6", "Base Imposition");
                        $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                        $colonne_courante = $nextcolonne;

                        //Impôt Retenu
                        $nextcolonne = getNextColumnName($colonne_courante);
                        $sheet->setCellValue($nextcolonne."6", "Impôt Retenu");
                        $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                        $colonne_courante = $nextcolonne;

                        //Impôt Calculé
                        $nextcolonne = getNextColumnName($colonne_courante);
                        $sheet->setCellValue($nextcolonne."6", "Impôt Calculé");
                        $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                        $colonne_courante = $nextcolonne;

                        //Solde Impôt
                        $nextcolonne = getNextColumnName($colonne_courante);
                        $sheet->setCellValue($nextcolonne."6", "Solde Impôt");
                        $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                        $colonne_courante = $nextcolonne;

                        //Nbre mois
                        $nextcolonne = getNextColumnName($colonne_courante);
                        $sheet->setCellValue($nextcolonne."6", "Nbre mois");
                        $sheet->getStyle($nextcolonne."6")->getFont()->setBold(true);
                        $colonne_courante = $nextcolonne;
                  }



//--------------------------------------------------------------------
            //Affichage des valeurs
            $numero_ligne = 7;
            $bulletin_sql = "SELECT * FROM ".MAIN_DB_PREFIX."bulletin WHERE annee=".$annee." AND mois=".$mois." AND fk_societe=".$id_societe;
            $bulletin_sql .= " ORDER BY rowid";
            $res_bulletin = $db->query($bulletin_sql);
                  if($res_bulletin){
                        $num_all = $db->num_rows($res_bulletin);
                        while ($obj_bulletin = $db->fetch_object($res_bulletin)){
                              $cout = 0;
                        //Objet Utilisateur
                              //Ajout d'une nouvelle ligne
                              $sheet->insertNewRowBefore($numero_ligne+2, $numero_ligne);

                              //Matricule
                              $sheet->setCellValue('A'.$numero_ligne, $obj_bulletin->matricule);

                              $colonne_courante = "A";
                              //Ajout du nom et prénom
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin->prenom);
                              $colonne_courante = $nextcolonne;
                                

                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin->nom);
                              $colonne_courante = $nextcolonne;

                              //Date rentrée
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin->date_embauche);
                              $colonne_courante = $nextcolonne;

                              //Ajout de la catégorie
                              $categ = $obj_bulletin->categorie;
                              if(!empty($obj_bulletin->echelon) && $obj_bulletin->echelon != 'N/A')
                                    $categ .= '->'.$obj_bulletin->echelon;
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $categ);
                              $colonne_courante = $nextcolonne;


                              //Ajout la situation familiale
                              $stuati_fa = $obj_bulletin->situation_familiale.' '.$obj_bulletin->nombre_enfant.' '.$obj_bulletin->nombre_enfant_hand;
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $stuati_fa);
                              $colonne_courante = $nextcolonne;

                              //Fonction
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin->fonction);
                              $colonne_courante = $nextcolonne;

                              //Banque
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin->banque);
                              $colonne_courante = $nextcolonne;

                              //Compte
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin->compte);
                              $colonne_courante = $nextcolonne;


                              //Ajout nombre du nombre de jours travaillés
                              $salSql = "SELECT jour FROM ".MAIN_DB_PREFIX."salarie_nombre_jour_travaille where annee=".$annee." AND mois=".$mois." AND fk_salarie=".$obj_bulletin->fk_salarie;
                              $result = $db->query($salSql);
                              $nb_jours = $db->fetch_object($result)->jour;
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $nb_jours);
                              $colonne_courante = $nextcolonne;

                              //Pourcentage des par montant par mois
                              $taux = 100;
                              if($mois != 13)
                                    $nb_total_jour = cal_days_in_month(CAL_GREGORIAN, $mois, $annee);
                              else $nb_total_jour = 30;
                              if($nb_jours != $nb_total_jour){
                                    $taux = round(($nb_jours * 100)/$nb_total_jour, 2);
                              }
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $taux.'%');
                              $colonne_courante = $nextcolonne;

                              //Ajout du salaire de base
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin->salaire_base);
                              $colonne_courante = $nextcolonne;

                              //Ajout du sursalaire
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin->sursalaire);
                              $colonne_courante = $nextcolonne;

                              //Ajout de l'ancienneté
                              $bulletin_sql_anc = "SELECT taux FROM ".MAIN_DB_PREFIX."bulletin_anciennete WHERE fk_bulletin=".$obj_bulletin->rowid;
                              $res_bulletin_an = $db->query($bulletin_sql_anc);
                              $obj_bulletin_an = $db->fetch_object($res_bulletin_an);
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round(($obj_bulletin->salaire_base*$obj_bulletin_an->taux)/100));
                              $colonne_courante = $nextcolonne;


                              //Ajout des primes
                              for ($j=0; $j < count($array_id_pr); $j++) { 
                                    $bulletin_pr = "SELECT montant FROM ".MAIN_DB_PREFIX."bulletin_prime WHERE fk_bulletin=".$obj_bulletin->rowid." AND libelle='".$array_id_pr[$j]."'";
                                    if($db->num_rows($db->query($bulletin_pr))>0){//Si le salarié a cette prime
                                          $obj_bulletin_pr = $db->fetch_object($db->query($bulletin_pr));
                                          //$sheet->insertNewColumnBefore('I', 9);
                                          $nextcolonne = getNextColumnName($colonne_courante);
                                          $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin_pr->montant);
                                          $colonne_courante = $nextcolonne;  
                                    }else{
                                          $nextcolonne = getNextColumnName($colonne_courante);
                                          $sheet->setCellValue($nextcolonne.$numero_ligne, 0);
                                          $colonne_courante = $nextcolonne;
                                    }
                              }

                              //Ajout des Indemnités
                              //$colonne_courante est déjà définie
                              for ($j=0; $j < count($array_id_ind); $j++) { 
                                    $bulletin_ind = "SELECT montant FROM ".MAIN_DB_PREFIX."bulletin_indemnite WHERE fk_bulletin=".$obj_bulletin->rowid." AND libelle='".$array_id_ind[$j]."'";
                                    if($db->num_rows($db->query($bulletin_ind))>0){
                                          $obj_bulletin_ind = $db->fetch_object($db->query($bulletin_ind));
                                          //$sheet->insertNewColumnBefore('I', 9);
                                          $nextcolonne = getNextColumnName($colonne_courante);
                                          $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin_ind->montant);
                                          $colonne_courante = $nextcolonne;  
                                    }else{
                                          $nextcolonne = getNextColumnName($colonne_courante);
                                          $sheet->setCellValue($nextcolonne.$numero_ligne, 0);
                                          $colonne_courante = $nextcolonne;
                                    }
                              }

                              //Primes exceptionnelles
                              for ($j=0; $j < count($array_id_pr_exc); $j++) { 
                                    $bulletin_pr_exc = "SELECT montant FROM ".MAIN_DB_PREFIX."bulletin_prime_exceptionnelle WHERE fk_bulletin=".$obj_bulletin->rowid." AND libelle='".$array_id_pr_exc[$j]."'";
                                    if($db->num_rows($db->query($bulletin_pr_exc))>0){//Si le salarié a cette prime
                                          $obj_bulletin_pr_exc = $db->fetch_object($db->query($bulletin_pr_exc));
                                          //$sheet->insertNewColumnBefore('I', 9);
                                          $nextcolonne = getNextColumnName($colonne_courante);
                                          $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin_pr_exc->montant);
                                          $colonne_courante = $nextcolonne;  
                                    }else{
                                          $nextcolonne = getNextColumnName($colonne_courante);
                                          $sheet->setCellValue($nextcolonne.$numero_ligne, 0);
                                          $colonne_courante = $nextcolonne;
                                    }
                              }

                        //Heure sup
                        $montant_hs = 0;
                        for ($j=0; $j < count($array_id_hs); $j++) { 
                              $bulletin_hs = "SELECT nombre_heure_sup, montant FROM ".MAIN_DB_PREFIX."bulletin_heure_sup WHERE fk_bulletin=".$obj_bulletin->rowid." AND libelle='".$array_id_hs[$j]."'";
                              $obj_bulletin_hs = $db->fetch_object($db->query($bulletin_hs));
                              $montant_hs += $obj_bulletin_hs->montant;

                              //nombre d'heure sup
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $obj_bulletin_hs->nombre_heure_sup?:0);
                              $colonne_courante = $nextcolonne;

                              //Montant heure sup
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, $montant_hs);
                              $colonne_courante = $nextcolonne;  
                              
                        }
                              

                              //Salaire brut
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin->salaire_brut));
                              $colonne_courante = $nextcolonne;

                              $cout += $obj_bulletin->salaire_brut;

                              //Salaire brut cotisable
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin->salaire_brut_cotisable));
                              $colonne_courante = $nextcolonne;

                              //Salaire brut imposable
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin->salaire_brut_imposable));
                              $colonne_courante = $nextcolonne;

                              //Montant des cotisation salariale
                              $bulletin_cotis_sal = "SELECT SUM(montant_employe) as inps_sal FROM ".MAIN_DB_PREFIX."bulletin_cotisation WHERE fk_bulletin=".$obj_bulletin->rowid." AND fk_cotisation<>6";
                              $obj_bulletin_cotis = $db->fetch_object($db->query($bulletin_cotis_sal));
                              
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin_cotis->inps_sal));
                              $colonne_courante = $nextcolonne;
                              
                              //Montant des cotisation patronale
                              $bulletin_cotis_patr = "SELECT SUM(montant_employeur) as inps_patro FROM ".MAIN_DB_PREFIX."bulletin_cotisation WHERE fk_bulletin=".$obj_bulletin->rowid." AND fk_cotisation<>6";
                              $obj_bulletin_cotis = $db->fetch_object($db->query($bulletin_cotis_patr));

                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin_cotis->inps_patro));
                              $colonne_courante = $nextcolonne;
                              $cout += $obj_bulletin_cotis->inps_patro;

                              //Montant des impôt I.T.S
                              $bulletin_taxe = "SELECT montant as montant_imp FROM ".MAIN_DB_PREFIX."bulletin_taxe WHERE fk_bulletin=".$obj_bulletin->rowid;
                              $obj_bulletin_imp = $db->fetch_object($db->query($bulletin_taxe));
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin_imp->montant_imp));
                              $colonne_courante = $nextcolonne;

                              //AMO salariale
                              $bulletin_cotis_sal = "SELECT SUM(montant_employe) as inps_sal FROM ".MAIN_DB_PREFIX."bulletin_cotisation WHERE fk_bulletin=".$obj_bulletin->rowid." AND fk_cotisation=6";
                              $obj_bulletin_cotis = $db->fetch_object($db->query($bulletin_cotis_sal));
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin_cotis->inps_sal));
                              $colonne_courante = $nextcolonne;

                              //AMO patronale
                              $bulletin_cotis_patr = "SELECT SUM(montant_employeur) as inps_patro FROM ".MAIN_DB_PREFIX."bulletin_cotisation WHERE fk_bulletin=".$obj_bulletin->rowid." AND fk_cotisation=6";
                              $obj_bulletin_cotis = $db->fetch_object($db->query($bulletin_cotis_patr));
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin_cotis->inps_patro));
                              $colonne_courante = $nextcolonne;
                              $cout += $obj_bulletin_cotis->inps_patro;

                              //Base CFE
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin->salaire_brut));
                              $colonne_courante = $nextcolonne;

                              //Montant CFE
                              $bulletin_cfe = "SELECT montant_employeur as montant_cfe FROM ".MAIN_DB_PREFIX."bulletin_taxe2 WHERE taux_employeur=3.5 AND fk_bulletin=".$obj_bulletin->rowid;
                              $obj_bulletin_cfe = $db->fetch_object($db->query($bulletin_cfe));
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin_cfe->montant_cfe));
                              $colonne_courante = $nextcolonne;

                              $cout += $obj_bulletin_cfe->montant_cfe;

                              //Base TL
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin->salaire_brut));
                              $colonne_courante = $nextcolonne;

                              //Montant TL
                              $bulletin_tl = "SELECT montant_employeur as montant_tl FROM ".MAIN_DB_PREFIX."bulletin_taxe2 WHERE taux_employeur=1 AND fk_bulletin=".$obj_bulletin->rowid;
                              $obj_bulletin_tl = $db->fetch_object($db->query($bulletin_tl));
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin_tl->montant_tl));
                              $colonne_courante = $nextcolonne;

                              $cout += $obj_bulletin_tl->montant_tl;

                              //Salaire Net
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin->net_payer));
                              $colonne_courante = $nextcolonne;
                              
                              //Valeurs des avance
                              $total_av = 0;
                              for ($j=0; $j < count($array_libelle_av); $j++) { 
                                    $bulletin_av_sql = "SELECT SUM(montant) as mont FROM ".MAIN_DB_PREFIX."bulletin_avance WHERE fk_bulletin=".$obj_bulletin->rowid." AND libelle='".$array_libelle_av[$j]."'";
                                    $res_avance_bul = $db->query($bulletin_av_sql);
                                    $montant = 0;
                                    if ($obj_bulletin_av = $db->fetch_object($res_avance_bul)) {
                                          $montant = $obj_bulletin_av->mont;
                                          $total_av += $montant;
                                    }

                                    $nextcolonne = getNextColumnName($colonne_courante);
                                    $sheet->setCellValue($nextcolonne.$numero_ligne, $montant);
                                    $colonne_courante = $nextcolonne;
                              }
                              
                              //Montant Avance                              
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($total_av));
                              $colonne_courante = $nextcolonne;

                              //Net à payer
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($obj_bulletin->net_payer - $total_av));
                              $colonne_courante = $nextcolonne;

                              //Cout total
                              $nextcolonne = getNextColumnName($colonne_courante);
                              $sheet->setCellValue($nextcolonne.$numero_ligne, round($cout));
                              $colonne_courante = $nextcolonne;

                              if($mois == 12 && $affiche_reg_its == 1){
                                    $sql_reg = "SELECT * FROM ".MAIN_DB_PREFIX."bulletin_regularisation_its";
                                    $sql_reg .= " WHERE fk_salarie = ".$obj_bulletin->fk_salarie." AND annee = ".$annee." AND mois = 12";

                                    $res = $db->query($sql_reg);
                                    if($res) 
                                          $article29_obj = $db->fetch_object($res);

                                    //somme_brut_annuel
                                    $nextcolonne = getNextColumnName($colonne_courante);
                                    $sheet->setCellValue($nextcolonne.$numero_ligne, round($article29_obj->somme_brut_annuel));
                                    $colonne_courante = $nextcolonne;

                                    //somme_retraite
                                    $nextcolonne = getNextColumnName($colonne_courante);
                                    $sheet->setCellValue($nextcolonne.$numero_ligne, round($article29_obj->somme_retraite));
                                    $colonne_courante = $nextcolonne;

                                    //prime_indemnite_non_imposable
                                    $nextcolonne = getNextColumnName($colonne_courante);
                                    $sheet->setCellValue($nextcolonne.$numero_ligne, round($article29_obj->prime_indemnite_non_imposable));
                                    $colonne_courante = $nextcolonne;

                                    //avantage_nature
                                    $nextcolonne = getNextColumnName($colonne_courante);
                                    $sheet->setCellValue($nextcolonne.$numero_ligne, round($article29_obj->avantage_nature));
                                    $colonne_courante = $nextcolonne;

                                    //somme_brut_imposable_annuel
                                    $nextcolonne = getNextColumnName($colonne_courante);
                                    $sheet->setCellValue($nextcolonne.$numero_ligne, round($article29_obj->somme_brut_imposable_annuel));
                                    $colonne_courante = $nextcolonne;

                                    //somme_its_mois
                                    $nextcolonne = getNextColumnName($colonne_courante);
                                    $sheet->setCellValue($nextcolonne.$numero_ligne, round($article29_obj->somme_its_mois));
                                    $colonne_courante = $nextcolonne;

                                    //its_annuel
                                    $nextcolonne = getNextColumnName($colonne_courante);
                                    $sheet->setCellValue($nextcolonne.$numero_ligne, round($article29_obj->its_annuel));
                                    $colonne_courante = $nextcolonne;

                                    //difference
                                    $nextcolonne = getNextColumnName($colonne_courante);
                                    $sheet->setCellValue($nextcolonne.$numero_ligne, round($article29_obj->difference));
                                    $colonne_courante = $nextcolonne;

                                    //nb_mois
                                    $nextcolonne = getNextColumnName($colonne_courante);
                                    $sheet->setCellValue($nextcolonne.$numero_ligne, round($article29_obj->nb_mois));
                                    $colonne_courante = $nextcolonne;
                              }

                              $numero_ligne ++;
                        }
                  }
     /* $salSql = "SELECT jour FROM ".MAIN_DB_PREFIX."salarie_nombre_jour_travaille where annee=".$annee." AND mois=".$mois." AND fk_salarie=".$obj_salarie->rowid;
    $result = $db->query($salSql);
    $nb_jours = $db->fetch_object($result)->jour;

    $bulletin_anc_sql = "SELECT * FROM ".MAIN_DB_PREFIX."bulletin_anciennete WHERE fk_bulletin=".$obj_bulletin->rowid;
      $res_bulletin_anc = $db->query($bulletin_anc_sql);
      $obj_bulletin_anc = $db->fetch_object($res_bulletin_anc);
      
      $pdf->SetLeftMargin(13);
      $y = $pdf->GetY() + 6;
      $pdf->SetY($y);
      $pdf->Cell(30,4, utf8_decode($obj_bulletin_anc->libelle),0,0,'L');
      
      $pdf->SetLeftMargin(63);
      $pdf->Cell(20,4, utf8_decode($obj_bulletin_anc->taux."%"),0,0,'R');

      $pdf->SetLeftMargin(83);
      $pdf->Cell(20,4, utf8_decode(apres_virgule($db, $id_societe, $obj_bulletin->salaire_base, 2)),0,0,'R');
*/
}else{
      $sheet->mergeCells('A7:H8');
      $sheet->setCellValue('A7', "Aucune information Disponible");

}

$mois= GETPOST("mois", "int");
$annee= GETPOST("annee", "int");
$id_societe= GETPOST("id_societe", "int");


// DEBUT AJOUT FACTURATION
try {
    if ($paieFacturationExportContexte !== null) {
        paieFacturationExportAjouterColonnes($spreadsheet, $paieFacturationExportContexte);
    }
} catch (Throwable $paieFacturationErreur) {
    paieFacturationExportErreur($paieFacturationErreur, (int) $id_societe);
    exit;
}
// FIN AJOUT FACTURATION
//Enregistrement dans les log || Traçabilité
$sql_select = "SELECT firstname, lastname FROM ".MAIN_DB_PREFIX."user WHERE rowid=".$user->id;
$obj = $db->fetch_object($db->query($sql_select));

//On garde la trace de l'action
$action_effectue = "Exportation des états de salaire de la société ".$nom_soc." du mois de ".$mois_tab[$mois - 1]." ".$annee." dans société Salaire";
$sql_log = 'INSERT INTO '.MAIN_DB_PREFIX.'log (fk_user, nom, prenom, quand, action_effectue, object_concerne)';
$sql_log .= ' VALUES('.$user->id.', "'.$obj->lastname.'","'.$obj->firstname.'",now(),"'.$action_effectue.'","Exportation")';
$db->query($sql_log);

// Envoyer le fichier au navigateur
$filename = $nom_soc."_".$mois_tab[$mois-1]."_".$annee.'_'.gmdate('D_d_M_Y_H:i:s'); //le nom du fichier
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="'.$filename.'.xlsx"');
header('Cache-Control: max-age=0');
header('Cache-Control: max-age=1');
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT'); // Date in the past
header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT'); // Always modified
header('Cache-Control: cache, must-revalidate'); // HTTP/1.1
header('Pragma: public'); // HTTP/1.0

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');


function getNextColumnName($currentColumnName) {
      // Convertir le nom de la colonne en index de colonne
      $currentColumnIndex = Coordinate::columnIndexFromString($currentColumnName);
      
      // Obtenir l'index de la colonne suivante
      $nextColumnIndex = $currentColumnIndex + 1;
      
      // Convertir l'index de la colonne suivante en nom de colonne
      $nextColumnName = Coordinate::stringFromColumnIndex($nextColumnIndex);
      
      return $nextColumnName;
  }