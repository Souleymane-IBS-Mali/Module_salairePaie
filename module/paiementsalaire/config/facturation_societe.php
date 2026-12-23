<?php
require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/custom/paiementsalaire/lib/paiementsalaire.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/paiementsalaire/lib/facturation.lib.php';

$id_societe = GETPOST('id_societe', 'int');
$action = GETPOST('action', 'alpha');
// Cette page ne dépend plus d'un onglet ni d'une convention passée dans l'URL.
if (!in_array($action, array('liste', 'configurer', 'edit', 'save'), true)) {
    $action = $id_societe > 0 ? 'configurer' : 'liste';
}
$societes = array();
$message = '';
$erreur = '';
$obj_soc = null;
$types = array();
$versions = array();
$rules = array();
$saisie = array();
$parametresDisponibles = false;
$numeroVersion = (int) GETPOST('version', 'int');
$derniereVersion = 0;
$dateEffet = date('Y-m-01');
$entityFacturation = (int) $conf->entity;
$urlListeFacturation = 'facturation_societe.php?mainmenu=paiementsalaire&leftmenu=reglage&action=liste';
$urlFacturation = 'facturation_societe.php?mainmenu=paiementsalaire&leftmenu=reglage&id_societe='.(int) $id_societe;

if (!paieFacturationPeutLire($user)) {
    accessforbidden();
    exit;
}
$peutEcrire = paieFacturationPeutEcrire($user);
if (!isset($_SESSION['paiementsalaire_facturation_csrf'])) {
    $_SESSION['paiementsalaire_facturation_csrf'] = bin2hex(random_bytes(32));
}

try {
    if ($action === 'liste') {
        $societes = paieFacturationSocietesAccessibles($db, $user, $entityFacturation);
    } else {
        $obj_soc = paieFacturationVerifierSociete($db, $user, $entityFacturation, $id_societe);
        $types = paieFacturationTypes($db);
        $versions = paieFacturationVersions($db, $entityFacturation, $id_societe);
        $derniereVersion = paieFacturationDerniereVersion($versions);
        if ($numeroVersion > 0) {
            $trouveVersion = false;
            foreach ($versions as $v) {
                if ((int) $v->numero_version === $numeroVersion) { $trouveVersion = true; break; }
            }
            if (!$trouveVersion) {
                throw new InvalidArgumentException('Cette version n’existe pas pour la société sélectionnée.');
            }
        } else {
            $numeroVersion = paieFacturationVersionAu($versions, date('Y-m-d'));
            // Si toutes les configurations sont futures, afficher la plus proche en le signalant.
            if (!$numeroVersion && $versions) {
                $future = end($versions);
                $numeroVersion = paieFacturationVersionAu($versions, substr($future->date_effet, 0, 10));
            }
        }
        $rules = paieFacturationChargerVersion($db, $entityFacturation, $id_societe, $numeroVersion);
        if ($rules) {
            $first = reset($rules);
            $dateEffet = substr($first['date_effet'], 0, 10);
        }
        foreach ($types as $type) {
            if (!isset($rules[(int) $type->rowid])) {
                // Propositions uniquement : elles ne sont pas enregistrées à l'ouverture de la page.
                $rules[(int) $type->rowid] = paieFacturationDefaut((int) $type->rowid);
                // Un contrat ajouté après une version ne doit pas devenir configuré implicitement.
                if ($numeroVersion > 0) { $rules[(int) $type->rowid]['configure'] = 0; }
            }
        }
        $parametresDisponibles = true;
        if ($action === 'save') {
            if (!$peutEcrire) {
                throw new RuntimeException('Vous n’avez pas le droit de modifier les paramètres de cette société.');
            }
            if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new RuntimeException('L’enregistrement doit être envoyé depuis le formulaire.');
            }
            $csrf = GETPOST('token_facturation', 'alphanohtml');
            if (!is_string($csrf) || !hash_equals($_SESSION['paiementsalaire_facturation_csrf'], $csrf)) {
                throw new RuntimeException('Session expirée ou formulaire invalide. Rechargez la page.');
            }
            foreach (array_merge(paieFacturationChampsChoix(), paieFacturationChampsTaux()) as $champ) {
                $val = GETPOST($champ, 'array');
                $saisie[$champ] = is_array($val) ? $val : array();
            }
            $periode = GETPOST('periode_effet', 'alphanohtml');
            $dateEffet = paieFacturationDateEffet($periode);
            $nouveauxReglages = paieFacturationSaisie($types, $saisie);
            $nouvelleVersion = paieFacturationEnregistrer($db, $user, $entityFacturation, $id_societe, $dateEffet,
                (int) GETPOST('expected_version', 'int'), $nouveauxReglages, $types);
            setEventMessages('Paramètres de facturation enregistrés : version '.$nouvelleVersion.'.', null, 'mesgs');
            header('Location: '.$urlFacturation.'&version='.$nouvelleVersion);
            exit;
        }
    }
} catch (Throwable $e) {
    $erreur = $e->getMessage();
    if ($action === 'save') { $action = 'edit'; }
}
$edition = $peutEcrire && $action === 'edit';

