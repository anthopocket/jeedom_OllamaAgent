<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
require_once dirname(__FILE__) . '/../core/class/ollamaAgent.class.php';
if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}
?>
<form class="form-horizontal" id="div_ollamaAgentConfig">
    <fieldset>
        <legend><i class="fas fa-server"></i> {{Ollama}}</legend>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{URL du serveur Ollama}}</label>
            <div class="col-lg-4">
                <input class="configKey form-control" id="in_ollamaUrl" data-l1key="ollama_url" placeholder="http://192.168.1.50:11434" />
            </div>
            <div class="col-lg-4">
                <a class="btn btn-info" id="bt_testOllama"><i class="fas fa-vial"></i> {{Tester la connexion Ollama}}</a>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label"></label>
            <div class="col-lg-6" id="div_ollamaTestResult"></div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Arrêt}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Arrêter : coupe toutes les demandes en cours (agents, plugin repas…), Ollama et Claude, puis décharge les modèles. Décharger : libère la carte graphique sans arrêter les demandes.}}"></i></sup>
            </label>
            <div class="col-lg-6">
                <a class="btn btn-danger" id="bt_stopAll"><i class="fas fa-stop"></i> {{Arrêter les demandes en cours}}</a>
                <a class="btn btn-warning" id="bt_unloadAll"><i class="fas fa-eject"></i> {{Décharger les modèles}}</a>
                <div id="div_stopResult" style="margin-top:5px;"></div>
            </div>
        </div>

        <legend><i class="fas fa-cloud"></i> {{Claude (abonnement Pro/Max, pour ce qui n'est pas sensible)}}</legend>
        <div class="alert alert-info col-lg-offset-4 col-lg-6">{{1) Installe les dépendances du plugin (Claude Code). 2) Clique sur « Connecter mon abonnement Claude », connecte-toi avec ton compte, puis colle ici le code affiché : le jeton est enregistré tout seul. Claude ne fait que répondre : il ne lit rien et n'agit sur rien dans Jeedom, l'agent lui donne les infos.}}</div>
        <div class="clearfix"></div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Compte Claude}}</label>
            <div class="col-lg-6">
                <a class="btn btn-primary" id="bt_claudeLogin"><i class="fas fa-link"></i> {{Connecter mon abonnement Claude}}</a>
                <div id="div_claudeLoginStep2" style="display:none;margin-top:10px;">
                    <p>{{1. Ouvre ce lien et connecte-toi :}} <a id="a_claudeLoginUrl" target="_blank" rel="noopener">{{page de connexion Claude}}</a></p>
                    <p>{{2. Colle le code affiché après la connexion :}}</p>
                    <div class="input-group">
                        <input type="text" class="form-control" id="in_claudeLoginCode" placeholder="{{code}}" />
                        <span class="input-group-btn"><a class="btn btn-success" id="bt_claudeLoginCode"><i class="fas fa-check"></i> {{Valider le code}}</a></span>
                    </div>
                </div>
                <div id="div_claudeLoginMsg" style="margin-top:8px;"></div>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Jeton Claude (setup-token)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Rempli tout seul par le bouton « Connecter mon abonnement Claude » (ou colle un jeton obtenu avec claude setup-token sur ton PC). L'usage passe sur le crédit mensuel « Agent SDK » de l'abonnement.}}"></i></sup>
            </label>
            <div class="col-lg-4">
                <input type="password" autocomplete="new-password" class="configKey form-control" id="in_claudeToken" data-l1key="claude_token" placeholder="sk-ant-oat01-..." />
            </div>
            <div class="col-lg-4">
                <a class="btn btn-info" id="bt_testClaude"><i class="fas fa-vial"></i> {{Tester Claude}}</a>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label"></label>
            <div class="col-lg-6" id="div_claudeTestResult"></div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Modèle Claude}}</label>
            <div class="col-lg-3">
                <input class="configKey form-control" id="in_claudeModel" data-l1key="claude_model" placeholder="sonnet" />
            </div>
            <div class="col-lg-5 help-block">{{sonnet (conseillé), haiku (moins cher, plus rapide) ou opus.}}</div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Secours Ollama}}</label>
            <div class="col-lg-6">
                <input type="checkbox" class="configKey" data-l1key="claude_fallback" checked />
                <span class="help-block">{{Si Claude ne répond pas (pas d'internet, quota, panne), la demande repart sur le modèle Ollama de l'agent, sur la carte graphique : la vision en cours finit, est déchargée, puis rechargée juste après la réponse.}}</span>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Images vers Claude (essais)}}</label>
            <div class="col-lg-6">
                <input type="checkbox" class="configKey" data-l1key="claude_images" />
                <span class="help-block" style="color:var(--al-warning-color, #e67e22)">{{Décoché (conseillé) : les images ne quittent jamais la maison, elles sont analysées par Ollama. Coché : les images des agents dont le Moteur IA est Claude (y compris l'agent Vision et les photos d'intrusion) partent vers Claude. Pour tester sans carte graphique ; à décocher ensuite.}}</span>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Mots sensibles (mode Auto)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Séparés par des virgules. En mode Auto, une demande qui contient l'un de ces mots reste sur Ollama. Les images, la vision et la surveillance restent toujours en local.}}"></i></sup>
            </label>
            <div class="col-lg-6">
                <input class="configKey form-control" data-l1key="claude_sensitive_words" placeholder="alarme,caméra,camera,intrusion,présence,presence,absent,code,mot de passe,adresse,santé,médecin" />
            </div>
        </div>

        <legend><i class="fas fa-shield-alt"></i> {{Sûreté de la maison}}</legend>
        <div class="alert alert-warning col-lg-offset-4 col-lg-6">{{Aucun agent (Ollama ou Claude) ne peut agir sur la sûreté de la maison, même si la commande est cochée : alarme (Risco), caméras (Frigate), interphone et ouverture de porte (Hikdoor), modes de la maison, serrures, portail, garage, sirènes, accès à distance (VPN, SSH). Ces commandes ne lui sont jamais proposées et sont refusées si elle les demande.}}</div>
        <div class="clearfix"></div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Autres éléments protégés}}
                <sup><i class="fas fa-question-circle tooltips" title="{{En plus de la liste ci-dessus : ID de commandes ou d'équipements (#123#), ou mots du nom (ex. volet RDC, chaudière), séparés par des virgules.}}"></i></sup>
            </label>
            <div class="col-lg-6">
                <input class="configKey form-control" data-l1key="safety_extra" placeholder="#1234#, #567#, chaudière" />
            </div>
        </div>

        <legend><i class="fab fa-whatsapp"></i> {{Messagerie (jeeWhatsapp, Telegram…)}}</legend>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Répondre aux messages reçus}}</label>
            <div class="col-lg-6">
                <input type="checkbox" class="configKey" data-l1key="msg_enable" />
                <span class="help-block">{{Chaque message reçu est envoyé au bon agent (ceux qui ont « Répond sur la messagerie » coché), puis la réponse est renvoyée à l'expéditeur.}}</span>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Équipement jeeWhatsapp}}</label>
            <div class="col-lg-4">
                <select class="configKey form-control" data-l1key="msg_jw_eq" id="sel_msgJwEq">
                    <option value="">{{Aucun (autre plugin : commandes ci-dessous)}}</option>
                    <?php
                    if (class_exists('jeewhatsapp')) {
                        foreach (eqLogic::byType('jeewhatsapp') as $jw) {
                            echo '<option value="' . $jw->getId() . '">' . htmlspecialchars($jw->getHumanName()) . '</option>';
                        }
                    }
                    ?>
                </select>
            </div>
            <div class="col-lg-4">
                <label class="checkbox-inline msgJwOnly"><input type="checkbox" class="configKey" data-l1key="msg_private" /> {{Répondre en privé (sinon dans le groupe canal)}}</label>
            </div>
        </div>
        <?php
        foreach (ollamaAgentMessaging::warnings() as $w) {
            echo '<div class="alert alert-warning col-lg-offset-4 col-lg-6">' . htmlspecialchars($w) . '</div><div class="clearfix"></div>';
        }
        ?>
        <div class="msgGenericOnly">
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Commande info « message reçu »}}</label>
            <div class="col-lg-5">
                <div class="input-group">
                    <input class="configKey form-control" data-l1key="msg_in_cmd" placeholder="#[Maison][WhatsApp][Dernier message]#" />
                    <span class="input-group-btn"><a class="btn btn-default bt_selectMsgCmd" data-key="msg_in_cmd" data-type="info"><i class="fas fa-list-alt"></i></a></span>
                </div>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Commande info « expéditeur »}}</label>
            <div class="col-lg-5">
                <div class="input-group">
                    <input class="configKey form-control" data-l1key="msg_from_cmd" placeholder="#[Maison][WhatsApp][Expéditeur]#" />
                    <span class="input-group-btn"><a class="btn btn-default bt_selectMsgCmd" data-key="msg_from_cmd" data-type="info"><i class="fas fa-list-alt"></i></a></span>
                </div>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Commande action « répondre »}}</label>
            <div class="col-lg-5">
                <div class="input-group">
                    <input class="configKey form-control" data-l1key="msg_reply_cmd" placeholder="#[Maison][WhatsApp][Envoyer]#" />
                    <span class="input-group-btn"><a class="btn btn-default bt_selectMsgCmd" data-key="msg_reply_cmd" data-type="action"><i class="fas fa-list-alt"></i></a></span>
                </div>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Titre de la réponse}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Champ titre de la commande répondre. #agent# = nom de l'agent, #expediteur# = expéditeur du message (si ton plugin attend le destinataire dans le titre).}}"></i></sup>
            </label>
            <div class="col-lg-3">
                <input class="configKey form-control" data-l1key="msg_reply_title" placeholder="{{Vide (ou #expediteur#)}}" />
            </div>
            <div class="col-lg-4">
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="msg_prefix_agent" checked /> {{Nom de l'agent devant la réponse}}</label>
            </div>
        </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Quand répondre}}</label>
            <div class="col-lg-4">
                <select class="configKey form-control" data-l1key="msg_trigger_mode">
                    <option value="keyword">{{Seulement quand on l'appelle (@agent ou mot d'appel)}}</option>
                    <option value="always">{{À tous les messages}}</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Mots d'appel}}
                <sup><i class="fas fa-question-circle tooltips" title="{{En début de message, séparés par des virgules. Ex. « ia qu'est-ce qu'on mange ? ». @nom-de-l'agent marche toujours, ainsi que /agents et /oublie.}}"></i></sup>
            </label>
            <div class="col-lg-3">
                <input class="configKey form-control" data-l1key="msg_trigger_words" placeholder="ia" />
            </div>
            <label class="col-lg-2 control-label">{{Suite sans mot d'appel (min)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Après une réponse, les messages suivants vont au même agent sans mot d'appel pendant ce nombre de minutes, comptées depuis la réponse (« enregistre-la », « et samedi aussi »). Conseillé : 15. 0 = toujours exiger le mot d'appel.}}"></i></sup>
            </label>
            <div class="col-lg-1">
                <input class="configKey form-control" data-l1key="msg_followup_min" placeholder="0" />
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Expéditeurs autorisés}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Numéros, identifiants WhatsApp (LID) ou profils jeeWhatsapp (user_mapping), séparés par des virgules. Vide = personne. * = tout le monde (déconseillé). Un expéditeur refusé est écrit dans le log ollamaAgent, à recopier ici.}}"></i></sup>
            </label>
            <div class="col-lg-5">
                <input class="configKey form-control" data-l1key="msg_allowed" placeholder="+33612345678" />
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Agent par défaut}}</label>
            <div class="col-lg-3">
                <select class="configKey form-control" data-l1key="msg_default_agent">
                    <option value="">{{Automatique}}</option>
                    <?php
                    foreach (eqLogic::byType('ollamaAgent') as $eq) {
                        echo '<option value="' . $eq->getId() . '">' . htmlspecialchars($eq->getName()) . '</option>';
                    }
                    ?>
                </select>
            </div>
            <div class="col-lg-5 help-block">{{Si l'IA n'arrive pas à choisir.}}</div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Modèle pour le tri}}</label>
            <div class="col-lg-3">
                <input class="configKey form-control" data-l1key="msg_router_model" placeholder="{{Vide = modèle de l'agent par défaut}}" />
            </div>
            <div class="col-lg-5">
                <label class="checkbox-inline"><input type="checkbox" class="configKey" data-l1key="msg_ack" /> {{Accusé de réception (« ⏳ Repas réfléchit… »)}}</label>
            </div>
        </div>

        <legend><i class="fas fa-heartbeat"></i> {{Surveillance de Jeedom}}</legend>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Serveurs à surveiller}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Un par ligne : Nom;adresse;port. Sans port = ping, avec port = test TCP.}}"></i></sup>
            </label>
            <div class="col-lg-6">
                <textarea class="configKey form-control" data-l1key="health_servers" rows="7" placeholder="Proxmox;192.168.1.10;8006&#10;Ollama;192.168.1.50;11434&#10;Mosquitto;192.168.1.60;1883&#10;Frigate;192.168.1.70;5000&#10;SearXNG;192.168.1.80;8080&#10;Box internet;192.168.1.1"></textarea>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Pinger les équipements IP}}</label>
            <div class="col-lg-6">
                <input type="checkbox" class="configKey" data-l1key="ping_ip" checked />
                <span class="help-block">{{Équipements dont la configuration contient une adresse IP (ip, host, addr…). Ping en parallèle, 1 s max.}}</span>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Patience réseau}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Ping : un essai rapide, puis pour ceux qui ne répondent pas, N essais avec ce délai. Port : 2 essais avec ce délai. Un équipement IP ou un serveur n'est déclaré hors ligne qu'après le nombre de contrôles ratés de suite indiqué (un contrôle par jour à 3 h, ou à la demande).}}"></i></sup>
            </label>
            <div class="col-lg-2"><div class="input-group"><span class="input-group-addon">{{Ping}}</span><input class="configKey form-control" data-l1key="ping_timeout" placeholder="3" /><span class="input-group-addon">s</span></div></div>
            <div class="col-lg-2"><div class="input-group"><span class="input-group-addon">{{Essais}}</span><input class="configKey form-control" data-l1key="ping_count" placeholder="3" /></div></div>
            <div class="col-lg-2"><div class="input-group"><span class="input-group-addon">{{Port}}</span><input class="configKey form-control" data-l1key="tcp_timeout" placeholder="5" /><span class="input-group-addon">s</span></div></div>
            <div class="col-lg-2"><div class="input-group"><span class="input-group-addon">{{Ratés de suite}}</span><input class="configKey form-control" data-l1key="net_fail_count" placeholder="1" /></div></div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Types Zigbee}}</label>
            <div class="col-lg-6">
                <input class="configKey form-control" data-l1key="types_zigbee" placeholder="zigbee,z2m,zigbee2mqtt,deconz,zigate,zhaJeedom" />
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Types Z-Wave}}</label>
            <div class="col-lg-6">
                <input class="configKey form-control" data-l1key="types_zwave" placeholder="zwavejs,openzwave,zwave" />
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Types Bluetooth}}</label>
            <div class="col-lg-6">
                <input class="configKey form-control" data-l1key="types_bt" placeholder="blea,ble,theengs" />
                <span class="help-block">{{Identifiants de plugins (eqType), séparés par des virgules. Vide = valeurs par défaut.}}</span>
            </div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Délai sans communication (min)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Utilisé quand l'équipement n'a pas de délai d'alerte réglé dans Jeedom.}}"></i></sup>
            </label>
            <div class="col-lg-2"><div class="input-group"><span class="input-group-addon">Zigbee</span><input class="configKey form-control" data-l1key="timeout_zigbee" placeholder="240" /></div></div>
            <div class="col-lg-2"><div class="input-group"><span class="input-group-addon">Z-Wave</span><input class="configKey form-control" data-l1key="timeout_zwave" placeholder="240" /></div></div>
            <div class="col-lg-2"><div class="input-group"><span class="input-group-addon">BT</span><input class="configKey form-control" data-l1key="timeout_bt" placeholder="60" /></div></div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Équipements sur pile (min)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Contacts de fenêtre, détecteurs… : ils ne communiquent qu'au changement d'état ou au réveil. Délai utilisé s'il n'y a pas de délai d'alerte réglé dans Jeedom. 1500 min = 25 h.}}"></i></sup>
            </label>
            <div class="col-lg-2"><input class="configKey form-control" data-l1key="timeout_battery" placeholder="1500" /></div>
            <div class="col-lg-6 help-block">{{Zigbee2MQTT : basé sur « Dernière communication » (last_seen) de Z2M. Z-Wave JS : basé sur « Statut nœud » (mort = hors ligne). Les autres : délai d'alerte Jeedom de l'équipement, sinon ces délais.}}</div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Routeurs Zigbee2MQTT (min)}}
                <sup><i class="fas fa-question-circle tooltips" title="{{Modules sur secteur (prises, éclairages, volets) : hors ligne s'ils n'ont pas été vus par Zigbee2MQTT depuis ce délai (12 h par défaut : un éclairage qu'on ne touche pas peut rester 3 h sans rien envoyer), et encore 10 min plus tard.}}"></i></sup>
            </label>
            <div class="col-lg-2"><input class="configKey form-control" data-l1key="timeout_router" placeholder="720" /></div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{Seuils}}</label>
            <div class="col-lg-2"><div class="input-group"><span class="input-group-addon">{{Pile ≤}}</span><input class="configKey form-control" data-l1key="battery_threshold" placeholder="20" /><span class="input-group-addon">%</span></div></div>
        </div>
        <div class="form-group">
            <label class="col-lg-4 control-label">{{ID d'équipements à ignorer}}</label>
            <div class="col-lg-6">
                <input class="configKey form-control" data-l1key="ignore_ids" placeholder="12,45,78" />
            </div>
        </div>
    </fieldset>
</form>

<script>
/* JavaScript pur avec les fonctions du Core Jeedom 4.4+ : cette page est affichée par la gestion des plugins */
domUtils(function() {
    var root = document.getElementById('div_ollamaAgentConfig');
    if (!root) {
        return;
    }

    function msgMode() {
        var sel = root.querySelector('#sel_msgJwEq');
        var jw = !!sel && sel.jeeValue() !== '';
        root.querySelectorAll('.msgGenericOnly').forEach(function(el) { el.style.display = jw ? 'none' : ''; });
        root.querySelectorAll('.msgJwOnly').forEach(function(el) { el.style.display = jw ? '' : 'none'; });
    }
    var sel = root.querySelector('#sel_msgJwEq');
    if (sel) {
        sel.addEventListener('change', msgMode);
    }
    // le Core remplit les champs après l'affichage : on recalcule un peu plus tard
    setTimeout(msgMode, 300);
    setTimeout(msgMode, 1200);

    root.querySelectorAll('.bt_selectMsgCmd').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            var key = btn.getAttribute('data-key');
            var filter = btn.getAttribute('data-type') == 'action' ? {type: 'action', subType: 'message'} : {type: 'info'};
            jeedom.cmd.getSelectModal({cmd: filter}, function(result) {
                var field = root.querySelector('.configKey[data-l1key="' + key + '"]');
                field.jeeValue(result.human);
                field.triggerEvent('change');
            });
        });
    });

    var claudeAjax = function(data, ok) {
        var msg = root.querySelector('#div_claudeLoginMsg');
        domUtils.ajax({
            type: 'POST',
            url: 'plugins/ollamaAgent/core/ajax/ollamaAgent.ajax.php',
            data: data,
            dataType: 'json',
            global: false,
            error: function(request, status, error) {
                msg.innerHTML = '';
                var sp = document.createElement('span');
                sp.className = 'label label-danger';
                sp.textContent = 'Erreur Ajax : ' + error;
                msg.appendChild(sp);
            },
            success: function(d) {
                if (d.state != 'ok') {
                    msg.innerHTML = '';
                    var sp = document.createElement('span');
                    sp.className = 'label label-danger';
                    sp.textContent = d.result;
                    msg.appendChild(sp);
                    return;
                }
                ok(d.result);
            }
        });
    };
    var btl = root.querySelector('#bt_claudeLogin');
    if (btl) {
        btl.addEventListener('click', function(e) {
            e.preventDefault();
            root.querySelector('#div_claudeLoginMsg').innerHTML = '<i class="fas fa-spinner fa-spin"></i> {{Préparation du lien…}}';
            claudeAjax({action: 'claudeLoginStart'}, function(r) {
                root.querySelector('#a_claudeLoginUrl').setAttribute('href', r.url);
                root.querySelector('#div_claudeLoginStep2').style.display = '';
                root.querySelector('#div_claudeLoginMsg').innerHTML = '';
                window.open(r.url, '_blank');
            });
        });
    }
    var btlc = root.querySelector('#bt_claudeLoginCode');
    if (btlc) {
        btlc.addEventListener('click', function(e) {
            e.preventDefault();
            var msg = root.querySelector('#div_claudeLoginMsg');
            msg.innerHTML = '<i class="fas fa-spinner fa-spin"></i> {{Vérification du code…}}';
            claudeAjax({action: 'claudeLoginCode', code: root.querySelector('#in_claudeLoginCode').value}, function(r) {
                root.querySelector('#div_claudeLoginStep2').style.display = 'none';
                root.querySelector('#in_claudeLoginCode').value = '';
                root.querySelector('#in_claudeToken').value = r.token;
                msg.innerHTML = '';
                var sp = document.createElement('span');
                sp.className = 'label label-success';
                sp.textContent = '{{Abonnement Claude connecté, jeton enregistré}} (' + r.masked + ')';
                msg.appendChild(sp);
            });
        });
    }
    var stopAction = function(action, label) {
        var out = root.querySelector('#div_stopResult');
        out.innerHTML = '<span class="label label-warning"><i class="fas fa-spinner fa-spin"></i> ' + label + '</span>';
        domUtils.ajax({
            type: 'POST',
            url: 'plugins/ollamaAgent/core/ajax/ollamaAgent.ajax.php',
            data: {action: action},
            dataType: 'json',
            global: false,
            error: function(request, status, error) {
                out.innerHTML = '';
                var d = document.createElement('div');
                d.className = 'alert alert-danger';
                d.textContent = 'Erreur Ajax : ' + error;
                out.appendChild(d);
            },
            success: function(data) {
                out.innerHTML = '';
                var d = document.createElement('div');
                d.className = 'alert ' + (data.state == 'ok' ? 'alert-success' : 'alert-danger');
                d.textContent = data.result;
                out.appendChild(d);
            }
        });
    };
    var bts = root.querySelector('#bt_stopAll');
    if (bts) {
        bts.addEventListener('click', function(e) {
            e.preventDefault();
            stopAction('stopAll', '{{Arrêt en cours…}}');
        });
    }
    var btu = root.querySelector('#bt_unloadAll');
    if (btu) {
        btu.addEventListener('click', function(e) {
            e.preventDefault();
            stopAction('unloadAll', '{{Déchargement…}}');
        });
    }
    var btc = root.querySelector('#bt_testClaude');
    if (btc) {
        btc.addEventListener('click', function(e) {
            e.preventDefault();
            var out = root.querySelector('#div_claudeTestResult');
            out.innerHTML = '<span class="label label-warning"><i class="fas fa-spinner fa-spin"></i> {{Test en cours...}}</span>';
            var show = function(ok, text) {
                var div = document.createElement('div');
                div.className = 'alert ' + (ok ? 'alert-success' : 'alert-danger');
                div.style.marginTop = '5px';
                div.textContent = text;
                out.empty();
                out.appendChild(div);
            };
            domUtils.ajax({
                type: 'POST',
                url: 'plugins/ollamaAgent/core/ajax/ollamaAgent.ajax.php',
                data: {action: 'testClaude', token: root.querySelector('#in_claudeToken').jeeValue(), model: root.querySelector('#in_claudeModel').jeeValue()},
                dataType: 'json',
                global: false,
                error: function(request, status, error) {
                    show(false, 'Erreur Ajax : ' + error);
                },
                success: function(data) {
                    show(data.state == 'ok', data.result);
                }
            });
        });
    }
    var bt = root.querySelector('#bt_testOllama');
    if (bt) {
        bt.addEventListener('click', function(e) {
            e.preventDefault();
            var out = root.querySelector('#div_ollamaTestResult');
            out.innerHTML = '<span class="label label-warning"><i class="fas fa-spinner fa-spin"></i> {{Test en cours...}}</span>';
            var show = function(ok, text) {
                var div = document.createElement('div');
                div.className = 'alert ' + (ok ? 'alert-success' : 'alert-danger');
                div.style.marginTop = '5px';
                div.textContent = text;
                out.empty();
                out.appendChild(div);
            };
            domUtils.ajax({
                type: 'POST',
                url: 'plugins/ollamaAgent/core/ajax/ollamaAgent.ajax.php',
                data: {action: 'testConnection', url: root.querySelector('#in_ollamaUrl').jeeValue()},
                dataType: 'json',
                global: false,
                error: function(request, status, error) {
                    show(false, 'Erreur Ajax : ' + error);
                },
                success: function(data) {
                    show(data.state == 'ok', data.result);
                }
            });
        });
    }
});
</script>
