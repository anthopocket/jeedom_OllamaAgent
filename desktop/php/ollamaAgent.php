<?php
if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}
require_once dirname(__FILE__) . '/../../core/class/ollamaAgent.class.php';
$plugin = plugin::byId('ollamaAgent');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = eqLogic::byType($plugin->getId());
?>
<div class="row row-overflow">
    <div class="col-xs-12 eqLogicThumbnailDisplay">
        <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
        <div class="eqLogicThumbnailContainer">
            <div class="cursor eqLogicAction logoPrimary" data-action="add">
                <i class="fas fa-plus-circle"></i><br><span>{{Ajouter un Agent}}</span>
            </div>
            <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
                <i class="fas fa-wrench"></i><br><span>{{Configuration}}</span>
            </div>
        </div>
        <legend><i class="fas fa-robot"></i> {{Mes Agents IA}}</legend>
        <div class="eqLogicThumbnailContainer">
            <?php
            foreach ($eqLogics as $eqLogic) {
                $t = ollamaAgent::AGENT_TYPES[$eqLogic->agentType()];
                $opacity = $eqLogic->getIsEnable() ? '' : 'disableCard';
                echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
                echo '<i class="' . $t[1] . '" style="font-size:4em;margin-top:15px;"></i><br>';
                echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span><br>';
                echo '<span class="label label-info">' . $t[0] . '</span>';
                echo '</div>';
            }
            ?>
        </div>
    </div>

    <div class="col-xs-12 eqLogic" style="display: none;">
        <div class="input-group pull-right" style="display:inline-flex">
            <span class="input-group-btn">
                <a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i> {{Configuration avancée}}</a>
                <a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</a>
                <a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}</a>
            </span>
        </div>
        <ul class="nav nav-tabs" role="tablist">
            <li role="presentation"><a href="#" class="eqLogicAction" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
            <li role="presentation" class="active"><a href="#eqlogictab" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Agent IA}}</a></li>
            <li role="presentation" class="typeOnly" data-types="energie"><a href="#machinestab" role="tab" data-toggle="tab"><i class="fas fa-tshirt"></i> {{Machines}}</a></li>
            <li role="presentation" class="typeOnly" data-types="general,majordome,repas,agenda"><a href="#memorytab" role="tab" data-toggle="tab"><i class="fas fa-memory"></i> {{Mémoire}}</a></li>
            <li role="presentation" class="typeOnly" data-types="general,majordome,repas,energie,agenda,surveillance,vision,robot,piscine"><a href="#sendtab" role="tab" data-toggle="tab"><i class="fas fa-paper-plane"></i> {{Messagerie & programmation}}</a></li>
            <li role="presentation" class="typeOnly" data-types="general,majordome,agenda"><a href="#pluginstab" role="tab" data-toggle="tab"><i class="fas fa-puzzle-piece"></i> {{Plugins & outils}}</a></li>
            <li role="presentation" class="typeOnly" data-types="general,majordome,surveillance"><a href="#healthtab" role="tab" data-toggle="tab"><i class="fas fa-heartbeat"></i> {{Surveillance}}</a></li>
            <li role="presentation"><a href="#exposedtab" role="tab" data-toggle="tab"><i class="fas fa-check-square"></i> {{Infos pour l'IA}}</a></li>
            <li role="presentation"><a href="#commandtab" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes de l'agent}}</a></li>
        </ul>
        <div class="tab-content">
            <div role="tabpanel" class="tab-pane active" id="eqlogictab">
                <form class="form-horizontal">
                    <fieldset>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Nom de l'agent}}</label>
                            <div class="col-sm-4">
                                <input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;" />
                                <input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Ex: Assistant Maison, Agent Vision, Agent Énergie...}}" />
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Objet parent}}</label>
                            <div class="col-sm-4">
                                <select class="eqLogicAttr form-control" data-l1key="object_id">
                                    <option value="">{{Aucun}}</option>
                                    <?php
                                    foreach (jeeObject::all() as $object) {
                                        echo '<option value="' . $object->getId() . '">' . $object->getName() . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label"></label>
                            <div class="col-sm-9">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked />{{Activer}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked />{{Visible}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Type d'agent}}</label>
                            <div class="col-sm-4">
                                <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="agent_type" id="sel_agentType">
                                    <option value="general">{{Général (outils au choix)}}</option>
                                    <option value="majordome">{{Majordome (chef d'orchestre)}}</option>
                                    <option value="repas">{{Repas}}</option>
                                    <option value="energie">{{Énergie}}</option>
                                    <option value="agenda">{{Agenda}}</option>
                                    <option value="surveillance">{{Surveillance de Jeedom}}</option>
                                    <option value="vision">{{Vision (levée de doute)}}</option>
                                    <option value="robot">{{Robot ménage (aspirateur)}}</option>
                                    <option value="piscine">{{Piscine (filtration, eau)}}</option>
                                </select>
                            </div>
                            <div class="col-sm-5 help-block" id="div_agentTypeHelp"></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Moteur IA}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Claude (ton abonnement) : répond seulement, sans rien lire ni piloter dans Jeedom ; l'agent lui donne les infos (commandes cochées, plugins autorisés, repas, agenda). Meilleur pour les repas, l'énergie, l'agenda. Les images, la vision et la surveillance restent toujours sur Ollama (local), même si Claude est choisi. Le modèle Ollama ci-dessous sert aussi de secours si Claude ne répond pas.}}"></i></sup>
                            </label>
                            <div class="col-sm-4">
                                <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="engine">
                                    <option value="ollama">{{Ollama (local) — tout reste à la maison}}</option>
                                    <option value="claude">{{Claude (abonnement) — répond seulement, sauf images}}</option>
                                    <option value="auto">{{Auto — Claude, sauf image ou mot sensible}}</option>
                                </select>
                            </div>
                            <div class="col-sm-5 help-block">{{Jeton, dépendances et mots sensibles : configuration du plugin.}}</div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Modèle Ollama}}</label>
                            <div class="col-sm-4">
                                <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="model" placeholder="qwen2.5vl:7b, qwen3:14b..." />
                            </div>
                        </div>
                        <div class="typeOnly" data-types="piscine">
                        <legend><i class="fas fa-swimming-pool"></i> {{Piscine}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Hivernage}}</label>
                            <div class="col-sm-8"><label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="pl_winter" /> {{piscine hivernée : la pompe ne tourne pas, pas d'alerte (aussi automatique si la sonde est en mode WINTER)}}</label></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Volume du bassin}}</label>
                            <div class="col-sm-2"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pl_volume" placeholder="18" /><span class="input-group-addon">m³</span></div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Filtrer entre}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Chaque jour, le temps recommandé par la sonde : sur le surplus solaire (agent Énergie) quand il y en a, sinon rattrapé avant l'heure de fin. Au moins 30 min de marche et 10 min d'arrêt entre deux ordres.}}"></i></sup>
                            </label>
                            <div class="col-sm-4"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pl_start" placeholder="10:00" /><span class="input-group-addon">{{et}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pl_end" placeholder="22:00" /></div></div>
                            <div class="col-sm-3"><div class="input-group"><span class="input-group-addon">{{surplus mini}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pl_surplus" placeholder="600" /><span class="input-group-addon">W</span></div></div>
                        </div>
                        <div class="col-sm-offset-3 col-sm-8 help-block">{{Commandes trouvées toutes seules (Piscine synthèse, sonde iopool, compteur pompe piscine) : ne remplis que si tu veux en choisir d'autres.}}</div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Filtration : marche}}</label>
                            <div class="col-sm-5"><div class="input-group">
                                <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pl_on" placeholder="{{auto : Piscine synthèse / On Filtration}}" />
                                <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="pl_on" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                            </div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Filtration : arrêt}}</label>
                            <div class="col-sm-5"><div class="input-group">
                                <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pl_off" placeholder="{{auto : Piscine synthèse / Off Filtration}}" />
                                <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="pl_off" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                            </div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Filtration : état}}</label>
                            <div class="col-sm-5"><div class="input-group">
                                <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pl_state" placeholder="{{auto : Piscine synthèse / Etat Filtration}}" />
                                <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="pl_state" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                            </div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Temps recommandé (h)}}</label>
                            <div class="col-sm-5"><div class="input-group">
                                <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pl_rec" placeholder="{{auto : sonde iopool}}" />
                                <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="pl_rec" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                            </div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Puissance de la pompe}}</label>
                            <div class="col-sm-5"><div class="input-group">
                                <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="pl_power" placeholder="{{auto : compteur pompe piscine}}" />
                                <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="pl_power" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                            </div></div>
                        </div>
                        <div class="col-sm-offset-3 col-sm-8 help-block">{{Pense à décocher la carte piscine de l'agent Énergie et la filtration automatique du plugin iopool : un seul maître pour la pompe.}}</div>
                        </div>
                        <div class="typeOnly" data-types="robot">
                        <legend><i class="fas fa-broom"></i> {{Robot ménage}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Aspirateur}}</label>
                            <div class="col-sm-4">
                                <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="rb_eq">
                                    <option value="">{{Choisir…}}</option>
                                    <?php foreach (['roborock', 'ecovacs'] as $rbPl) { foreach (eqLogic::byType($rbPl) as $rbEq) { echo '<option value="' . $rbEq->getId() . '">' . htmlspecialchars($rbEq->getHumanName()) . '</option>'; } } ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Créneaux}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Une ligne par créneau : heure puis action. L'action est le nom d'une commande de l'aspirateur (ex. Routine: Balayage intensif) ou un type de nettoyage (ex. vac_and_mop = aspiration + lavage), suivi de Démarrer. Lancé une fois par jour, entre l'heure et 30 min après.}}"></i></sup>
                            </label>
                            <div class="col-sm-5">
                                <textarea class="eqLogicAttr form-control" rows="3" data-l1key="configuration" data-l2key="rb_slots" placeholder="10:00 Routine: Balayage intensif&#10;13:00 vac_and_mop"></textarea>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Seulement si}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="rb_work" checked /> {{jour de travail et passé au travail aujourd'hui (zones « travail… »)}}</label>
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="rb_not_home" checked /> {{je ne suis pas à la maison}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Me prévenir}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="rb_alerts" checked /> {{erreur, eau propre vide, eau sale pleine, sac absent, et pièce d'usure sous}}</label>
                                <input class="eqLogicAttr form-control input-sm" style="display:inline-block;width:60px" data-l1key="configuration" data-l2key="rb_wear" placeholder="10" /> %
                            </div>
                        </div>
                        <div class="col-sm-offset-3 col-sm-8 help-block">{{Par message : « lance le robot », « robot arrête », « robot rentre à la base », « @robot passe dans la cuisine », « robot il en est où ? ». Pense à désactiver ton ancien scénario d'aspirateur.}}</div>
                        </div>
                        <div class="typeOnly alert alert-info" data-types="repas">{{Agent Repas : il lit le plugin repas (repas du jour, menu de la semaine, courses, frigo, carnet de recettes, goûts et plan) et répond. Rien à régler ici : choisis le moteur, la commande d'envoi, et utilise les boutons ou la commande Demande.}}</div>
                        <div class="typeOnly" data-types="energie,majordome">
                        <div class="typeOnly" data-types="energie">
                        <legend><i class="fas fa-chart-line"></i> {{1. L'essentiel}} <span class="pull-right"><a id="bt_enImport" class="btn btn-default btn-xs"><i class="fas fa-file-import"></i> {{Importer}}</a> <a id="bt_enExport" class="btn btn-default btn-xs"><i class="fas fa-file-export"></i> {{Exporter}}</a> <a id="bt_enDetect" class="btn btn-primary btn-xs"><i class="fas fa-magic"></i> {{Trouver mes commandes}}</a></span></legend>
                        <div class="col-sm-offset-3 col-sm-8 help-block">{{« Trouver mes commandes » remplit les champs vides. Vérifie, puis sauvegarde.}}</div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Prévision Solcast}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Toutes ses prévisions vont dans le dossier de l'IA : journée heure par heure, fourchette nuageux/dégagé, déjà produit, écart, fiabilité, meilleures heures, demain et les jours suivants. Aucune : l'équipement Solcast « global » (celui qui prévoit plusieurs jours) est pris tout seul.}}"></i></sup>
                            </label>
                            <div class="col-sm-4">
                                <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_solcast_eq">
                                    <option value="">{{Aucune}}</option>
                                    <?php
                                    if (class_exists('eqLogic')) {
                                        foreach (eqLogic::byType('solcast') as $oaSc) {
                                            echo '<option value="' . $oaSc->getId() . '">' . htmlspecialchars($oaSc->getHumanName()) . '</option>';
                                        }
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="col-sm-4 help-block">{{Choisis l'équipement global (heure par heure aujourd'hui + total de demain).}}</div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Charge batterie (%)}}
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_soc" placeholder="#[Batterie Victron][Batterie LG Resu][Charge]#" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_soc" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Puissance réseau (W)}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Positive = achat, négative = vente (ex. Victron Grid power L1).}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_grid" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_grid" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Consommation maison (W)}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Ex. Victron AC loads. Son historique (14 jours) donne ta consommation habituelle heure par heure.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_load" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_load" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Batterie}}</label>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{capacité}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_batt_kwh" placeholder="15" /><span class="input-group-addon">kWh</span></div></div>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{mini}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_soc_min_default" placeholder="20" /><span class="input-group-addon">%</span></div></div>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{pleine à}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_soc_full" placeholder="95" /><span class="input-group-addon">%</span></div></div>
                        </div>
                        </div>
                        <div class="typeOnly" data-types="majordome">
                        <legend><i class="fas fa-home"></i> {{1. L'essentiel}} <span class="pull-right"><a id="bt_enImport" class="btn btn-default btn-xs"><i class="fas fa-file-import"></i> {{Importer}}</a> <a id="bt_enExport" class="btn btn-default btn-xs"><i class="fas fa-file-export"></i> {{Exporter}}</a> <a id="bt_enDetect2" class="btn btn-primary btn-xs"><i class="fas fa-magic"></i> {{Trouver mes commandes}}</a></span></legend>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Présence}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{« commande ; condition » vraie quand tu es là, ex. #[Famille][GEO][Présence]# ; =1}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_presence" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_presence" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="typeOnly" data-types="energie">
                        <legend><i class="fas fa-history"></i> {{2. Ce que l'IA doit suivre}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Commandes suivies}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Batterie, réseau, conso, PAC, températures, présence, chauffe-eau, voiture… L'agent résume leur historique sur 14 jours (elles doivent être historisées) et repère tes habitudes. « Trouver mes commandes » remplit la liste.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <textarea class="eqLogicAttr form-control" rows="6" data-l1key="configuration" data-l2key="en_follow"></textarea>
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_follow" data-type="info" data-mode="append"><i class="fas fa-plus"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <legend><i class="fas fa-lightbulb"></i> {{3. Conseil de l'IA}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Chaque matin à}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Un seul message pragmatique, calculé par l'agent (batterie, Solcast) : soleil en trop aujourd'hui et à quelle heure, ou journée sans soleil et quand décaler ce qui peut attendre. Vide = seulement quand tu demandes.}}"></i></sup>
                            </label>
                            <div class="col-sm-2"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_advice_time" placeholder="07:00" /></div>
                            <div class="col-sm-5">
                                <a id="bt_enAdvice" class="btn btn-primary btn-sm"><i class="fas fa-lightbulb"></i> {{Demander un conseil maintenant}}</a>
                                <a id="bt_enDossier" class="btn btn-default btn-sm"><i class="fas fa-folder-open"></i> {{Voir ce que l'agent envoie à l'IA}}</a>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Réévaluer quand il se passe quelque chose}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{L'IA renvoie un message court tout de suite quand la voiture est branchée, qu'une machine hOn est prête, que quelqu'un rentre ou qu'un gros appareil démarre (hausse de consommation). 10 min au moins entre deux messages, une fois par heure au plus pour un gros appareil.}}"></i></sup>
                            </label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="en_adv_off" /> {{Désactiver}}</label>
                                <span style="margin-left:15px">{{Gros appareil : hausse de}}</span> <input class="eqLogicAttr form-control input-sm" style="display:inline-block;width:80px" data-l1key="configuration" data-l2key="en_adv_jump" placeholder="1500" /> W {{(0 = non)}}
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Relancer aussi quand change}}</label>
                            <div class="col-sm-6"><textarea class="eqLogicAttr form-control" rows="2" data-l1key="configuration" data-l2key="en_adv_watch" placeholder="#[Garage][Portail][Etat]#"></textarea></div>
                            <div class="col-sm-2"><a class="btn btn-default btn-sm" id="bt_enAdvWatch"><i class="fas fa-list-alt"></i> {{Ajouter}}</a></div>
                        </div>
                        <div class="col-sm-offset-1 col-sm-10"><div id="div_enAdvice" class="alert alert-info" style="display:none;white-space:pre-wrap"></div></div>
                        <div class="col-sm-offset-1 col-sm-10"><pre id="pre_enDossier" style="display:none;white-space:pre-wrap;max-height:400px;overflow:auto"></pre>
                            <div class="help-block">{{Le conseil ne pilote rien : il calcule, tu décides (seules tes règles pilotent). Le message s'affiche ici, dans la commande Réponse et par la commande « Envoyer la réponse » si elle est réglée.}}</div>
                        </div>
                        <div class="form-group"><div class="col-sm-offset-1 col-sm-10"><label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr oaHasCb" data-l1key="configuration" data-l2key="en_has_pilot" /> <b>{{Mes appareils}}</b> {{(afficher les cartes ; l'agent pilote chaque carte cochée, même repliée)}}</label></div></div>
                        </div>
                        <div class="oaPilot">
                        <legend><i class="fas fa-plug"></i> {{Mes appareils}}</legend>
                        <div class="col-sm-offset-1 col-sm-10">
                        <div class="panel panel-default typeOnly" data-types="energie" style="margin-bottom:10px">
                            <div class="panel-heading"><label style="margin:0;cursor:pointer"><input type="checkbox" class="eqLogicAttr oaHasCb" data-l1key="configuration" data-l2key="en_has_heat" /> <i class="fas fa-fire"></i> {{Chauffage (marche / arrêt)}}</label></div>
                            <div class="panel-body oaHas" data-has="en_has_heat">
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Mettre en marche}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{La commande qui fait tourner le chauffage. Relais « Arrêt PAC » : state off.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_heat_run" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_heat_run" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Arrêter}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Relais « Arrêt PAC » : state on.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_heat_stop" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_heat_stop" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Quand}}
                            </label>
                            <div class="col-sm-8"><label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="en_heat_absent_stop" checked /> {{Arrêter en mon absence}}</label> <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="en_heat_preheat_return" checked /> {{Relancer avant mon retour (heure apprise)}}</label></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="en_heat_win" /> {{Fenêtre ouverte}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Une fenêtre ouverte depuis ce temps : chauffage arrêté, il repart tout seul quand tout est refermé. Capteurs vides = toutes tes commandes de type générique Fenêtre (contacts zigbee inversés d'office). « ! » devant un capteur qui vaut 1 quand c'est fermé.}}"></i></sup>
                            </label>
                            <div class="col-sm-3"><div class="input-group"><span class="input-group-addon">{{arrêter après}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_heat_win_min" placeholder="10" /><span class="input-group-addon">{{min}}</span></div></div>
                            <div class="col-sm-5">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_heat_win_cmds" placeholder="{{vide = toutes mes fenêtres (type générique)}}" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_heat_win_cmds" data-type="info" data-mode="append"><i class="fas fa-plus"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Surplus}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Batterie pleine et ce surplus depuis 10 min : chauffage en marche même en ton absence (chaleur gratuite).}}"></i></sup>
                            </label>
                            <div class="col-sm-4"><div class="input-group"><span class="input-group-addon">{{chauffer aussi au-delà de}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_heat_surplus" placeholder="vide = non" /><span class="input-group-addon">{{W renvoyés}}</span></div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Température de la maison}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Ex. PAC Ribo › Température Salon.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_th_temp" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_th_temp" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Consigne à ton retour}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Un nombre (20) ou la commande info de consigne de ta PAC (ex. PAC Ribo › Consigne Salon). Le préchauffage vise cette température.}}"></i></sup>
                            </label>
                            <div class="col-sm-3">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_th_target" placeholder="20" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_th_target" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Température extérieure}}
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_th_ext" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_th_ext" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Puissance du chauffage}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Sert à apprendre combien la maison perd et combien de temps il faut pour la réchauffer.}}"></i></sup>
                            </label>
                            <div class="col-sm-2"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_th_pmax" placeholder="2000" /><span class="input-group-addon">{{W}}</span></div></div>
                        </div>
                            </div>
                        </div>
                        <div class="panel panel-default typeOnly" data-types="energie" style="margin-bottom:10px">
                            <div class="panel-heading"><label style="margin:0;cursor:pointer"><input type="checkbox" class="eqLogicAttr oaHasCb" data-l1key="configuration" data-l2key="en_has_wh" /> <i class="fas fa-shower"></i> {{Chauffe-eau}}</label></div>
                            <div class="panel-body oaHas" data-has="en_has_wh">
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Consigne du chauffe-eau}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Commande slider de consigne, ex. Chauffe-eau › température.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_wh_cmd" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_wh_cmd" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Températures}}
                            </label>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{normal}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_wh_normal" placeholder="50" /><span class="input-group-addon">{{°C}}</span></div></div><div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{surplus}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_wh_boost" placeholder="60" /><span class="input-group-addon">{{°C}}</span></div></div><div class="col-sm-3"><div class="input-group"><span class="input-group-addon">{{à partir de}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_wh_surplus" placeholder="600" /><span class="input-group-addon">{{W}}</span></div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{En vacances}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{État Vacances du Majordome : le chauffe-eau ne chauffe que sur le surplus et redescend à cette température ; la température normale revient 6 h avant ton retour.}}"></i></sup>
                            </label>
                            <div class="col-sm-2"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_wh_vac" placeholder="20" /><span class="input-group-addon">{{°C}}</span></div></div>
                        </div>
                            </div>
                        </div>
                        <div class="panel panel-default typeOnly" data-types="energie" style="margin-bottom:10px">
                            <div class="panel-heading"><label style="margin:0;cursor:pointer"><input type="checkbox" class="eqLogicAttr oaHasCb" data-l1key="configuration" data-l2key="en_has_batmode" /> <i class="fas fa-car-battery"></i> {{Protection de la batterie (mode de l'onduleur)}}</label></div>
                            <div class="panel-body oaHas" data-has="en_has_batmode">
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Mode de l'onduleur}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Commande à choix, ex. Victron MultiPlus-II › Choisir Mode. La charge (SoC) est celle des réglages de l'agent.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_bat_mode" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_bat_mode" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Batterie vide}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{À cette charge ou en dessous (2 min de suite), l'onduleur passe dans ce mode : il ne décharge plus la batterie.}}"></i></sup>
                            </label>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{à}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_bat_low" placeholder="20" /><span class="input-group-addon">%</span></div></div>
                            <div class="col-sm-3"><div class="input-group"><span class="input-group-addon">{{mode}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_bat_low_mode" placeholder="Charger only" /></div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Batterie remontée}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{À partir de cette charge (2 min de suite), l'onduleur revient dans ce mode. Entre les deux, rien ne change.}}"></i></sup>
                            </label>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{à}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_bat_high" placeholder="40" /><span class="input-group-addon">%</span></div></div>
                            <div class="col-sm-3"><div class="input-group"><span class="input-group-addon">{{mode}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_bat_high_mode" placeholder="On" /></div></div>
                        </div>
                            </div>
                        </div>
                        <div class="panel panel-default typeOnly" data-types="energie" style="margin-bottom:10px">
                            <div class="panel-heading"><label style="margin:0;cursor:pointer"><input type="checkbox" class="eqLogicAttr oaHasCb" data-l1key="configuration" data-l2key="en_has_ev" /> <i class="fas fa-car"></i> {{Voiture (borne OCPP)}}</label></div>
                            <div class="panel-body oaHas" data-has="en_has_ev">
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Statut connecteur}}
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_ev_status" placeholder="#[Énergie][Borne de recharge][Statut connecteur]#" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_ev_status" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Puissance de la voiture (W)}}</label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_ev_power" placeholder="#[Énergie][Compteur borne de recharge][Puissance]#" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_ev_power" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Démarrer la charge}}
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_ev_start" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_ev_start" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Arrêter la charge}}
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_ev_stop" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_ev_stop" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Courant de la borne}}
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_ev_current" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_ev_current" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Batterie au repos}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Pendant la charge du soir (facultatif). MultiPlus-II : #[…][Choisir Mode]# = Charger only (pas Off : il coupe la sortie AC).}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_batt_off_cmd" placeholder="#[…][Choisir Mode]# = Charger only" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_batt_off_cmd" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Batterie en marche}}
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_batt_on_cmd" placeholder="#[…][Choisir Mode]# = On" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_batt_on_cmd" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Charge du soir}}
                            </label>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{après}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_ev_evening" placeholder="20:30" /></div></div><div class="col-sm-3"><div class="input-group"><span class="input-group-addon">{{maison sous}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_ev_low_load" placeholder="1200" /><span class="input-group-addon">{{W}}</span></div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Courant}}
                            </label>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{de}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_ev_min_a" placeholder="6" /><span class="input-group-addon">{{A}}</span></div></div><div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{à}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_ev_max_a" placeholder="16" /><span class="input-group-addon">{{A}}</span></div></div><div class="col-sm-2"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_ev_volts" placeholder="230" /><span class="input-group-addon">{{V}}</span></div></div>
                        </div>
                            </div>
                        </div>
                        <div class="panel panel-default typeOnly" data-types="energie" style="margin-bottom:10px">
                            <div class="panel-heading"><label style="margin:0;cursor:pointer"><input type="checkbox" class="eqLogicAttr oaHasCb" data-l1key="configuration" data-l2key="en_has_mach" /> <i class="fas fa-tshirt"></i> {{Machines hOn préparées}}</label></div>
                            <div class="panel-body oaHas" data-has="en_has_mach">
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Machines}}</label>
                            <div class="col-sm-8">
                                <input type="hidden" class="eqLogicAttr" data-l1key="configuration" data-l2key="en_mach_off" />
                                <?php
                                foreach (ollamaAgent::honMachines() as $oaMid => $oaM) {
                                    echo '<div class="form-group"><label class="checkbox-inline col-sm-3"><input type="checkbox" class="enMach" data-id="' . $oaMid . '" checked /> ' . htmlspecialchars($oaM->getName()) . '</label>'
                                        . '<div class="col-sm-2"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_mach_kwh_' . $oaMid . '" placeholder="1.0" /><span class="input-group-addon">kWh</span></div></div>'
                                        . '<div class="col-sm-2"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_mach_hours_' . $oaMid . '" placeholder="2" /><span class="input-group-addon">h</span></div></div>'
                                        . '<div class="col-sm-5"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_mach_meter_' . $oaMid . '" placeholder="{{Compteur (index) pour apprendre}}" /><span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_mach_meter_' . $oaMid . '" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span></div></div>'
                                        . '</div>';
                                }
                                ?>
                                <span class="help-block">{{kWh et durée par défaut ; avec un compteur, il apprend la vraie consommation de chaque programme. Programmes, état, puissance et courbes : onglet Machines.}}</span>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Finie avant}}</label>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{travail}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_deadline_work" placeholder="17:30" /></div></div>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{repos}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_deadline_off" placeholder="20:00" /></div></div>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{hiver (mois)}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_winter_months" placeholder="11,12,1,2" /></div></div>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{soleil suffisant}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_mach_cover" placeholder="80" /><span class="input-group-addon">%</span></div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Hiver sans soleil}}
                            </label>
                            <div class="col-sm-8"><label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="en_mach_ask" checked /> {{Me demander (oui, non = demain, ou une heure)}}</label></div>
                        </div>
                            </div>
                        </div>
                        <div class="panel panel-default typeOnly" data-types="energie" style="margin-bottom:10px">
                            <div class="panel-heading"><label style="margin:0;cursor:pointer"><input type="checkbox" class="eqLogicAttr oaHasCb" data-l1key="configuration" data-l2key="en_has_load" /> <i class="fas fa-swimmer"></i> {{Piscine ou autre appareil sur le surplus}}</label></div>
                            <div class="panel-body oaHas" data-has="en_has_load">
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Marche}}
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_load_on" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_load_on" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Arrêt}}
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_load_off" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_load_off" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Puissance}}
                            </label>
                            <div class="col-sm-2"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_load_w" placeholder="900" /><span class="input-group-addon">{{W}}</span></div></div>
                        </div>
                            </div>
                        </div>
                        <div class="panel panel-default typeOnly" data-types="majordome" style="margin-bottom:10px">
                            <div class="panel-heading"><label style="margin:0;cursor:pointer"><input type="checkbox" class="eqLogicAttr oaHasCb" data-l1key="configuration" data-l2key="hm_depart_lights" /> <i class="fas fa-sign-out-alt"></i> {{En partant, éteindre les lumières restées allumées}}</label></div>
                            <div class="panel-body oaHas" data-has="hm_depart_lights">
                            </div>
                        </div>
                        <div class="panel panel-default typeOnly" data-types="majordome" style="margin-bottom:10px">
                            <div class="panel-heading"><label style="margin:0;cursor:pointer"><input type="checkbox" class="eqLogicAttr oaHasCb" data-l1key="configuration" data-l2key="hm_alarm_lights" /> <i class="fas fa-shield-alt"></i> {{Quand l'alarme est armée, éteindre les lumières}}</label></div>
                            <div class="panel-body oaHas" data-has="hm_alarm_lights">
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Alarme armée si}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Commandes info qui valent 1 quand l'alarme est armée (ex. Risco P1 Armé, P2 Armé). Lecture seulement : variable « alarme ». L'agent ne touche jamais à l'alarme.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <textarea class="eqLogicAttr form-control" rows="2" data-l1key="configuration" data-l2key="en_alarm"></textarea>
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_alarm" data-type="info" data-mode="append"><i class="fas fa-plus"></i></a></span>
                                </div>
                            </div>
                        </div>
                            </div>
                        </div>
                        <div class="panel panel-default typeOnly" data-types="majordome" style="margin-bottom:10px">
                            <div class="panel-heading"><i class="fas fa-sign-in-alt"></i> {{En rentrant le soir, allumer}}</div>
                            <div class="panel-body">
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Lumière à allumer}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Vide = rien.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="hm_return_light" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="hm_return_light" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Après}}
                            </label>
                            <div class="col-sm-2"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="hm_return_after" placeholder="17:30" /></div></div>
                        </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Lumières à ne pas éteindre}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Pour l'action eteindre_lumieres (toutes les lumières allumées sauf celles-ci).}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <textarea class="eqLogicAttr form-control" rows="2" data-l1key="configuration" data-l2key="en_lights_keep"></textarea>
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_lights_keep" data-type="action" data-mode="append"><i class="fas fa-plus"></i></a></span>
                                </div>
                            </div>
                        </div>
                        </div>
                        <div class="form-group typeOnly" data-types="energie"><div class="col-sm-offset-1 col-sm-10"><label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="en_night_msg" checked /> {{🌙 Me prévenir à 18h si la batterie ne tiendra pas la nuit}}</label></div></div>
                        <legend><i class="fas fa-eye"></i> {{Ce que fait l'agent}} <a id="bt_enPreview" class="btn btn-primary btn-xs pull-right"><i class="fas fa-question-circle"></i> {{Que ferais-tu maintenant ?}}</a></legend>
                        <div class="col-sm-offset-1 col-sm-10">
                            <div class="help-block">{{Les règles écrites à partir de tes appareils, en phrases. Sauvegarde, puis « Que ferais-tu maintenant ? » montre ce que chacune ferait à l'instant.}}</div>
                            <div id="div_enPreview"></div>
                        </div>
                        <legend><i class="fas fa-play-circle"></i> {{Notifications}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Me prévenir}}</label>
                            <div class="col-sm-8"><label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="en_notify" checked /> {{Valeur par défaut de la case « prévenir » des règles posées par le plugin}}</label>
                                <br/><label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="en_test_notify" /> <b>{{Mode test}}</b> : {{me prévenir de chaque action, de chaque info (présent, retour proche, batterie pleine, jour de travail, préchauffage…). À décocher après les essais.}}</label></div>
                        </div>
                        <div class="form-group"><div class="col-sm-offset-1 col-sm-10"><label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr oaHasCb" data-l1key="configuration" data-l2key="en_has_more" /> <b>{{Réglages avancés}}</b> {{(retour, jours de travail, apprentissage, règles libres, habitudes, temps réel)}}</label></div></div>
                        <div class="oaHas" data-has="en_has_more">
                        <legend><i class="fas fa-sliders-h"></i> {{Réglages avancés}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{SoC minimum (%)}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Ex. ESS min SoC limit. Vide = valeur ci-dessous.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_soc_min" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_soc_min" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Retour proche}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Facultatif : « commande ; condition », ex. zone OwnTracks Approche ; =1}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_approach" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_approach" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Retour les jours de travail}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Sert au calcul du préchauffage (Heure de préchauffage). L'avance sert seulement quand tu écris « je rentre à 22h30 ».}}"></i></sup>
                            </label>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{vers}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_return_time" placeholder="17:30" /></div></div>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{avance « je rentre à… »}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_heat_ahead" placeholder="60" /><span class="input-group-addon">min</span></div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Jour de travail si}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Laisse vide : c'est automatique (zone OwnTracks « travail… », sinon week-end = repos, en semaine le plugin Réveil : congé, férié ou pas de réveil = repos). Rempli, cette condition passe avant tout le reste.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_workday" placeholder="" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_workday" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Zone OwnTracks}}
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_zone" placeholder="#[Famille][GEO][Zone]#" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_zone" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Zones de travail}}</label>
                            <div class="col-sm-4"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_work_zones" placeholder="{{inutile si le nom contient « travail »}}" /></div>
                        </div>
                        <div class="typeOnly" data-types="energie">
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Puissance du chauffage}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Un ou plusieurs compteurs (W), additionnés. Ex. Compteur PAC extérieure + Compteur PAC intérieure.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <textarea class="eqLogicAttr form-control" rows="2" data-l1key="configuration" data-l2key="en_th_power"></textarea>
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_th_power" data-type="info" data-mode="append"><i class="fas fa-plus"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Ou : chauffage en marche si}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Si tes compteurs ne sont pas historisés : « commande ; condition » vraie quand le chauffage tourne, ex. #[Chauffage et Ventilation][Arrêt PAC][state]# ; =0. Mets alors la puissance de chauffe (W) dans « Corriger à la main ».}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_th_on" placeholder="#[…][Arrêt PAC][state]# ; =0" />
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_th_on" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Corriger à la main}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Vide = valeur apprise. Ton expérience passe avant l'apprentissage.}}"></i></sup>
                            </label>
                            <div class="col-sm-3"><div class="input-group"><span class="input-group-addon">{{perd}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_th_loss" placeholder="{{appris}}" /><span class="input-group-addon">°C/h {{pour 10 °C d'écart}}</span></div></div>
                            <div class="col-sm-2"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_th_kwh_deg" placeholder="{{appris}}" /><span class="input-group-addon">kWh/°C</span></div></div>
                        </div>
                        <div class="form-group">
                            <div class="col-sm-offset-3 col-sm-6">
                                <a id="bt_enLearn" class="btn btn-primary btn-sm"><i class="fas fa-graduation-cap"></i> {{Apprendre maintenant}}</a>
                                <span id="span_enHouse" class="help-block" style="display:inline;margin-left:8px"></span>
                                <div class="help-block">{{Appris chaque nuit sur 14 jours (heures sans chauffage : perte ; heures de chauffe : kWh/°C). Donne aux règles temp_retour, minutes_prechauffage et heure_prechauffage (ex. SI heure >= heure_prechauffage ET heure_prechauffage > 0 ALORS consigne = 20).}}</div>
                            </div>
                        </div>
                        </div>
                        <legend><i class="fas fa-list-ol"></i> {{Mes règles libres}}</legend>
                        <div class="col-sm-offset-1 col-sm-10" style="margin-bottom:8px">
                            <b>{{Ajouter des règles types}}</b> <small>{{(remplies avec tes commandes, désactivées : teste puis coche)}}</small><br/>
                            <span class="typeOnly" data-types="energie">
                            <a class="btn btn-default btn-sm enTpl" data-kind="pac_onoff"><i class="fas fa-fire"></i> {{Chauffage marche/arrêt}}</a>
                            <a class="btn btn-default btn-sm enTpl" data-kind="chauffage_consigne"><i class="fas fa-thermometer-half"></i> {{Chauffage par consigne}}</a>
                            <a class="btn btn-default btn-sm enTpl" data-kind="chauffe_eau"><i class="fas fa-shower"></i> {{Chauffe-eau}}</a>
                            <a class="btn btn-default btn-sm enTpl" data-kind="piscine"><i class="fas fa-swimmer"></i> {{Piscine}}</a>
                            <a class="btn btn-default btn-sm enTpl" data-kind="voiture"><i class="fas fa-car"></i> {{Voiture}}</a>
                            <a class="btn btn-default btn-sm enTpl" data-kind="machines"><i class="fas fa-tshirt"></i> {{Machines hOn}}</a>
                            <a class="btn btn-default btn-sm enTpl" data-kind="nuit"><i class="fas fa-moon"></i> {{Achat la nuit}}</a>
                            </span>
                            <a class="btn btn-default btn-sm enTpl" data-kind="depart"><i class="fas fa-sign-out-alt"></i> {{Départ / alarme}}</a>
                        </div>

                        <input type="hidden" class="eqLogicAttr" data-l1key="configuration" data-l2key="en_rules" />
                        <div class="col-sm-offset-1 col-sm-10">
                            <div class="help-block">{{SI condition ALORS actions SINON actions, vérifiées à chaque vrai changement des infos utilisées (chaque minute si la règle dépend de l'heure ou d'une durée, sinon au moins toutes les 5 min), de haut en bas : si deux règles pilotent la même commande, celle du dessus gagne. Une consigne (#commande# = 65) n'est envoyée que si elle change ; une commande seule (#commande#) ou un message partent quand la condition change. Le bouton liste ajoute une commande dans le champ. « Tester » montre ce que ferait la règle maintenant, sans rien faire.}}</div>
                            <div id="div_enRules"></div>
                            <div style="margin:8px 0">
                                <a id="bt_enRuleAdd" class="btn btn-success btn-sm"><i class="fas fa-plus"></i> {{Ajouter une règle}}</a>
                                <a id="bt_enVars" class="btn btn-default btn-sm"><i class="fas fa-calculator"></i> {{Variables et valeurs actuelles}}</a>
                            </div>
                            <pre id="pre_enVars" style="display:none;white-space:pre-wrap"></pre>
                            <div class="input-group">
                                <input id="in_enRuleAi" class="form-control" placeholder="{{Écrire avec l'IA, ex. : l'été garde 30 % de batterie pour la nuit}}" />
                                <span class="input-group-btn"><a id="bt_enRuleAi" class="btn btn-primary"><i class="fas fa-magic"></i> {{Proposer la règle}}</a></span>
                            </div>
                            <div class="help-block">{{L'IA ajoute la règle en bas : vérifie-la, teste-la, puis sauvegarde l'agent. Tu peux aussi l'écrire à l'agent par message (« @Énergie l'été garde 30 % de batterie pour la nuit ») : il te la propose et tu réponds oui ou non.}}</div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Entre deux consignes}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Anti-va-et-vient : une même commande ne change pas plus souvent.}}"></i></sup>
                            </label>
                            <div class="col-sm-2"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_rule_gap" placeholder="10" /><span class="input-group-addon">min</span></div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Temps réel}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Le démon réévalue les règles dès qu'une info importante change vraiment (au moins 5 % pour un nombre : les petites variations de puissance sont ignorées), au plus toutes les X secondes (30 minimum). Passage régulier : chaque minute si une règle dépend de l'heure ou d'une durée, sinon toutes les 5 min.}}"></i></sup>
                            </label>
                            <div class="col-sm-3"><div class="input-group"><span class="input-group-addon">{{au plus toutes les}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_rt_delay" placeholder="60" /><span class="input-group-addon">s</span></div></div>
                        </div>
                        <legend><i class="fas fa-user-clock"></i> {{Habitudes apprises}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Commandes à observer}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Les états que tu changes souvent (lumières, volets, chauffe-eau, piscine…). L'agent retrouve les commandes On/Off ou consigne liées. Les machines hOn sont observées d'office.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <textarea class="eqLogicAttr form-control" rows="3" data-l1key="configuration" data-l2key="en_hab_cmds"></textarea>
                                    <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="en_hab_cmds" data-type="info" data-mode="append"><i class="fas fa-plus"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Une habitude, c'est}}</label>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{au moins}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_hab_days" placeholder="4" /><span class="input-group-addon">{{jours / 14}}</span></div></div>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{et}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_hab_ratio" placeholder="40" /><span class="input-group-addon">{{% des jours}}</span></div></div>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{à}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_hab_window" placeholder="60" /><span class="input-group-addon">{{min près}}</span></div></div>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{départ/retour}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="en_hab_after" placeholder="15" /><span class="input-group-addon">min</span></div></div>
                        </div>
                        <div class="col-sm-offset-1 col-sm-10">
                            <div class="help-block">{{Chaque nuit, l'agent cherche ce que tu refais (à la même heure, ou en partant / en rentrant), selon les seuils ci-dessus. Rien n'est appliqué : « Ajouter » met la règle dans la liste ci-dessus (à sauvegarder), « Ignorer » ne la proposera plus.}}</div>
                            <div id="div_enHabits"></div>
                            <a id="bt_enHabitsNow" class="btn btn-default btn-sm"><i class="fas fa-search"></i> {{Chercher maintenant}}</a>
                        </div>
                        </div>
                        </div>
                        <div class="col-sm-offset-3 col-sm-8 help-block">{{Chaque action passe le verrou de sûreté (alarme, caméras, portes… jamais). Décisions dans le log ollamaAgent_journal et la commande Dernière décision. Pour le point de la journée, demande-le à l'agent (« comment va se passer la journée ? »).}}</div>
                        </div>
                        <div class="typeOnly" data-types="majordome">
                        <legend><i class="fas fa-home"></i> {{État de la maison}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Maintenant}}</label>
                            <div class="col-sm-8"><span id="span_oaHome" class="label label-info">…</span> <a class="btn btn-default btn-xs" id="bt_oaHomeNormal"><i class="fas fa-undo"></i> {{Revenir en Normal}}</a>
                                <div class="help-block">{{Normal, Absent (soirée ou nuit dehors : Normal dès que tu es vu au travail ou que tu rentres) ou Vacances (retour à une date). Repas retirés puis remis si tu rentres plus tôt ; appareils selon le tableau de l'agent Énergie. Présence, zone et zones de travail : celles de l'agent Énergie.}}</div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Zone de la maison}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Commande binaire OwnTracks de ta zone (ex. Toulouse). Quand tu la quittes, le Majordome te demande si tu pars en vacances.}}"></i></sup>
                            </label>
                            <div class="col-sm-6"><div class="input-group">
                                <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="hm_leave_zone" placeholder="#[Famille][GEO][Toulouse]#" />
                                <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="hm_leave_zone" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                            </div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Zones de nuit dehors}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Commandes binaires OwnTracks, une par ligne (ex. Charlotte). Si tu y es le soir, le Majordome te demande si tu dors là-bas (une fois par soir).}}"></i></sup>
                            </label>
                            <div class="col-sm-6"><div class="input-group">
                                <textarea class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="hm_night_zones" rows="2" placeholder="#[Famille][GEO][Charlotte]#"></textarea>
                                <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="hm_night_zones" data-type="info" data-mode="append"><i class="fas fa-list-alt"></i></a></span>
                            </div></div>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{dès}}</span><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="hm_night_after" placeholder="19:00" /></div></div>
                        </div>
                        </div>
                        <div class="typeOnly" data-types="general,majordome">
                        <legend><i class="fas fa-bolt"></i> {{Événements et autonomie}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Événements surveillés}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Une ligne par événement : commande info ; condition ; consigne. Condition vide = tout changement, sinon =1, !=0, >20, <15 ou =Absent. Lignes commençant par // ignorées.}}"></i></sup>
                            </label>
                            <div class="col-sm-7">
                                <textarea class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="triggers" rows="4" placeholder="#[Sécurité][Alarme][État]# ; =1 ; Je pars : éteins les lumières allumées et baisse le chauffage&#10;#[Famille][GEO][Présence]# ; =1 ; Je rentre : prépare la maison"></textarea>
                                <span class="help-block">{{L'agent se réveille quand la commande change et que la condition est remplie. Lire l'alarme est permis, agir dessus jamais.}}</span>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Autonomie}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Pour ce que personne n'a demandé (événements, demandes programmées). Quand tu lui écris toi-même, il agit directement.}}"></i></sup>
                            </label>
                            <div class="col-sm-4">
                                <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="autonomy">
                                    <option value="proposer">{{Proposer : il te demande avant d'agir (oui / non / une heure)}}</option>
                                    <option value="agir">{{Agir et prévenir : il agit puis t'envoie le compte rendu}}</option>
                                    <option value="observer">{{Observer : il note ce qu'il ferait, sans rien faire}}</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Limites}}</label>
                            <div class="col-sm-2"><div class="input-group"><input type="number" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="max_actions_hour" placeholder="10" /><span class="input-group-addon">{{actions / h}}</span></div></div>
                            <div class="col-sm-2"><div class="input-group"><span class="input-group-addon">{{repos}}</span><input type="number" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="trigger_cooldown" placeholder="10" /><span class="input-group-addon">min</span></div></div>
                            <div class="col-sm-3"><div class="input-group"><span class="input-group-addon">{{question valable}}</span><input type="number" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="question_timeout" placeholder="120" /><span class="input-group-addon">min</span></div></div>
                        </div>
                        <div class="col-sm-offset-3 col-sm-8 help-block">{{Une même action n'est jamais refaite dans les 15 minutes. Les décisions sont écrites dans le log ollamaAgent_journal. Les réponses oui / non / « 18h » arrivent par la messagerie, sans mot d'appel.}}</div>
                        </div>
                        <div class="typeOnly" data-types="vision">
                            <legend><i class="fas fa-eye"></i> {{Image à analyser}}</legend>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Source de l'image}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{URL d'une capture (ex. Frigate http://IP:5000/api/entree/latest.jpg), chemin de fichier, ou commande info dont la valeur est une URL ou un chemin. Utilisée par la commande Analyser et par Demande sans titre.}}"></i></sup>
                                </label>
                                <div class="col-sm-6">
                                    <div class="input-group">
                                        <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="image_source" placeholder="http://192.168.1.70:5000/api/entree/latest.jpg" />
                                        <span class="input-group-btn"><a class="btn btn-default" id="bt_selectImageCmd" title="{{Choisir une commande info}}"><i class="fas fa-list-alt"></i></a></span>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Largeur maximale (px)}}</label>
                                <div class="col-sm-2">
                                    <input type="number" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="image_max_width" placeholder="640" />
                                </div>
                                <div class="col-sm-6 help-block">{{L'image est réduite avant l'analyse : plus petite = plus rapide. 0 = taille d'origine.}}</div>
                            </div>
                            <legend><i class="fas fa-shield-alt"></i> {{Surveillance (radars et interphone)}}</legend>
                            <h4 class="col-sm-offset-1" style="margin-top:18px;border-bottom:1px solid rgba(128,128,128,.3);padding-bottom:4px"><i class="fas fa-video"></i> {{Caméras}}</h4>
                            <div class="col-sm-offset-1 help-block">{{Où l'agent prend les images en direct (serveur Frigate).}}</div>
                            <div class="clearfix"></div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Serveur Frigate}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Adresse du serveur Frigate où l'agent prend les images en direct (/api/CAMERA/latest.jpg). Vide = adresse lue dans l'équipement caméra du plugin Frigate.}}"></i></sup>
                                </label>
                                <div class="col-sm-4"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="intr_frigate_url" placeholder="http://192.168.1.20:5000" /></div>
                            </div>
                            <h4 class="col-sm-offset-1" style="margin-top:18px;border-bottom:1px solid rgba(128,128,128,.3);padding-bottom:4px"><i class="fas fa-user-secret"></i> {{Radars : alarme armée}}</h4>
                            <div class="col-sm-offset-1 help-block">{{Un radar se déclenche → photos → analyse → RAS : journal ; doute : photo ; intrusion : photo, lumières, annonce, suivi.}}</div>
                            <div class="clearfix"></div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Activer les radars}}</label>
                                <div class="col-sm-8">
                                    <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="intr_enable" /> {{Quand l'alarme est armée : un détecteur (radar…) se déclenche → photos des caméras associées → analyse}}</label>
                                </div>
                            </div>
                            <div class="form-group">
                                <div class="col-sm-offset-3 col-sm-9">
                                    <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="intr_frigate" /> {{Contre-vérifier les détections Frigate : quand l'alarme est armée et qu'une de ces caméras voit une personne, Vision vérifie l'image ; si c'est bien une personne, une notification avec la photo (rien d'autre : ni lumières, ni annonce, ni scénario)}}</label>
                                    <input type="hidden" class="eqLogicAttr" data-l1key="configuration" data-l2key="intr_cams_sel" />
                                    <div style="margin-top:4px"><span id="div_intrFrigCams"></span> <a class="btn btn-default btn-xs oaCamAdd" data-target="frig"><i class="fas fa-video"></i> {{Caméra Frigate}}</a></div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Alarme armée si}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Commandes info qui valent 1 quand l'alarme est armée (ex. P1 Armé, P2 Armé, P1 Armé partiel, P2 Armé partiel). Une seule à 1 suffit. Lecture seulement : Majord'IA n'agit jamais sur l'alarme.}}"></i></sup>
                                </label>
                                <div class="col-sm-6">
                                    <div class="input-group">
                                        <textarea class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="intr_armed" rows="2" placeholder="#[Sécurité][Centrale Risco][P1 Armé]#"></textarea>
                                        <span class="input-group-btn"><a class="btn btn-default" id="bt_intrArmed" title="{{Ajouter une commande}}"><i class="fas fa-plus"></i></a></span>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Radars et caméras}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Alarme armée, quand un détecteur se déclenche (radar, zone d'alarme, contact…), l'agent prend 3 photos à 1 s d'écart sur les caméras cochées et sur les captures Jeedom indiquées (commande info dont la valeur est l'URL de l'image), les analyse, puis fait comme pour une intrusion. Rien n'est piloté : l'image est seulement lue.}}"></i></sup>
                                </label>
                                <div class="col-sm-8">
                                    <input type="hidden" class="eqLogicAttr" data-l1key="configuration" data-l2key="intr_detectors" />
                                    <div id="div_intrDet"></div>
                                    <a class="btn btn-default btn-xs" id="bt_intrDetAdd"><i class="fas fa-plus"></i> {{Ajouter un radar}}</a>
                                    <span class="help-block">{{Seulement quand l'alarme est armée. Dès le déclenchement : message « analyse en cours » et annonce sur l'enceinte. Puis RAS : « rien d'anormal » ; doute : photo ; intrusion : photo, lumières et suivi.}}</span>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Lumières à allumer}}</label>
                                <div class="col-sm-6">
                                    <div class="input-group">
                                        <textarea class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="intr_lights" rows="2" placeholder="#[Extérieur][Projecteur][On]#"></textarea>
                                        <span class="input-group-btn"><a class="btn btn-default" id="bt_intrLights" title="{{Ajouter une commande}}"><i class="fas fa-plus"></i></a></span>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Annonce sur l'enceinte}}</label>
                                <div class="col-sm-3">
                                    <div class="input-group">
                                        <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="intr_alexa_cmd" placeholder="{{Commande « parler »}}" />
                                        <span class="input-group-btn"><a class="btn btn-default" id="bt_intrAlexa"><i class="fas fa-list-alt"></i></a></span>
                                    </div>
                                </div>
                                <div class="col-sm-3">
                                    <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="intr_alexa_text" placeholder="{{Attention, vous êtes filmé. Le propriétaire est prévenu.}}" />
                                </div>
                                <div class="col-sm-1">
                                    <input class="eqLogicAttr form-control" type="number" min="0" max="100" data-l1key="configuration" data-l2key="intr_alexa_volume" placeholder="{{Vol.}}" title="{{Volume de l'annonce (0 à 100), vide = volume actuel}}" />
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Messages texte}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Les photos partent par la commande d'envoi de l'agent (onglet Sorties, envoi & programmation, ex. WhatsApp « Envoyer un média »). Mets ici la commande pour les messages sans photo, si elle est différente.}}"></i></sup>
                                </label>
                                <div class="col-sm-4">
                                    <div class="input-group">
                                        <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="intr_text_cmd" placeholder="{{Vide = commande d'envoi de l'agent}}" />
                                        <span class="input-group-btn"><a class="btn btn-default" id="bt_intrText"><i class="fas fa-list-alt"></i></a></span>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Suivi}}</label>
                                <div class="col-sm-8">
                                    <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="intr_follow" checked /> {{Après une intrusion : photo analysée toutes les 15 s des caméras qui voient quelqu'un, jusqu'au désarmement (10 min au plus)}}</label>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Vidéo de l'intrusion}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Intrusion ou doute : l'extrait vidéo des enregistrements Frigate autour du déclenchement est envoyé (environ 45 s après, le temps d'enregistrer l'« après »). Il faut que Frigate enregistre la caméra (record). Réduit en 720p si trop lourd et si ffmpeg est installé.}}"></i></sup>
                                </label>
                                <div class="col-sm-8">
                                    <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="intr_clip" checked /> {{Envoyer la vidéo}}</label>
                                    <span style="margin-left:15px"></span>
                                    <input class="eqLogicAttr form-control input-sm" type="number" min="5" max="120" style="display:inline-block;width:70px" data-l1key="configuration" data-l2key="intr_clip_before" placeholder="30" /> {{s avant}}
                                    <input class="eqLogicAttr form-control input-sm" type="number" min="5" max="120" style="display:inline-block;width:70px;margin-left:8px" data-l1key="configuration" data-l2key="intr_clip_after" placeholder="30" /> {{s après}}
                                </div>
                            </div>
                            <div class="alert alert-info col-sm-offset-3 col-sm-8">{{Fausse alerte : rien n'est envoyé, c'est noté dans le log ollamaAgent_journal. Intrusion ou doute : la photo encadrée et le verdict partent par la commande d'envoi. Intrusion : lumières, annonce, suivi. L'alarme elle-même n'est jamais touchée.}}</div>
                            <div class="clearfix"></div>
                            <div class="alert alert-info col-sm-offset-3 col-sm-8">{{La réponse doit commencer par INTRUSION, RAS ou DOUTE (voir le prompt). Le plugin remplit les commandes Verdict, Intrusion, Fausse alarme et Description. Mémoire coupée, agent prioritaire et modèle toujours chargé d'office.}}</div>
                            <div class="clearfix"></div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Contexte des caméras}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Une ligne par caméra : « Nom de la caméra : où elle est, ce qu'on y voit, ce qui est normal ». Ajouté à chaque analyse (intrusion, sonnette, questions) pour mieux situer et éviter les faux doutes. Le nom est celui de l'équipement caméra.}}"></i></sup>
                                </label>
                                <div class="col-sm-8">
                                    <textarea class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="cam_context" rows="5" placeholder="{{chien : séjour côté salle à manger ; le coussin blanc rond près de la baie vitrée est le panier du chien ; un escabeau est rangé contre la baie.
Caméra salon sud : salon, canapé à gauche ; la nuit, la porte-fenêtre à droite fait des reflets au sol : ce n'est pas quelqu'un.
Caméra interphone : rue devant le portail ; voitures et phares qui passent = normal ; une personne au portail = à signaler.}}"></textarea>
                                    <span class="help-block">{{Une ligne par caméra : « Nom : contexte ». Utilisé pour toutes les analyses de l'agent (intrusion, sonnette, questions comme « où est le chien ? »).}}</span>
                                </div>
                            </div>
                            <h4 class="col-sm-offset-1" style="margin-top:18px;border-bottom:1px solid rgba(128,128,128,.3);padding-bottom:4px"><i class="fas fa-bell"></i> {{Interphone : on sonne}}</h4>
                            <div class="col-sm-offset-1 help-block">{{Alarme armée ou non : photo → « qui c'est » → annonce sur l'enceinte si tu es là, photo et description sur WhatsApp si tu es absent.}}</div>
                            <div class="clearfix"></div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Sonnette et caméras}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Quand on sonne (ex. commande Sonnerie de l'interphone), l'agent prend 3 photos des caméras choisies, détermine qui c'est (livreur et société, facteur, visiteur, enfant…) et t'envoie la photo avec la description. Alarme armée ou non. Rien n'est piloté.}}"></i></sup>
                                </label>
                                <div class="col-sm-8">
                                    <input type="hidden" class="eqLogicAttr" data-l1key="configuration" data-l2key="intr_bells" />
                                    <div id="div_intrBell"></div>
                                    <a class="btn btn-default btn-xs" id="bt_intrBellAdd"><i class="fas fa-bell"></i> {{Ajouter une sonnette}}</a>
                                    <span class="help-block">{{Alarme armée ou non : une photo, « qui c'est », puis annonce sur l'enceinte si tu es là, photo et description sur WhatsApp si tu es absent. Une fois par 30 s au plus.}}</span>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Tu es là si}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Commande info de présence, suivie si besoin de ; et la condition (ex. #[Maison][GEO][Présence]# ; =1). Vide = la présence de l'agent Énergie ou Majordome. Inconnue = absent (WhatsApp).}}"></i></sup>
                                </label>
                                <div class="col-sm-6">
                                    <div class="input-group">
                                        <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="bell_presence" placeholder="#[Maison][GEO][Présence]# ; =1" />
                                        <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="bell_presence" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-sm-3 control-label">{{Annonce sur l'enceinte}}
                                    <sup><i class="fas fa-question-circle tooltips" title="{{Commande « parler » de l'enceinte (Alexa…) qui annonce qui sonne quand tu es là. Vide = l'enceinte des radars (plus haut).}}"></i></sup>
                                </label>
                                <div class="col-sm-6">
                                    <div class="input-group">
                                        <input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="bell_speaker_cmd" placeholder="{{Commande « parler »}}" />
                                        <span class="input-group-btn"><a class="btn btn-default oaPick" data-key="bell_speaker_cmd" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span>
                                    </div>
                                </div>
                                <div class="col-sm-2">
                                    <input class="eqLogicAttr form-control" type="number" min="0" max="100" data-l1key="configuration" data-l2key="bell_speaker_volume" placeholder="{{Volume}}" title="{{Volume de l'annonce (0 à 100), vide = volume actuel}}" />
                                </div>
                            </div>
                        </div>
                        <?php foreach (ollamaAgent::TYPE_PRESETS as $ptype => $plist) { ?>
                        <div class="typeOnly" data-types="<?php echo $ptype; ?>">
                            <legend><i class="fas fa-hand-pointer"></i> {{Boutons prêts à l'emploi}}</legend>
                            <div class="col-sm-offset-3 col-sm-8 help-block">{{Chaque bouton est une commande action de l'agent qui pose cette question ; la réponse arrive dans « Réponse ». Vide = question par défaut.}}</div>
                            <?php foreach ($plist as $plid => $pdef) { ?>
                            <div class="form-group">
                                <label class="col-sm-3 control-label"><?php echo htmlspecialchars($pdef[0]); ?></label>
                                <div class="col-sm-6">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="<?php echo $plid; ?>" placeholder="<?php echo htmlspecialchars($pdef[1]); ?>" />
                                </div>
                            </div>
                            <?php } ?>
                        </div>
                        <?php } ?>
                        <div class="typeOnly" data-types="general,majordome,repas,energie,agenda,surveillance,vision,robot,piscine">
                        <legend><i class="fas fa-paper-plane"></i> {{Envoyer la réponse}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Commande d'envoi}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Commande action de type message : Telegram, Pushover, annonce Alexa… Titre = nom de l'agent, message = réponse. Vide = pas d'envoi.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="notify_cmd" placeholder="{{Vide = pas d'envoi}}" />
                                    <span class="input-group-btn"><a class="btn btn-default" id="bt_selectNotifyCmd"><i class="fas fa-list-alt"></i></a></span>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Options}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="notify_no_errors" /> {{Ne pas envoyer les erreurs}}</label>
                                <label class="checkbox-inline typeOnly" data-types="vision"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="notify_ras" /> {{Envoyer aussi les RAS (fausses alarmes)}}</label>
                                <label class="checkbox-inline typeOnly" data-types="general,majordome,vision"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="notify_no_image" /> {{Sans l'image}}</label>
                            </div>
                        </div>
                        </div>
                        <div class="form-group"><div class="col-sm-offset-1 col-sm-10"><label class="checkbox-inline"><input type="checkbox" id="cb_oaAdvIA" /> <b>{{Réglages IA avancés}}</b> {{(instructions, outils, contexte, délais… : rarement utile)}}</label></div></div>
                        <div id="div_oaAdvIA" style="display:none">
                        <legend><i class="fas fa-sliders-h"></i> {{Réglages IA avancés}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Instructions Système (Rôle)}}</label>
                            <div class="col-sm-6">
                                <textarea class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="system_prompt" rows="4" placeholder="Rôle de l'agent ou laissez vide si piloté par un autre plugin."></textarea>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Contrôle des équipements (Tools)}}</label>
                            <div class="col-sm-6">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="device_control" /> {{Plus nécessaire : cocher des commandes dans « Actions exposées » (onglet Infos pour l'IA) suffit à les autoriser}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Sortie JSON structurée}}</label>
                            <div class="col-sm-6">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="json_format" /> {{Forcer une réponse JSON structurée (format: json)}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Désactiver le raisonnement (think: false)}}</label>
                            <div class="col-sm-6">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="disable_think" /> {{Réponse plus rapide sur les modèles type Qwen3 sur CPU}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Taille contexte (num_ctx)}}</label>
                            <div class="col-sm-2">
                                <input type="number" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="num_ctx" placeholder="0 = défaut" />
                            </div>
                            <label class="col-sm-2 control-label">{{Timeout (sec)}}</label>
                            <div class="col-sm-2">
                                <input type="number" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="timeout" placeholder="300" />
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Appels d'outils max}}</label>
                            <div class="col-sm-2">
                                <input type="number" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="max_turns" placeholder="8" />
                            </div>
                            <div class="col-sm-5 help-block">{{Nombre maximum d'allers-retours avec Ollama par demande (lecture de plugins, ajout agenda…).}}</div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Garder le modèle en mémoire}}</label>
                            <div class="col-sm-4">
                                <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="keep_model">
                                    <option value="">{{Défaut Ollama (5 min après la dernière demande)}}</option>
                                    <option value="permanent">{{Toujours chargé (réponse rapide, ex. vision)}}</option>
                                    <option value="decharger">{{Décharger juste après la réponse}}</option>
                                </select>
                            </div>
                            <div class="col-sm-5 help-block">{{« Toujours chargé » : rechargé automatiquement si un autre agent l'a fait sortir de la carte graphique.}}</div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Agent prioritaire}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="priority" /> {{Passe devant tout : interrompt les autres agents qui utilisent la carte graphique ; ils reprennent leur demande après (ex. vision)}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Calcul sur le processeur}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="cpu_only" /> {{N'utilise pas la carte graphique (plus lent, mais laisse toute la carte à la vision)}}</label>
                            </div>
                        </div>
                        </div>
                    </fieldset>
                </form>
            </div>

            <div role="tabpanel" class="tab-pane" id="machinestab">
                <br/>
                <div class="alert alert-info">{{Pour chaque machine : la commande du programme sélectionné (avant le départ), du programme en cours, de la température de lavage, de l'état (« Terminé »…) et de la puissance (W). Programme et température sont appris ensemble (« Coton · 40 °C » et « Coton · 60 °C » ont chacun leur courbe). Pendant chaque cycle, le démon relève la puissance toutes les 10 s et garde la courbe réelle par programme. Un programme déjà mesuré n'est pas réenregistré : supprime sa courbe pour la refaire. Vide = valeurs lues automatiquement dans le plugin hOn.}}</div>
                <form class="form-horizontal">
                <?php
                $oaFields = [
                    'prog_sel' => ['{{Programme sélectionné}}', 'fas fa-list-ol', '{{Programme choisi avant le départ (sert à prévoir kWh, durée et courbe)}}'],
                    'prog_run' => ['{{Programme en cours}}', 'fas fa-play', '{{Programme pendant le cycle (sert à ranger la courbe)}}'],
                    'temp' => ['{{Température de lavage}}', 'fas fa-thermometer-half', '{{Température du programme (°C) : gardée avec le programme, ex. « Coton · 40 °C »}}'],
                    'state' => ['{{État machine}}', 'fas fa-info-circle', '{{État en texte (« Terminé » = fin de cycle) ou numérique}}'],
                    'power' => ['{{Puissance (W)}}', 'fas fa-bolt', '{{Puissance instantanée (prise mesurée…) : courbe relevée toutes les 10 s}}'],
                ];
                foreach (ollamaAgent::curveAllMachines() as $oaMid => $oaM) {
                    $oaObj = $oaM->getObject();
                    echo '<fieldset style="border:1px solid rgba(128,128,128,.3);border-radius:4px;padding:8px 12px;margin-bottom:12px">'
                        . '<h4 style="margin:0 0 10px 0;border-bottom:1px solid rgba(128,128,128,.3);padding-bottom:6px"><i class="fas fa-tshirt"></i> ' . htmlspecialchars($oaM->getName()) . (is_object($oaObj) ? ' <small>(' . htmlspecialchars($oaObj->getName()) . ')</small>' : '') . '</h4>';
                    foreach ($oaFields as $oaK => $oaF) {
                        $oaKey = 'en_mach_' . $oaK . '_' . $oaMid;
                        echo '<div class="form-group"><label class="col-sm-3 control-label"><i class="' . $oaF[1] . '"></i> ' . $oaF[0] . '</label><div class="col-sm-8"><div class="input-group">'
                            . '<input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="' . $oaKey . '" placeholder="' . $oaF[2] . '" />'
                            . '<span class="input-group-btn"><a class="btn btn-default oaPick" data-key="' . $oaKey . '" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span></div></div></div>';
                    }
                    $oaCurves = ollamaAgent::cfgJson('en_curves_' . $oaMid, '{}') ?: [];
                    echo '<div class="form-group"><label class="col-sm-3 control-label"><i class="fas fa-chart-area"></i> {{Courbes apprises}}</label><div class="col-sm-8 oaCurves" data-machine="' . $oaMid . '">';
                    if (empty($oaCurves)) {
                        echo '<span class="help-block">{{Aucun cycle enregistré pour l\'instant (il faut la commande de puissance et un cycle complet).}}</span>';
                    } else {
                        // tableau compact (le plus récent en haut) ; un seul graphique, celui de la ligne choisie
                        uasort($oaCurves, function ($x, $y) {
                            return strcmp((string)($y['date'] ?? ''), (string)($x['date'] ?? ''));
                        });
                        echo '<input class="form-control input-sm oaCurveFilter" placeholder="{{Filtrer les programmes…}}" style="margin-bottom:6px;' . (count($oaCurves) < 6 ? 'display:none' : '') . '"/>'
                            . '<div style="max-height:260px;overflow:auto"><table class="table table-condensed table-hover" style="margin-bottom:6px"><thead><tr><th>{{Programme}}</th><th>kWh</th><th>{{Durée}}</th><th>{{Pic}}</th><th>{{Cycles}}</th><th>{{Dernier}}</th><th></th></tr></thead><tbody>';
                        $oaFirst = true;
                        foreach ($oaCurves as $oaProg => $oaP) {
                            echo '<tr class="oaCurveRow' . ($oaFirst ? ' info' : '') . '" style="cursor:pointer" data-prog="' . htmlspecialchars($oaProg) . '">'
                                . '<td>' . htmlspecialchars($oaProg) . '</td><td>' . str_replace('.', ',', (string)round($oaP['kwh'], 2)) . '</td><td>' . (int)$oaP['min'] . ' min</td><td>' . (int)$oaP['peak'] . ' W</td><td>' . (int)$oaP['n'] . '</td>'
                                . '<td><small>' . htmlspecialchars(substr((string)$oaP['date'], 0, 16)) . '</small></td>'
                                . '<td><a class="btn btn-xs btn-danger oaCurveDel" title="{{Oublier cette courbe}}"><i class="fas fa-trash"></i></a></td></tr>';
                            $oaFirst = false;
                        }
                        echo '</tbody></table></div>';
                        $oaFirst = true;
                        foreach ($oaCurves as $oaProg => $oaP) {
                            echo '<div class="oaCurveChart" data-prog="' . htmlspecialchars($oaProg) . '" style="' . ($oaFirst ? '' : 'display:none') . '"><small><b>' . htmlspecialchars($oaProg) . '</b></small>' . ollamaAgent::curveSvg($oaP['curve'] ?? [], 520, 90) . '</div>';
                            $oaFirst = false;
                        }
                    }
                    echo '</div></div></fieldset>';
                }
                if (empty(ollamaAgent::curveAllMachines())) {
                    echo '<div class="alert alert-warning">{{Aucune machine du plugin hOn trouvée.}}</div>';
                }
                ?>
                </form>
            </div>
            <div role="tabpanel" class="tab-pane" id="sendtab">
                <form class="form-horizontal">
                    <fieldset>
                        <div class="typeOnly" data-types="general,majordome,repas,energie,agenda,surveillance,vision,robot,piscine">
                        <legend><i class="fab fa-whatsapp"></i> {{Messagerie}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Répond sur la messagerie}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="msg_enable" /> {{Les messages reçus (jeeWhatsapp…) peuvent être envoyés à cet agent (réglages dans la configuration du plugin)}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Sujets de l'agent}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Aide l'IA à choisir le bon agent. Vide = description par défaut du type.}}"></i></sup>
                            </label>
                            <div class="col-sm-6">
                                <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="msg_description" placeholder="{{Ex. repas, menus, recettes, courses, frigo}}" />
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Mots-clés d'appel}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Un message qui commence par @mot ou « mot: » va directement à cet agent (@repas, @camera, @piscine…). Sinon, avec « @agent … », le message va à l'agent dont les mots-clés reviennent le plus ; en cas d'égalité, l'IA choisit.}}"></i></sup>
                            </label>
                            <div class="col-sm-4">
                                <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="msg_keywords" placeholder="{{Tes mots en plus, séparés par des virgules}}" />
                            </div>
                            <div class="col-sm-offset-3 col-sm-8 help-block">
                                {{Mots déjà compris pour ce type d'agent (le message va à l'agent dont les mots reviennent le plus ; égalité ou aucun mot : l'IA choisit) :}}
                                <?php foreach (ollamaAgentMessaging::TYPE_KEYWORDS as $oaT => $oaW) { ?>
                                <span class="typeOnly" data-types="<?php echo $oaT; ?>"><i><?php echo htmlspecialchars(implode(', ', $oaW)); ?></i></span>
                                <?php } ?>
                            </div>
                        </div>
                        </div>
                        <div class="typeOnly" data-types="general">
                        <legend><i class="fas fa-table"></i> {{Sorties structurées}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Champs}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Une ligne par champ : nom;type;description. Types : binaire, nombre, texte, liste(valeur1|valeur2). Une commande info est créée par champ à la sauvegarde. Après chaque réponse, l'agent les remplit (vide si l'information manque).}}"></i></sup>
                            </label>
                            <div class="col-sm-7">
                                <textarea class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="outputs" rows="5" placeholder="Lave-linge maintenant;binaire;1 s'il faut lancer le lave-linge maintenant&#10;Créneau conseillé;texte;heure conseillée pour lancer les machines, ex. 13h-15h&#10;Batterie ce soir;nombre;charge prévue de la batterie à 20 h, en %&#10;Chauffage;liste(eco|confort|arret);mode de chauffage conseillé"></textarea>
                                <span class="help-block">{{Ordre de mise à jour : les champs, puis Réponse. Déclenche ton scénario sur Réponse : les champs sont déjà à jour.}}</span>
                            </div>
                        </div>
                        </div>
                        <div class="typeOnly" data-types="general,majordome,repas,energie,agenda,surveillance">
                        <legend><i class="fas fa-clock"></i> {{Demandes programmées}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Programmation}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Une ligne par demande : heure;jours;demande. Jours : * = tous, 1-5 = lundi à vendredi, 6,7 = week-end. Lignes commençant par # ignorées.}}"></i></sup>
                            </label>
                            <div class="col-sm-7">
                                <textarea class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="schedules" rows="5" placeholder="07:00;1-5;Fais le briefing du matin&#10;18:30;5;Qu'est-ce qu'il reste à acheter pour les courses ?&#10;20:00;*;Bilan de la journée"></textarea>
                                <span class="help-block">{{La réponse arrive dans Réponse, et part sur la commande d'envoi si elle est réglée.}}</span>
                            </div>
                        </div>
                        </div>
                    </fieldset>
                </form>
            </div>

            <div role="tabpanel" class="tab-pane" id="memorytab">
                <form class="form-horizontal">
                    <fieldset>
                        <legend><i class="fas fa-comments"></i> {{Conversation}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Désactiver la mémoire}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="memory_disable" /> {{Chaque demande repart de zéro (pas de conversation, pas de notes)}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Échanges gardés}}</label>
                            <div class="col-sm-2">
                                <input type="number" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="memory_turns" placeholder="5" />
                            </div>
                            <label class="col-sm-2 control-label">{{Oublier après (min)}}</label>
                            <div class="col-sm-2">
                                <input type="number" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="memory_minutes" placeholder="30" />
                            </div>
                            <div class="col-sm-3 help-block">{{Minutes sans échange avant une nouvelle conversation (0 = jamais).}}</div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label"></label>
                            <div class="col-sm-8">
                                <a class="btn btn-default" id="bt_showConversation"><i class="fas fa-eye"></i> {{Voir la conversation}}</a>
                                <a class="btn btn-warning" id="bt_clearConversation"><i class="fas fa-eraser"></i> {{Nouvelle conversation}}</a>
                                <span class="help-block">{{Aussi possible avec la commande « Nouvelle conversation » ou en envoyant /oublie dans Demande.}}</span>
                            </div>
                        </div>
                        <pre id="pre_conversation" style="display:none; white-space:pre-wrap; max-height:400px; overflow-y:auto;"></pre>

                        <legend><i class="fas fa-sticky-note"></i> {{Notes permanentes (ce que l'agent retient)}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Notes écrites par l'agent}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="notes_agent_disable" /> {{Interdire à l'agent d'ajouter ou d'oublier des notes (outils retenir / oublier_note) : seules tes notes comptent}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Notes}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Une note par ligne, 40 au plus. Envoyées à chaque demande. Ex. : Foot tous les jeudis soir.}}"></i></sup>
                            </label>
                            <div class="col-sm-7">
                                <textarea class="form-control" id="ta_agentNotes" rows="10" placeholder="{{Une note par ligne}}"></textarea>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label"></label>
                            <div class="col-sm-7">
                                <a class="btn btn-success" id="bt_saveNotes"><i class="fas fa-save"></i> {{Enregistrer les notes}}</a>
                                <a class="btn btn-default" id="bt_reloadNotes"><i class="fas fa-sync"></i> {{Recharger}}</a>
                                <span id="span_notesState" style="margin-left:10px;"></span>
                            </div>
                        </div>
                    </fieldset>
                </form>
            </div>

            <div role="tabpanel" class="tab-pane" id="pluginstab">
                <form class="form-horizontal">
                    <fieldset>
                        <div class="typeOnly" data-types="general,majordome">
                        <legend><i class="fas fa-book-reader"></i> {{Lecture de Jeedom}}</legend>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Lecture totale}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="full_read" /> {{L'agent peut lire n'importe quelle commande info de Jeedom (outils chercher_commandes, lire_plugin sur tous les plugins). Lecture seule : aucune action.}}</label>
                            </div>
                        </div>
                        <div class="form-group typeOnly" data-types="general,majordome">
                            <label class="col-sm-3 control-label">{{Historique}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="history_tool" checked /> {{Outil lire_historique (statistiques, min / max avec l'heure, tendance, regroupement par jour…)}}</label>
                            </div>
                        </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Injecter dans le contexte}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="inject_plugins" /> {{Envoie directement l'état des plugins cochés à chaque demande (utile pour un modèle sans outils ; plus lent). Automatique si le modèle refuse les outils.}}</label>
                            </div>
                        </div>
                        <div class="typeOnly" data-types="general,majordome">
                        <legend><i class="fas fa-puzzle-piece"></i> {{Plugins lisibles par l'agent (outil lire_plugin)}}</legend>
                        <div class="typeOnly alert alert-info" data-types="energie">{{Coche tes plugins d'énergie (enerSol, Solcast, Victron…). L'agent Énergie lit leurs commandes et leur historique.}}</div>
                        <div style="max-height: 320px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; margin-bottom: 15px;">
                            <table class="table table-condensed table-hover">
                                <thead><tr><th style="width:50px;">{{Lire}}</th><th>{{Plugin}}</th><th>{{Id}}</th><th>{{Équipements actifs}}</th></tr></thead>
                                <tbody>
                                    <?php
                                    $highlight = ['repas', 'enersol', 'solcast', 'agenda', 'victron', 'victrongx', 'reveils', 'bonspoints'];
                                    $plugins = plugin::listPlugin(true);
                                    usort($plugins, function ($a, $b) use ($highlight) {
                                        $ha = in_array(strtolower($a->getId()), $highlight) ? 0 : 1;
                                        $hb = in_array(strtolower($b->getId()), $highlight) ? 0 : 1;
                                        return $ha == $hb ? strcasecmp($a->getName(), $b->getName()) : $ha - $hb;
                                    });
                                    $eqActive = [];
                                    foreach (eqLogic::all() as $eqY) {
                                        if ($eqY->getIsEnable()) {
                                            $eqActive[$eqY->getEqType_name()] = ($eqActive[$eqY->getEqType_name()] ?? 0) + 1;
                                        }
                                    }
                                    foreach ($plugins as $pl) {
                                        if ($pl->getId() == 'ollamaAgent') {
                                            continue;
                                        }
                                        $nb = $eqActive[$pl->getId()] ?? 0;
                                        $bold = in_array(strtolower($pl->getId()), $highlight);
                                        echo '<tr>';
                                        echo '<td><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="readable_plugins" data-l3key="' . htmlspecialchars($pl->getId()) . '" /></td>';
                                        echo '<td>' . ($bold ? '<b>' : '') . htmlspecialchars($pl->getName()) . ($bold ? '</b>' : '') . '</td>';
                                        echo '<td><code>' . htmlspecialchars($pl->getId()) . '</code></td>';
                                        echo '<td>' . $nb . '</td>';
                                        echo '</tr>';
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                        </div>
                        <div class="typeOnly" data-types="general,majordome">
                        <legend><i class="fas fa-utensils"></i> {{Repas}}</legend>
                        <div class="typeOnly alert alert-info" data-types="repas">{{Agent Repas : repas du jour, menu de la semaine, courses, frigo, carnet de recettes et goûts du plugin repas (lecture seule).}}</div>
                        <div class="form-group typeOnly" data-types="general,majordome">
                            <label class="col-sm-3 control-label">{{Outils repas}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="repas_enable" /> {{Lecture du plugin repas : repas du jour, menu de la semaine, courses, frigo, carnet de recettes, goûts (lecture seule)}}</label>
                                <?php if (!class_exists('repas')) echo '<span class="label label-warning">{{Plugin repas non installé}}</span>'; ?>
                            </div>
                        </div>
                        </div>
                        <div class="typeOnly" data-types="general,majordome,agenda">
                        <legend><i class="fas fa-calendar-alt"></i> {{Agenda}}</legend>
                        <div class="typeOnly alert alert-info" data-types="agenda">{{Agent Agenda : envoie par exemple « ajoute foot jeudi soir et Mamie dimanche midi » dans Demande. L'agent ajoute une ligne par évènement.}}</div>
                        <div class="form-group typeOnly" data-types="general,majordome">
                            <label class="col-sm-3 control-label">{{Lire et ajouter dans l'agenda}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="agenda_enable" /> {{Outils lire_agenda et ajouter_agenda (ex. « ajoute foot jeudi soir et restau samedi midi »)}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Commande « Ajouter » de l'agenda}}</label>
                            <div class="col-sm-5">
                                <div class="input-group">
                                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="agenda_cmd" placeholder="{{Vide = recherche automatique dans le plugin agenda}}" />
                                    <span class="input-group-btn">
                                        <a class="btn btn-default" id="bt_selectAgendaCmd"><i class="fas fa-list-alt"></i></a>
                                    </span>
                                </div>
                            </div>
                        </div>
                        </div>
                    </fieldset>
                </form>
            </div>

            <div role="tabpanel" class="tab-pane" id="healthtab">
                <form class="form-horizontal">
                    <fieldset>
                        <legend><i class="fas fa-heartbeat"></i> {{Surveillance de Jeedom}}</legend>
                        <div class="form-group typeOnly" data-types="general,majordome">
                            <label class="col-sm-3 control-label">{{Activer sur cet agent}}</label>
                            <div class="col-sm-8">
                                <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="health_enable" /> {{Crée les commandes Santé (mises à jour une fois par jour à 3 h, ou à la demande) et l'outil etat_jeedom. Sauvegarder pour créer les commandes.}}</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Consigne du « Bilan santé »}}</label>
                            <div class="col-sm-6">
                                <textarea class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="health_prompt" rows="3" placeholder="{{Ex. Fais un bilan court : d'abord ce qui est urgent, puis les piles à changer.}}"></textarea>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label"></label>
                            <div class="col-sm-6">
                                <a class="btn btn-info" id="bt_healthNow"><i class="fas fa-stethoscope"></i> {{Voir l'état maintenant}}</a>
                                <span class="help-block">{{Familles radio, délais, serveurs à surveiller : dans la configuration du plugin.}}</span>
                            </div>
                        </div>
                        <pre id="pre_healthResult" style="display:none; white-space:pre-wrap; max-height:500px; overflow-y:auto;"></pre>
                        <div class="typeOnly" data-types="surveillance">
                        <legend><i class="fas fa-eye"></i> {{Veilles de la maison}}</legend>
                        <div class="alert alert-info col-sm-offset-1 col-sm-10">{{Chaque veille surveille des commandes en continu (le démon réagit en quelques secondes) et te prévient par la commande d'envoi de l'agent. Les veilles urgentes (fuite d'eau, ou « Annonce » cochée) sont aussi annoncées sur l'enceinte si tu es là. Message seulement : l'agent n'agit sur rien, et ne touche jamais à l'alarme.}}</div>
                        <div class="clearfix"></div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Tu es là si}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Commande de présence ; condition (ex. #[Maison][GEO][Présence]# ; =1). Vide = la présence de l'agent Énergie ou Majordome.}}"></i></sup>
                            </label>
                            <div class="col-sm-6"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="sv_presence" placeholder="#[Maison][GEO][Présence]# ; =1" /><span class="input-group-btn"><a class="btn btn-default oaPick" data-key="sv_presence" data-type="info" data-mode="set"><i class="fas fa-list-alt"></i></a></span></div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Alarme armée si}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Commandes qui valent 1 quand l'alarme est armée (lecture seulement). Vide = celles de l'agent Vision.}}"></i></sup>
                            </label>
                            <div class="col-sm-6"><div class="input-group"><textarea class="eqLogicAttr form-control" rows="2" data-l1key="configuration" data-l2key="sv_alarm" placeholder="#[Alarme][Centrale Risco][P1 Armé]#"></textarea><span class="input-group-btn"><a class="btn btn-default oaPick" data-key="sv_alarm" data-type="info" data-mode="append"><i class="fas fa-plus"></i></a></span></div></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Annonce sur l'enceinte}}</label>
                            <div class="col-sm-5"><div class="input-group"><input class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="sv_speaker_cmd" placeholder="{{Commande « parler »}}" /><span class="input-group-btn"><a class="btn btn-default oaPick" data-key="sv_speaker_cmd" data-type="action" data-mode="set"><i class="fas fa-list-alt"></i></a></span></div></div>
                            <div class="col-sm-2"><input class="eqLogicAttr form-control" type="number" min="0" max="100" data-l1key="configuration" data-l2key="sv_speaker_volume" placeholder="{{Volume}}" /></div>
                        </div>
                        <div class="form-group">
                            <label class="col-sm-3 control-label">{{Mes veilles}}
                                <sup><i class="fas fa-question-circle tooltips" title="{{Une ligne par veille : choisis le type, donne un nom, la commande, et règle le seuil et la durée. Ajoute-en autant que tu veux (ex. une fin de cycle pour le lave-linge et une pour le sèche-linge).}}"></i></sup>
                            </label>
                            <div class="col-sm-8">
                                <input type="hidden" class="eqLogicAttr" data-l1key="configuration" data-l2key="sv_list" />
                                <div id="div_svList"></div>
                                <a class="btn btn-success btn-sm" id="bt_svAdd"><i class="fas fa-plus-circle"></i> {{Ajouter une veille}}</a>
                                <span class="help-block">{{Fuite d'eau : alerte tout de suite, rappel 10 min. Réfrigérateur, congélateur : au-dessus du seuil pendant la durée, annonce si tu es là, rappel 1 h. Valeur trop haute / trop basse : n'importe quelle commande et ton seuil. Ouvert / allumé trop longtemps : porte, fenêtre, lumière qui vaut 1 pendant la durée. Fin de cycle : commande « Mode machine » du plugin hOn, une ligne par machine. Sonde sans nouvelle : aucune nouvelle valeur pendant la durée. Démon de plugin arrêté : contrôle toutes les heures ; un message si le démon d'un plugin (gestion automatique activée) est arrêté, suivi d'une analyse par l'IA de l'agent (fin des logs du plugin, clés masquées), et un message quand il repart. Équation Jeedom : ta condition, écrite comme dans un scénario (#[Objet][Équipement][Commande]# == "Terminé", &&, ||, >, <, stateDuration()…) ; durée 0 = message une fois quand elle devient vraie, sinon quand elle est vraie depuis N min.}}</span>
                            </div>
                        </div>
                        </div>
                    </fieldset>
                </form>
            </div>

            <div role="tabpanel" class="tab-pane" id="exposedtab">
                <br>
                <?php
                // Rien de lourd ici : seulement le nombre d'équipements par plugin (les commandes sont chargées à la demande)
                $eqCountByType = [];
                foreach (eqLogic::all() as $eqX) {
                    if ($eqX->getEqType_name() != 'ollamaAgent') {
                        $eqCountByType[$eqX->getEqType_name()] = ($eqCountByType[$eqX->getEqType_name()] ?? 0) + 1;
                    }
                }
                $pluginNames = [];
                foreach (plugin::listPlugin(true) as $pl) {
                    $pluginNames[$pl->getId()] = $pl->getName();
                }
                uksort($eqCountByType, function ($x, $y) use ($pluginNames) {
                    return strcasecmp($pluginNames[$x] ?? $x, $pluginNames[$y] ?? $y);
                });
                ?>
                <!-- la sélection est enregistrée dans ces deux champs (liste d'ID séparés par des virgules) -->
                <input type="hidden" class="eqLogicAttr" data-l1key="configuration" data-l2key="exposed_list" id="in_exposedList" />
                <input type="hidden" class="eqLogicAttr" data-l1key="configuration" data-l2key="exposed_action_list" id="in_exposedActionList" />
                <legend><i class="fas fa-layer-group"></i> {{Par famille (types génériques)}}</legend>
                <div class="form-horizontal">
                    <div class="form-group">
                        <label class="col-sm-3 control-label">{{Familles}}
                            <sup><i class="fas fa-question-circle tooltips" title="{{Toutes les commandes typées ainsi dans Jeedom : actions (pilotage) et états (lecture, contrôle avant / après). Un nouvel appareil bien typé est pris tout seul. Sûreté (alarme, portes, garage) jamais ; appareils pilotés par les agents Énergie, Piscine ou Robot retirés d'office (coche-les à la main plus bas pour les ajouter quand même).}}"></i></sup>
                        </label>
                        <div class="col-sm-7">
                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="expose_families" data-l3key="light" /> {{Lumières}}</label>
                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="expose_families" data-l3key="flap" /> {{Volets}}</label>
                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="expose_families" data-l3key="energy" /> {{Prises}}</label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-3 control-label">{{Mesures (lecture)}}
                            <sup><i class="fas fa-question-circle tooltips" title="{{Lecture seulement : l'agent voit ces valeurs pour répondre (puissance = POWER et CONSUMPTION, température = TEMPERATURE et HUMIDITY, ouvertures = portes et fenêtres, présence, batteries). Plus il y en a, plus la demande est longue : coche ce qui sert à l'agent.}}"></i></sup>
                        </label>
                        <div class="col-sm-7">
                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="expose_families" data-l3key="power" /> {{Puissances et consommations}}</label>
                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="expose_families" data-l3key="temperature" /> {{Températures et humidité}}</label>
                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="expose_families" data-l3key="opening" /> {{Portes et fenêtres}}</label>
                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="expose_families" data-l3key="presence" /> {{Présence}}</label>
                            <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="expose_families" data-l3key="battery" /> {{Batteries des modules}}</label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-3 control-label">{{Sauf ces équipements}}
                            <sup><i class="fas fa-question-circle tooltips" title="{{Choisis une commande de l'équipement à retirer des familles (ex. la prise du lave-linge, pour ne pas couper une machine). Tout l'équipement est retiré.}}"></i></sup>
                        </label>
                        <div class="col-sm-7"><div class="input-group"><textarea class="eqLogicAttr form-control" rows="2" data-l1key="configuration" data-l2key="expose_except" placeholder="#[Salle de bain][Prise lave-linge][state]#"></textarea><span class="input-group-btn"><a class="btn btn-default oaPick" data-key="expose_except" data-type="" data-mode="append"><i class="fas fa-plus"></i></a></span></div></div>
                    </div>
                </div>
                <div class="alert alert-info">{{En plus des familles, les commandes cochées ci-dessous sont toujours données à l'IA (même un appareil retiré d'office).}}</div>
                <legend><i class="fas fa-puzzle-piece"></i> {{1. Choisis un ou plusieurs plugins}}</legend>
                <div id="div_exposedPlugins" style="margin-bottom:10px;">
                    <?php
                    foreach ($eqCountByType as $type => $nb) {
                        $label = $pluginNames[$type] ?? $type;
                        echo '<label class="btn btn-default btn-xs exposedPluginBtn" style="margin:2px;" data-plugin="' . htmlspecialchars($type) . '" title="' . $nb . ' {{équipement(s)}}">';
                        echo '<input type="checkbox" class="eqLogicAttr cb_exposedPlugin" style="display:none;" data-l1key="configuration" data-l2key="exposed_view_plugins" data-l3key="' . htmlspecialchars($type) . '" data-plugin="' . htmlspecialchars($type) . '" /> ';
                        echo htmlspecialchars($label) . ' <span class="badge exposedPluginBadge" data-plugin="' . htmlspecialchars($type) . '"></span>';
                        echo '</label>';
                    }
                    ?>
                </div>
                <legend><i class="fas fa-check-square"></i> {{2. Coche les commandes utiles}}</legend>
                <div class="row">
                    <div class="col-sm-5">
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fas fa-search"></i></span>
                            <input type="text" class="form-control" id="in_searchExposedCmd" placeholder="{{Affiner : batterie, salon temperature…}}" />
                        </div>
                    </div>
                    <div class="col-sm-7">
                        <label class="checkbox-inline" style="margin-top:6px;">
                            <input type="checkbox" id="cb_onlyCheckedCmds" /> {{Seulement les cochées (tous plugins)}}
                        </label>
                        <a class="btn btn-default btn-xs" id="bt_checkVisibleCmds" style="margin-left:8px;"><i class="far fa-check-square"></i> {{Cocher les infos affichées}}</a>
                        <a class="btn btn-default btn-xs" id="bt_uncheckVisibleCmds"><i class="far fa-square"></i> {{Décocher les infos affichées}}</a>
                        <span class="label label-info" id="span_exposedCount" style="margin-left:8px;"></span>
                    </div>
                </div>
                <div class="alert alert-info" id="div_exposedHint" style="margin-top:10px;"></div>

                <legend><i class="fas fa-eye"></i> {{Commandes Infos exposées (lecture contexte)}}
                    <sup><i class="fas fa-question-circle tooltips" title="{{Les infos cochées sont lues à chaque question posée à cet agent et données à l'IA (Ollama ou Claude), avec leur valeur actuelle. Chaque agent a sa propre liste.}}"></i></sup>
                </legend>
                <div style="max-height: 450px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; margin-bottom: 15px;">
                    <table class="table table-condensed table-hover" id="table_exposedCmds">
                        <thead>
                            <tr>
                                <th style="width: 50px;">{{Lire}}</th>
                                <th>{{Objet}}</th>
                                <th>{{Équipement}}</th>
                                <th>{{Commande Info}}</th>
                                <th>{{Valeur actuelle}}</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>

                <div class="typeOnly" data-types="general,majordome">
                <legend><i class="fas fa-bolt"></i> {{Commandes Actions exposées (pilotage via outils / Device control)}}</legend>
                <div style="max-height: 260px; overflow-y: auto; border: 1px solid #ddd; padding: 10px;">
                    <table class="table table-condensed table-hover" id="table_exposedActionCmds">
                        <thead>
                            <tr>
                                <th style="width: 50px;">{{Action}}</th>
                                <th>{{Objet}}</th>
                                <th>{{Équipement}}</th>
                                <th>{{Commande Action}}</th>
                                <th>{{Sous-type}}</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
                </div>
            </div>

            <div role="tabpanel" class="tab-pane" id="commandtab">
                <table id="table_cmd" class="table table-bordered table-condensed">
                    <thead>
                        <tr>
                            <th>{{Nom}}</th>
                            <th>{{Type}}</th>
                            <th>{{Action}}</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php include_file('desktop', 'ollamaAgent', 'js', 'ollamaAgent'); ?>
<?php include_file('core', 'plugin.template', 'js'); ?>