// Page autonome : liste des sociétés, puis configuration de la société sélectionnée.
llxHeader('', 'Paiement | Salaire');

if ($action === 'liste') {
    print load_fiche_titre($langs->trans('Facturation : liste des sociétés'), '', '');
    print '<div style="text-align:right; margin-bottom:14px;"><a href="./reglages.php?mainmenu=paiementsalaire&amp;leftmenu=reglage">Retour aux réglages</a></div>';
    if ($erreur !== '') {
        print '<div class="error">'.paieFacturationH($erreur).'</div>';
    } else {
        print '<p>Cliquez sur une société pour consulter et modifier ses paramètres de facturation.</p>';
        print '<div class="div-table-responsive"><table class="tagtable liste centpercent">';
        print '<thead><tr class="liste_titre"><th>Société</th><th>Configuration de facturation</th></tr></thead><tbody>';
        foreach ($societes as $societe) {
            $lien = 'facturation_societe.php?mainmenu=paiementsalaire&leftmenu=reglage&action=configurer&id_societe='.(int) $societe->rowid;
            print '<tr class="oddeven"><td><a href="'.paieFacturationH($lien).'">'.paieFacturationH($societe->nom).'</a>';
            if (!empty($societe->name_alias)) {
                print ' <span class="opacitymedium">('.paieFacturationH($societe->name_alias).')</span>';
            }
            print '</td><td><a class="button" href="'.paieFacturationH($lien).'">'.($peutEcrire ? 'Configurer' : 'Consulter').'</a></td></tr>';
        }
        if (!$societes) {
            print '<tr><td colspan="2">Aucune société de paie accessible.</td></tr>';
        }
        print '</tbody></table></div>';
    }
} else {
    //print load_fiche_titre($langs->trans('Configuration de la facturation'), '', '');
        print '<div style="text-align:right; margin-bottom:14px;"><a href="./facturation_societe.php?mainmenu=paiementsalaire&amp;leftmenu=reglage&action=liste">Retour à la liste</a></div>';
    if ($obj_soc) {
        print '<h1>Configurer la facturation de <mark>'.paieFacturationH($obj_soc->nom).'</mark></h1>';
    }
    //----------------------------------------------------------------------------------------------------------------------------------------
    print '<div id="facturation-contenu">';
    print '<style>
    #facturation-contenu {margin-top:20px; max-width:1150px;}
    #facturation-contenu .fct-barre {display:flex; gap:14px; align-items:center; flex-wrap:wrap; margin:16px 0;}
    #facturation-contenu .fct-carte {border:1px solid #ddd; border-radius:5px; margin:16px 0; padding:16px;}
    #facturation-contenu .fct-carte h3 {margin:0 0 10px;}
    #facturation-contenu .fct-table-wrap {overflow-x:auto; max-width:100%;}
    #facturation-contenu .fct-table {width:100%; min-width:600px; border-collapse:collapse; margin:12px 0;}
    #facturation-contenu .fct-table th, #facturation-contenu .fct-table td {padding:9px; border-bottom:1px solid #ddd;}
    #facturation-contenu .fct-table th {text-align:left;}
    #facturation-contenu .fct-table td.fct-choix, #facturation-contenu .fct-table th.fct-choix {text-align:center;}
    #facturation-contenu .fct-taux {width:105px; max-width:100%;}
    #facturation-contenu .fct-mentions {line-height:1.5; margin:10px 0;}
    #facturation-contenu input:disabled {opacity:1;}
    </style>';
    print '<hr>';
    if ($erreur !== '') {
        print '<div class="error">'.paieFacturationH($erreur).'</div>';
    }
    if (!$obj_soc || !$types || !$parametresDisponibles) {
        if (!$erreur) { print '<div class="warning">Aucun type de contrat n’est défini dans le module.</div>'; }
    } else {
        //print '<p class="fct-mentions">Les réglages ci-dessous concernent uniquement <strong>'.paieFacturationH($obj_soc->nom).'</strong>. '
           // .'Les types de contrat proviennent de votre table type_contrat : CDD = 1, CDI = 2.</p>';
        if (!$numeroVersion) {
            //print '<div class="warning">Aucune configuration enregistrée. Les taux du modèle sont proposés ; renseignez les honoraires en fonction des types de contrat disponible.</div>';
        } elseif ($dateEffet > date('Y-m-d')) {
            print '<div class="warning">Cette configuration prend effet à partir du '.paieFacturationH(substr($dateEffet, 0, 7)).'. Elle n’est pas encore applicable.</div>';
        }
        if ($versions) {
            print '<form method="get" action="facturation_societe.php" class="fct-barre">';
            print '<input type="hidden" name="mainmenu" value="paiementsalaire"><input type="hidden" name="leftmenu" value="reglage">';
            print '<input type="hidden" name="id_societe" value="'.(int) $id_societe.'"><input type="hidden" name="action" value="configurer">';
            print '<label for="fct-version">Configuration</label> <select name="version" id="fct-version">';
            foreach ($versions as $v) {
                $label = 'Version '.(int) $v->numero_version.' — effet '.substr($v->date_effet, 0, 7);
                print '<option value="'.(int) $v->numero_version.'"'.((int) $v->numero_version === $numeroVersion ? ' selected' : '').'>'.paieFacturationH($label).'</option>';
            }
            print '</select><button class="button" type="submit">Consulter</button></form>';
        }
        if ($edition) {
            print '<form method="post" action="'.paieFacturationH($urlFacturation).'" id="fct-form">';
            print '<input type="hidden" name="token" value="'.paieFacturationH(newToken()).'">';
            print '<input type="hidden" name="token_facturation" value="'.paieFacturationH($_SESSION['paiementsalaire_facturation_csrf']).'">';
            print '<input type="hidden" name="action" value="save">';
            print '<input type="hidden" name="version" value="'.(int) $numeroVersion.'">';
            print '<input type="hidden" name="expected_version" value="'.(int) $derniereVersion.'">';
        }
        /*print '<div class="fct-barre"><label for="fct-periode"><strong>Mois de prise d’effet</strong></label> ';
        print '<input type="month" id="fct-periode" name="periode_effet" value="'.paieFacturationH(substr($dateEffet, 0, 7)).'" required'.($edition ? '' : ' disabled').'>';
        print '<span>Application à partir du premier jour de ce mois.</span></div>';
        print '<p class="fct-mentions">Saisir <strong>2,5</strong> pour 2,5 %. Les provisions sélectionnées sont calculées sur le <strong>coût salarial</strong>. '
            .'Pour la base honoraires, leurs taux sont appliqués au <strong>salaire brut</strong>. Les deux sélections sont indépendantes.</p>';*/
        foreach ($types as $type) {
            $idType = (int) $type->rowid;
            $regle = $rules[$idType];
            if ($saisie) {
                foreach (paieFacturationChampsChoix() as $champ) {
                    $regle[$champ] = isset($saisie[$champ][$idType]) && is_scalar($saisie[$champ][$idType]) && (string) $saisie[$champ][$idType] === '1' ? 1 : 0;
                }
                foreach (paieFacturationChampsTaux() as $champ) {
                    $raw = isset($saisie[$champ][$idType]) ? $saisie[$champ][$idType] : '';
                    $regle[$champ] = is_scalar($raw) ? (string) $raw : '';
                }
            }
            $disabled = $edition ? '' : ' disabled';
            print '<section class="fct-carte" data-contrat="'.$idType.'"><h3>'.paieFacturationH($type->libelle).' <small>(ID '.$idType.')</small></h3>';
            print '<label><input class="fct-configure" type="checkbox" name="configure['.$idType.']" value="1"'.(!empty($regle['configure']) ? ' checked' : '').$disabled.'> Configurer ce type de contrat</label>';
            print '<div class="fct-table-wrap"><table class="fct-table"><thead><tr><th>Provision</th><th>Taux (%)</th><th class="fct-choix">Calculer sur le coût total salaire</th><th class="fct-choix">Calculer dans la base honoraires</th></tr></thead><tbody>';
            foreach (array('precarite'=>'Précarité', 'conge'=>'Congé', 'treizieme'=>'13e mois') as $cle => $label) {
                $champ = $cle.'_taux';
                $value = $saisie ? $regle[$champ] : paieFacturationFormatTaux($regle[$champ]);
                $inputId = 'fct-'.$cle.'-'.$idType;
                print '<tr><td><label for="'.$inputId.'">'.$label.'</label></td><td><input class="fct-taux" id="'.$inputId.'" type="text" inputmode="decimal" maxlength="12" name="'.$champ.'['.$idType.']" value="'.paieFacturationH($value).'"'.$disabled.'></td>';
                foreach (array('cout'=>'Sur le coût salarial', 'base'=>'Dans la base honoraires') as $suffix => $accessible) {
                    $champChoix = $cle.'_'.$suffix;
                    print '<td class="fct-choix"><input type="checkbox" name="'.$champChoix.'['.$idType.']" value="1" aria-label="'.paieFacturationH($label.' '.$accessible).'"'.(!empty($regle[$champChoix]) ? ' checked' : '').$disabled.'></td>';
                }
                print '</tr>';
            }
            print '</tbody></table></div><div class="fct-barre">';
            foreach (array('honoraires_taux'=>'Honoraires de gestion (%)', 'tva_taux'=>'TVA (%)') as $champ => $label) {
                $value = $saisie ? $regle[$champ] : paieFacturationFormatTaux($regle[$champ]);
                print '<label for="fct-'.$champ.'-'.$idType.'">'.$label.' <input class="fct-taux fct-obligatoire" id="fct-'.$champ.'-'.$idType.'" type="text" inputmode="decimal" maxlength="12" name="'.$champ.'['.$idType.']" value="'.paieFacturationH($value).'"'.$disabled.'></label>';
            }
            print '</div><div class="opacitymedium">Un taux nul doit être saisi explicitement. Un contrat non configuré devra être complété avant sa facturation.</div></section>';
        }
        if ($edition) {
            print '<div class="fct-barre"><button class="button button-save" type="submit">Enregistrer une nouvelle version</button> '
                .'<a class="button button-cancel" href="'.paieFacturationH($urlFacturation.($numeroVersion ? '&version='.$numeroVersion : '')).'">Annuler</a></div></form>';
        } elseif ($peutEcrire) {
            print '<div class="fct-barre"><a class="button" href="'.paieFacturationH($urlFacturation.'&action=edit'.($numeroVersion ? '&version='.$numeroVersion : '')).'">Modifier les paramètres</a></div>';
        }
        print '<p class="fct-mentions">Coût avec provisions, base honoraires, HT et TTC se calculent automatiquement à partir de ces réglages ; ils n’ont pas de taux indépendant. '
            .'Chaque enregistrement conserve les anciennes versions. Le raccordement à l’export utilise la société, le contrat et le mois du bulletin.</p>';
        if ($edition) {
            $formConfirmation = new Form($db);
            print $formConfirmation->formconfirm(
                '',
                'Confirmation de l’enregistrement',
                'Voulez-vous enregistrer les paramètres de facturation de cette société ?',
                'save',
                array(),
                'no',
                'fct-save-confirmation',
                0,
                650,
                0,
                'Confirmer',
                'Annuler'
            );
            print '<script>
            (function () {
                var form = document.getElementById("fct-form");
                if (!form) return;

                // Utiliser le dialogue généré par Form::formconfirm, sans window.confirm.
                var dialogue = jQuery("#dialog-confirm-fct-save-confirmation");
                var confirmationAcceptee = false;
                function configurerConfirmation() {
                    var boutons = {};
                    boutons["Confirmer"] = function () {
                        dialogue.dialog("close");
                        if (typeof form.reportValidity === "function" && !form.reportValidity()) return;
                        confirmationAcceptee = true;
                        try {
                            if (typeof form.requestSubmit === "function") form.requestSubmit();
                            else HTMLFormElement.prototype.submit.call(form);
                        } finally {
                            confirmationAcceptee = false;
                        }
                    };
                    boutons["Annuler"] = function () { dialogue.dialog("close"); };
                    dialogue.dialog("option", "buttons", boutons);
                }
                // Dolibarr initialise son dialogue à la fin du chargement de la page.
                dialogue.on("dialogcreate.facturation", configurerConfirmation);
                if (dialogue.hasClass("ui-dialog-content")) configurerConfirmation();
                form.addEventListener("submit", function (event) {
                    if (confirmationAcceptee) return;
                    if (!dialogue.length) return;
                    event.preventDefault();
                    var periode = document.getElementById("fct-periode");
                    var texte = "Voulez-vous enregistrer ces paramètres de facturation pour cette société ?";
                    if (periode && /^\d{4}-\d{2}$/.test(periode.value)) {
                        texte += " Prise d’effet : " + periode.value.slice(5, 7) + "/" + periode.value.slice(0, 4) + ".";
                    }
                    texte += " Une nouvelle version sera créée.";
                    dialogue.find(".confirmmessage").text(texte);
                    dialogue.dialog("open");
                });
                function updateCard(card) {
                    var enabled = card.querySelector(".fct-configure").checked;
                    card.querySelectorAll(".fct-obligatoire").forEach(function (input) { input.required = enabled; });
                }
                form.querySelectorAll(".fct-carte").forEach(function (card) {
                    updateCard(card);
                    card.querySelector(".fct-configure").addEventListener("change", function () { updateCard(card); });
                });
            }());
            </script>';
        }
    }
    print '</div>';
}
llxFooter();
$db->close();
