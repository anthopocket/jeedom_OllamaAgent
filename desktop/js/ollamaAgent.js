/* ollamaAgent — JavaScript pur (sans jQuery) avec les fonctions du Core Jeedom 4.4+ (info.json : require 4.4) */

/* ---------- Outils ---------- */

function oaQ(sel, root) {
    return (root || document).querySelector(sel);
}

function oaQA(sel, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(sel));
}

/** Lit ou écrit la valeur d'un champ (jeeValue du Core) */
function oaVal(el, v) {
    if (!el) {
        return v === undefined ? '' : undefined;
    }
    if (v === undefined) {
        return el.jeeValue();
    }
    el.jeeValue(v);
    el.triggerEvent('change');
}

function oaShown(el) {
    return !!el && el.style.display !== 'none';
}

function oaToggle(el, show) {
    if (el) {
        el.style.display = show ? '' : 'none';
    }
}

function oaAlert(message, level) {
    jeeDialog.toast({message: message, level: level || 'info'});
}

/** Appel Ajax au plugin, par domUtils.ajax du Core (il ajoute lui-même le jeton Jeedom) */
function oaAjax(data, onSuccess) {
    domUtils.ajax({
        type: 'POST',
        url: 'plugins/ollamaAgent/core/ajax/ollamaAgent.ajax.php',
        data: data,
        dataType: 'json',
        global: false,
        error: function(request, status, error) {
            oaAlert('Erreur Ajax : ' + error, 'danger');
        },
        success: function(res) {
            if (!res || res.state != 'ok') {
                oaAlert('Erreur : ' + (res && res.result ? res.result : 'réponse invalide'), 'danger');
                if (onSuccess) {
                    onSuccess(null, res);
                }
                return;
            }
            if (onSuccess) {
                onSuccess(res.result, res);
            }
        }
    });
}

/** Choix d'une commande Jeedom dans la fenêtre standard, résultat écrit dans le champ */
/** Ajoute une commande choisie à une liste (une par ligne) */
function oaAppendCmd(filter, key) {
    var target = oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="' + key + '"]');
    jeedom.cmd.getSelectModal({cmd: filter}, function(result) {
        var cur = String(oaVal(target) || '').trim();
        oaVal(target, (cur !== '' ? cur + '\n' : '') + result.human);
    });
}

/** Caméras surveillées : les cases décochées vont dans intr_cams_off */
/* Caméras Frigate choisies avec le bouton (sélecteur d'équipements du plugin Frigate) : [{id, n}] */
function oaCamList(raw) {
    var l = [];
    try {
        l = JSON.parse(raw || '[]');
    } catch (e) {
        l = [];
    }
    return (Array.isArray(l) ? l : []).map(function(c) {
        return typeof c === 'object' && c ? {id: String(c.id), n: c.n || ('#' + c.id)} : {id: String(c), n: '#' + c};
    });
}

function oaCamChips(list, target) {
    return list.map(function(c, i) {
        return '<span class="label label-info" style="display:inline-block;margin:2px 4px 2px 0;font-size:12px">' + oaEsc(c.n)
            + ' <a class="oaCamDel" data-target="' + target + '" data-i="' + i + '" style="color:inherit;cursor:pointer" title="{{Retirer}}">×</a></span>';
    }).join('');
}

/* Caméras Frigate contre-vérifiées par Vision : intr_cams_sel = [{id, n}] */
function oaFrigCamsRender(raw) {
    var list = oaCamList(typeof raw === 'string' ? raw : JSON.stringify(raw || []));
    var h = oaQ('.eqLogicAttr[data-l2key="intr_cams_sel"]');
    if (h) {
        oaVal(h, list.length ? JSON.stringify(list) : '');
    }
    var div = oaQ('#div_intrFrigCams');
    if (div) {
        div.innerHTML = list.length ? list.map(function(c, i) {
            return '<span class="label label-info" style="display:inline-block;margin:2px 4px 2px 0;font-size:12px">' + oaEsc(c.n)
                + ' <a class="oaFrigTest" data-cam="' + oaEsc(c.id) + '" style="color:inherit;cursor:pointer" title="{{Tester : récupère l\'image sur le serveur Frigate, l\'analyse et t\'envoie le résultat}}"><i class="fas fa-vial"></i></a>'
                + ' <a class="oaCamDel" data-target="frig" data-i="' + i + '" style="color:inherit;cursor:pointer" title="{{Retirer}}">×</a></span>';
        }).join('') : '<span style="opacity:.7">{{Aucune caméra choisie : rien n\'est contre-vérifié}}</span>';
    }
}

/* Détecteurs associés à des caméras : intr_detectors = [{cmd: "#…#", cams: [{id, n}], caps: "…"}] */

/* deux listes de même forme : détecteurs (alarme armée) et sonnettes (toujours) */
var OA_DET_KINDS = {det: {div: '#div_intrDet', key: 'intr_detectors'}, bell: {div: '#div_intrBell', key: 'intr_bells'}};

function oaDetKind(el) {
    var row = el && el.closest ? el.closest('[data-kind]') : null;
    return row ? row.getAttribute('data-kind') : 'det';
}

function oaDetLoad(kind) {
    kind = kind || 'det';
    var list = [];
    try {
        list = JSON.parse(oaVal(oaQ('.eqLogicAttr[data-l2key="' + OA_DET_KINDS[kind].key + '"]')) || '[]');
    } catch (e) {
        list = [];
    }
    return Array.isArray(list) ? list : [];
}

function oaDetRender(list, kind) {
    kind = kind || 'det';
    var div = oaQ(OA_DET_KINDS[kind].div);
    if (!div) {
        return;
    }
    div.innerHTML = '';
    list.forEach(function(d, i) {
        var row = document.createElement('div');
        row.className = 'oaDetRow';
        row.setAttribute('data-kind', kind);
        row.style.cssText = 'border:1px solid rgba(128,128,128,.3);border-radius:4px;padding:5px;margin-bottom:5px';
        var top = document.createElement('div');
        top.className = 'input-group input-group-sm';
        var inp = document.createElement('input');
        inp.className = 'form-control oaDetCmd';
        inp.placeholder = kind === 'bell' ? '{{Sonnette (commande info, ex. Sonnerie de l\'interphone)}}' : '{{Détecteur (commande info)}}';
        inp.value = d.cmd || '';
        var span = document.createElement('span');
        span.className = 'input-group-btn';
        span.innerHTML = '<a class="btn btn-default oaDetPick" title="{{Choisir}}"><i class="fas fa-list-alt"></i></a><a class="btn btn-success oaDetTest" title="{{Photos, analyse et message WhatsApp maintenant (sans lumières, annonce ni suivi)}}"><i class="fas fa-vial"></i> {{Tester}}</a><a class="btn btn-danger oaDetDel" title="{{Supprimer}}"><i class="fas fa-trash"></i></a>';
        top.appendChild(inp);
        top.appendChild(span);
        row.appendChild(top);
        var box = document.createElement('div');
        box.style.marginTop = '4px';
        row.oaCams = oaCamList(JSON.stringify(d.cams || []));
        box.innerHTML = '<span class="oaDetChips">' + oaCamChips(row.oaCams, 'det') + '</span>'
            + '<a class="btn btn-default btn-xs oaCamAdd" data-target="det"><i class="fas fa-video"></i> {{Caméra Frigate}}</a>';
        row.appendChild(box);
        var cap = document.createElement('div');
        cap.className = 'input-group input-group-sm';
        cap.style.marginTop = '4px';
        var capIn = document.createElement('input');
        capIn.className = 'form-control oaDetCaps';
        capIn.placeholder = '{{Captures Jeedom : commande info dont la valeur est l\'URL de l\'image (ex. SNAPSHOT LIVE), séparées par ;}}';
        capIn.value = d.caps || '';
        var capBtn = document.createElement('span');
        capBtn.className = 'input-group-btn';
        capBtn.innerHTML = '<a class="btn btn-default oaDetCapPick" title="{{Ajouter une capture}}"><i class="fas fa-camera"></i> {{Capture}}</a>';
        cap.appendChild(capIn);
        cap.appendChild(capBtn);
        row.appendChild(cap);
        div.appendChild(row);
    });
}

function oaDetSave(kind) {
    kind = kind || 'det';
    var list = [];
    oaQA(OA_DET_KINDS[kind].div + ' .oaDetRow').forEach(function(row) {
        list.push({cmd: row.querySelector('.oaDetCmd').value.trim(), cams: row.oaCams || [], caps: row.querySelector('.oaDetCaps').value.trim()});
    });
    oaVal(oaQ('.eqLogicAttr[data-l2key="' + OA_DET_KINDS[kind].key + '"]'), list.length ? JSON.stringify(list) : '');
    return list;
}

/* ---------- Veilles de l'agent Surveillance : sv_list = [{on, type, nom, cmd, seuil, duree}] ---------- */
var OA_SV_TYPES = {
    eau: {l: '{{Fuite d\'eau}}', seuil: '', duree: '', cmd: '{{Détecteur d\'eau (vaut 1 en cas de fuite)}}', inv: 1},
    alerte: {l: '{{Alerte (incendie, panne de la centrale…)}}', seuil: '', duree: '0', cmd: '{{Commande info qui vaut 1 en cas d\'alerte (ex. Risco › Z1 Alarme, Trouble alimentation)}}', inv: 1},
    depart: {l: '{{Ouvert à mon départ}}', seuil: '', duree: '10', cmd: '{{Portes et fenêtres, plusieurs à la suite (bouton liste pour en ajouter)}}', inv: 1, multi: 1},
    soir: {l: '{{Ouvert le soir}}', seuil: '23:00', duree: '', cmd: '{{Portes et fenêtres, plusieurs à la suite (bouton liste pour en ajouter)}}', inv: 1, multi: 1, u: '{{heure}}'},
    horsligne: {l: '{{Équipement hors ligne (contrôle une fois par jour à 9 h)}}', seuil: 'ip,zigbee,zwave,bluetooth', duree: '720', cmd: '{{Équipements à ignorer : noms ou morceaux de nom séparés par des virgules (ex. Ping mesh)}}', nopick: 1, u: '{{familles}}'},
    chauffe: {l: '{{Ouvert pendant que le chauffage tourne}}', seuil: '', duree: '10', cmd: '{{Portes et fenêtres, plusieurs à la suite (bouton liste pour en ajouter)}}', inv: 1, multi: 1},
    alarme: {l: '{{Absent, alarme pas armée}}', seuil: '', duree: '15', cmd: ''},
    frigo: {l: '{{Réfrigérateur trop chaud}}', seuil: '8', duree: '30', cmd: '{{Sonde de température du réfrigérateur}}', u: '°C'},
    haute: {l: '{{Congélateur trop chaud}}', seuil: '-12', duree: '30', cmd: '{{Sonde de température du congélateur}}', u: '°C'},
    sup: {l: '{{Valeur trop haute}}', seuil: '?', duree: '15', cmd: '{{Commande info}}'},
    inf: {l: '{{Valeur trop basse}}', seuil: '?', duree: '15', cmd: '{{Commande info}}'},
    ouvert: {l: '{{Ouvert / allumé trop longtemps}}', seuil: '', duree: '30', cmd: '{{Porte, fenêtre, lumière (vaut 1 quand ouvert / allumé)}}', inv: 1, multi: 1},
    muette: {l: '{{Sonde sans nouvelle}}', seuil: '', duree: '120', cmd: '{{Sonde ou capteur}}'},
    fin: {l: '{{Fin de cycle hOn}}', seuil: '', duree: '', cmd: '{{Commande « Mode machine » du plugin hOn}}'},
    demon: {l: '{{Démon de plugin arrêté}}', seuil: '', duree: '', cmd: '{{Plugins à ignorer, séparés par des virgules (ex. mcpia, enerSol) ; vide = tous}}', nopick: 1},
    equation: {l: '{{Équation Jeedom}}', seuil: '', duree: '0', cmd: '{{Condition comme dans un scénario, ex. #[Salle de bain][Lave-linge][État machine]# == "Terminé"}}', eq: 1}
};

function oaSvLegacy(conf) {
    var rows = [];
    ['eau', 'alarme', 'frigo', 'basse', 'haute', 'muette', 'fin'].forEach(function(t) {
        if (String(conf['sv_' + t + '_on'] || '0') !== '1') {
            return;
        }
        if (t === 'alarme') {
            rows.push({on: 1, type: 'alarme'});
            return;
        }
        String(conf['sv_' + t + '_cmds'] || '').split(/[\r\n;,]+/).forEach(function(c) {
            if (c.trim() !== '') {
                rows.push({on: 1, type: t === 'basse' ? 'inf' : t, cmd: c.trim(), seuil: conf['sv_' + t + '_seuil'] || ''});
            }
        });
    });
    return rows;
}

function oaSvLoad(conf) {
    var raw = conf ? conf.sv_list : undefined;
    var list = null;
    if (Array.isArray(raw)) {
        list = raw;
    } else if (typeof raw === 'string' && raw.trim() !== '') {
        try { list = JSON.parse(raw); } catch (e) { list = null; }
    }
    if (!Array.isArray(list)) {
        list = oaSvLegacy(conf || {});
    }
    oaSvRender(list);
    oaSvSave();
}

function oaSvRender(list) {
    var div = oaQ('#div_svList');
    if (!div) {
        return;
    }
    div.innerHTML = '';
    list.forEach(function(w) {
        var t = OA_SV_TYPES[w.type] ? w.type : 'sup';
        var row = document.createElement('div');
        row.className = 'oaSvRow';
        row.style.cssText = 'border:1px solid rgba(128,128,128,.3);border-radius:4px;padding:5px;margin-bottom:5px';
        var opts = Object.keys(OA_SV_TYPES).map(function(k) {
            return '<option value="' + k + '"' + (k === t ? ' selected' : '') + '>' + OA_SV_TYPES[k].l + '</option>';
        }).join('');
        row.innerHTML = '<div style="display:flex;gap:5px;align-items:center;flex-wrap:wrap">'
            + '<label class="checkbox-inline" style="margin:0"><input type="checkbox" class="oaSvOn"' + (w.on === undefined || w.on ? ' checked' : '') + '/> {{Active}}</label>'
            + '<select class="form-control input-sm oaSvType" style="width:auto">' + opts + '</select>'
            + '<input class="form-control input-sm oaSvNom" style="flex:1;min-width:120px" placeholder="{{Nom (ex. Lave-linge, Frigo cuisine)}}"/>'
            + '<a class="btn btn-success btn-sm oaSvTest" title="{{Envoie le message tel qu\'il partirait}}"><i class="fas fa-vial"></i> {{Tester}}</a>'
            + '<a class="btn btn-danger btn-sm oaSvDel" title="{{Supprimer}}"><i class="fas fa-trash"></i></a></div>'
            + '<div class="input-group input-group-sm oaSvCmdBox" style="margin-top:4px"><input class="form-control oaSvCmd"/><span class="input-group-btn"><a class="btn btn-default oaSvPick"><i class="fas fa-list-alt"></i></a></span></div>'
            + '<div class="oaSvSensBox" style="margin-top:4px"><div class="oaSvSens"></div>'
            + '<a class="btn btn-default btn-xs oaSvPick"><i class="fas fa-plus"></i> {{Capteur}}</a> '
            + '<a class="btn btn-default btn-xs oaSvGen" title="{{Ajoute les commandes de type générique Porte, Fenêtre, Garage, Portail (contacts zigbee inversés d\'office)}}"><i class="fas fa-magic"></i> {{Toutes mes portes et fenêtres (types génériques)}}</a></div>'
            + '<div style="margin-top:4px;display:flex;gap:10px;flex-wrap:wrap">'
            + '<span class="oaSvSeuilBox">{{Seuil}} <input class="form-control input-sm oaSvSeuil" style="display:inline-block;width:80px"/> <span class="oaSvUnit"></span></span>'
            + '<label class="checkbox-inline oaSvInvBox" style="margin:0" title="{{À cocher si le capteur vaut 1 quand c\'est fermé (contacts zigbee) ou 0 en cas d\'alerte}}"><input type="checkbox" class="oaSvInv"/> {{Inversé (1 = fermé)}}</label>'
            + '<span class="oaSvDureeBox">{{pendant}} <input type="number" min="0" class="form-control input-sm oaSvDuree" style="display:inline-block;width:80px"/> {{min}} <span class="oaSvDureeHelp" style="opacity:.7">{{(0 = dès qu\'elle devient vraie)}}</span></span></div>'
            + '<input class="form-control input-sm oaSvMsg" style="margin-top:4px" placeholder="{{Message (ex. ✅ Lave-linge terminé) ; {valeur} = résultat de l\'équation}}"/>';
        row.querySelector('.oaSvNom').value = w.nom || '';
        row.querySelector('.oaSvCmd').value = w.cmd || '';
        row.querySelector('.oaSvSeuil').value = w.seuil !== undefined ? w.seuil : '';
        row.querySelector('.oaSvDuree').value = w.duree !== undefined ? w.duree : '';
        row.querySelector('.oaSvMsg').value = w.message || '';
        row.querySelector('.oaSvInv').checked = !!w.inv;
        if ((OA_SV_TYPES[t] || {}).multi && w.inv) {
            // ancienne case « Inversé » de la veille (2.68.0) : reportée sur chaque capteur
            row.querySelector('.oaSvInv').checked = false;
            row.querySelector('.oaSvCmd').value = oaSvSensItems(row).map(function(i) { return (i.inv ? '' : '!') + i.ref; }).join(' ; ');
        }
        oaSvApply(row);
        div.appendChild(row);
    });
}

/* champs visibles et valeurs proposées selon le type */
function oaSvApply(row) {
    var t = OA_SV_TYPES[row.querySelector('.oaSvType').value] || OA_SV_TYPES.sup;
    row.querySelector('.oaSvCmdBox').style.display = t.cmd ? '' : 'none';
    row.querySelector('.oaSvCmd').placeholder = t.cmd;
    row.querySelector('.oaSvPick').style.display = t.nopick ? 'none' : '';
    row.querySelector('.oaSvSeuilBox').style.display = t.seuil !== '' ? '' : 'none';
    row.querySelector('.oaSvSeuil').placeholder = t.seuil === '?' ? '' : t.seuil;
    row.querySelector('.oaSvUnit').textContent = t.u || '';
    row.querySelector('.oaSvDureeBox').style.display = t.duree !== '' ? '' : 'none';
    row.querySelector('.oaSvDuree').placeholder = t.duree;
    row.querySelector('.oaSvMsg').style.display = t.eq ? '' : 'none';
    row.querySelector('.oaSvDureeHelp').style.display = t.eq ? '' : 'none';
    row.querySelector('.oaSvInvBox').style.display = t.inv && !t.multi ? '' : 'none';
    row.querySelector('.oaSvCmdBox').style.display = t.cmd && !t.multi ? '' : 'none';
    row.querySelector('.oaSvSensBox').style.display = t.multi ? '' : 'none';
    if (t.multi) {
        oaSvSensRender(row);
    }
}

/* Portes et fenêtres d'une veille : une ligne par capteur avec sa case « Inversé » (rangé dans la commande : « ! » devant = inversé) */
function oaSvSensItems(row) {
    return row.querySelector('.oaSvCmd').value.split(/\s*;\s*/).filter(function(x) { return x.trim() !== ''; }).map(function(x) {
        x = x.trim();
        return {inv: x.charAt(0) === '!', ref: x.replace(/^!+/, '')};
    });
}

function oaSvSensWrite(row, items) {
    var seen = {};
    row.querySelector('.oaSvCmd').value = items.filter(function(i) {
        var k = i.ref;
        return seen[k] ? false : (seen[k] = 1);
    }).map(function(i) { return (i.inv ? '!' : '') + i.ref; }).join(' ; ');
    oaSvSensRender(row);
    oaSvSave();
}

function oaSvSensRender(row) {
    var box = row.querySelector('.oaSvSens');
    box.innerHTML = '';
    oaSvSensItems(row).forEach(function(it, i) {
        var d = document.createElement('div');
        d.style.cssText = 'display:flex;gap:8px;align-items:center;margin-bottom:2px';
        d.innerHTML = '<span style="flex:1"></span><label class="checkbox-inline" style="margin:0" title="{{À cocher si ce capteur vaut 1 quand c\'est fermé (contacts zigbee)}}"><input type="checkbox" class="oaSvSensInv"/> {{Inversé}}</label><a class="btn btn-danger btn-xs oaSvSensDel"><i class="fas fa-times"></i></a>';
        d.querySelector('span').textContent = it.ref.replace(/^#\[|\]#$/g, '').split('][').join(' › ');
        d.querySelector('.oaSvSensInv').checked = it.inv;
        d.setAttribute('data-i', i);
        box.appendChild(d);
    });
}

function oaSvRow(row) {
    return {on: row.querySelector('.oaSvOn').checked ? 1 : 0, type: row.querySelector('.oaSvType').value, nom: row.querySelector('.oaSvNom').value.trim(),
        cmd: row.querySelector('.oaSvCmd').value.trim(), seuil: row.querySelector('.oaSvSeuil').value.trim(), duree: row.querySelector('.oaSvDuree').value.trim(),
        message: row.querySelector('.oaSvMsg').value.trim(), inv: row.querySelector('.oaSvInv').checked ? 1 : 0};
}

function oaSvSave() {
    var list = oaQA('#div_svList .oaSvRow').map(oaSvRow);
    var h = oaQ('.eqLogicAttr[data-l2key="sv_list"]');
    if (h) {
        oaVal(h, JSON.stringify(list));
    }
    return list;
}

/* Courbes des machines : un seul graphique (ligne cliquée), filtre, suppression d'une courbe */
if (!window.__ollamaAgentCurveEvents) {
    window.__ollamaAgentCurveEvents = true;
    document.addEventListener('click', function(e) {
        var del = e.target && e.target.closest ? e.target.closest('.oaCurveDel') : null;
        var row = e.target && e.target.closest ? e.target.closest('.oaCurveRow') : null;
        if (!row) {
            return;
        }
        var box = row.closest('.oaCurves');
        var prog = row.getAttribute('data-prog');
        e.preventDefault();
        if (del) {
            if (!confirm('{{Oublier la courbe apprise de}} « ' + prog + ' » ?')) {
                return;
            }
            oaAjax({action: 'curveDelete', machine: box.getAttribute('data-machine'), prog: prog}, function(r) {
                if (r === null) {
                    return;
                }
                row.remove();
                box.querySelectorAll('.oaCurveChart').forEach(function(c) {
                    if (c.getAttribute('data-prog') === prog) {
                        c.remove();
                    }
                });
            });
            return;
        }
        box.querySelectorAll('.oaCurveRow').forEach(function(r) {
            r.classList.toggle('info', r === row);
        });
        box.querySelectorAll('.oaCurveChart').forEach(function(c) {
            c.style.display = c.getAttribute('data-prog') === prog ? '' : 'none';
        });
    });
    document.addEventListener('input', function(e) {
        if (!e.target || !e.target.classList || !e.target.classList.contains('oaCurveFilter')) {
            return;
        }
        var q = e.target.value.toLowerCase();
        e.target.closest('.oaCurves').querySelectorAll('.oaCurveRow').forEach(function(r) {
            r.style.display = r.getAttribute('data-prog').toLowerCase().indexOf(q) === -1 ? 'none' : '';
        });
    });
}

/* Veilles : événements posés une seule fois (Jeedom recharge ce script à chaque ouverture de l'agent ; sinon « Ajouter une veille » en ajoutait 2) */
if (!window.__ollamaAgentSvEvents) {
    window.__ollamaAgentSvEvents = true;
    document.addEventListener('change', function(e) {
        var row = e.target && e.target.closest ? e.target.closest('.oaSvRow') : null;
        if (row) {
            if (e.target.classList.contains('oaSvType')) {
                oaSvApply(row);
            }
            if (e.target.classList.contains('oaSvSensInv')) {
                var items = oaSvSensItems(row);
                items[+e.target.closest('[data-i]').getAttribute('data-i')].inv = e.target.checked;
                oaSvSensWrite(row, items);
                return;
            }
            oaSvSave();
        }
    });
    document.addEventListener('click', function(e) {
        var el = e.target && e.target.closest ? e.target.closest('.oaSvSensDel, .oaSvGen') : null;
        var row = el ? el.closest('.oaSvRow') : null;
        if (!row) {
            return;
        }
        e.preventDefault();
        if (el.classList.contains('oaSvSensDel')) {
            var items = oaSvSensItems(row);
            items.splice(+el.closest('[data-i]').getAttribute('data-i'), 1);
            oaSvSensWrite(row, items);
            return;
        }
        oaAjax({action: 'watchGeneric', kind: 'ouvrants'}, function(list) {
            if (!list || !list.length) {
                oaAlert('{{Aucune commande de type générique Porte, Fenêtre, Garage ou Portail.}}', 'warning');
                return;
            }
            var items = oaSvSensItems(row);
            list.forEach(function(c) {
                items.push({inv: !!c.inv, ref: '#' + c.human + '#'});
            });
            oaSvSensWrite(row, items);
        });
    });
    document.addEventListener('input', function(e) {
        if (e.target && e.target.closest && e.target.closest('.oaSvRow')) {
            oaSvSave();
        }
    });
    document.addEventListener('click', function(e) {
        var el = e.target && e.target.closest ? e.target.closest('#bt_svAdd, .oaSvDel, .oaSvPick, .oaSvTest') : null;
        if (!el) {
            return;
        }
        e.preventDefault();
        if (el.id === 'bt_svAdd') {
            var l = oaSvSave();
            l.push({on: 1, type: 'sup'});
            oaSvRender(l);
            oaSvSave();
            return;
        }
        var row = el.closest('.oaSvRow');
        if (el.classList.contains('oaSvDel')) {
            row.remove();
            oaSvSave();
        } else if (el.classList.contains('oaSvPick')) {
            jeedom.cmd.getSelectModal({cmd: {type: 'info'}}, function(r) {
                var inp = row.querySelector('.oaSvCmd');
                if (row.querySelector('.oaSvType').value === 'equation') {
                    // équation : la commande est insérée là où est le curseur
                    var p = inp.selectionStart !== null && inp.selectionStart !== undefined ? inp.selectionStart : inp.value.length;
                    inp.value = inp.value.slice(0, p) + r.human + inp.value.slice(p);
                } else if ((OA_SV_TYPES[row.querySelector('.oaSvType').value] || {}).multi) {
                    var items = oaSvSensItems(row); // plusieurs capteurs dans la même veille
                    items.push({inv: false, ref: r.human});
                    oaSvSensWrite(row, items);
                    return;
                } else {
                    inp.value = r.human;
                }
                oaSvSave();
            });
        } else {
            oaAjax({action: 'watchTest', id: oaAgentId(), watch: JSON.stringify(oaSvRow(row))}, function(r) {
                if (r !== null) {
                    oaAlert(r || '{{Envoyé}}', 'success');
                }
            });
        }
    });
}

function oaSelectCmd(filter, target) {
    jeedom.cmd.getSelectModal({cmd: filter}, function(result) {
        oaVal(target, result.human);
    });
}

/* ---------- Tableau des commandes de l'agent ---------- */

function addCmdToTable(_cmd) {
    if (!isset(_cmd)) {
        var _cmd = {configuration: {}};
    }
    if (!isset(_cmd.configuration)) {
        _cmd.configuration = {};
    }
    var tr = '<td><input class="cmdAttr form-control input-sm" data-l1key="id" style="display:none;"><input class="cmdAttr form-control input-sm" data-l1key="name"></td>';
    tr += '<td><span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span><span class="subType" subType="' + init(_cmd.subType) + '"></span></td>';
    tr += '<td>';
    if (is_numeric(_cmd.id)) {
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> ';
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>';
    }
    tr += '</td>';
    // modèle du Core 4.4 : createElement + innerHTML + setJeeValues + appendChild
    let newRow = document.createElement('tr');
    newRow.classList.add('cmd');
    newRow.setAttribute('data-cmd_id', init(_cmd.id));
    newRow.innerHTML = tr;
    newRow.setJeeValues(_cmd, '.cmdAttr');
    document.getElementById('table_cmd').querySelector('tbody').appendChild(newRow);
    jeedom.cmd.changeType(newRow, init(_cmd.subType));
}

/* ---------- Filtre des commandes exposées ---------- */

function ollamaAgentFold(t) {
    return String(t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
}

// mêmes équivalents français / anglais que le filtre de l'agent (lire_plugin)
var OLLAMA_AGENT_SYNONYMS = {
    batterie: ['batterie', 'battery', 'batt', 'soc'],
    charge: ['charge', 'soc', 'charging'],
    solaire: ['solaire', 'solar', 'pv', 'mppt', 'yield'],
    production: ['production', 'pv', 'solar', 'yield', 'mppt'],
    consommation: ['consommation', 'consumption', 'conso', 'load'],
    puissance: ['puissance', 'power'],
    reseau: ['reseau', 'grid', 'linky'],
    tension: ['tension', 'voltage'],
    courant: ['courant', 'current'],
    temperature: ['temperature', 'temp'],
    prevision: ['prevision', 'forecast', 'estimate']
};

function ollamaAgentWordMatch(word, text) {
    var alts = OLLAMA_AGENT_SYNONYMS[word] || [word];
    return alts.some(function(a) { return text.indexOf(a) !== -1; });
}

/* Sélection des commandes exposées : gardée ici, enregistrée dans deux champs cachés (liste d'ID) */
var oaExposed = {info: {}, action: {}, loadedPlugins: {}, rendered: {}};

function oaIdsFrom(list, legacy) {
    var out = {};
    if (typeof list === 'string') {
        list.split(',').forEach(function(id) {
            id = id.trim();
            if (/^\d+$/.test(id)) {
                out[id] = true;
            }
        });
        return out;
    }
    // ancien format : une case par commande {id: '1'}
    if (legacy && typeof legacy === 'object') {
        Object.keys(legacy).forEach(function(id) {
            if (legacy[id] == 1) {
                out[id] = true;
            }
        });
    }
    return out;
}

function oaSaveExposed() {
    var info = document.getElementById('in_exposedList');
    var action = document.getElementById('in_exposedActionList');
    if (info) {
        info.jeeValue(Object.keys(oaExposed.info).join(','));
        info.triggerEvent('change');
    }
    if (action) {
        action.jeeValue(Object.keys(oaExposed.action).join(','));
        action.triggerEvent('change');
    }
}

function oaEsc(t) {
    var d = document.createElement('div');
    d.textContent = t == null ? '' : String(t);
    return d.innerHTML;
}

function oaRenderRows(rows) {
    var tInfo = oaQ('#table_exposedCmds tbody');
    var tAction = oaQ('#table_exposedActionCmds tbody');
    if (!tInfo || !tAction) {
        return;
    }
    var fragInfo = document.createDocumentFragment();
    var fragAction = document.createDocumentFragment();
    rows.forEach(function(r) {
        if (oaExposed.rendered[r.id]) {
            return;
        }
        oaExposed.rendered[r.id] = true;
        var kind = r.type == 'action' ? 'action' : 'info';
        var tr = document.createElement('tr');
        tr.className = 'exposedCmdRow';
        tr.setAttribute('data-plugin', r.plugin);
        tr.innerHTML = '<td><input type="checkbox" class="cb_exposedCmd" data-id="' + oaEsc(r.id) + '" data-kind="' + kind + '"' + (oaExposed[kind][r.id] ? ' checked' : '') + ' /></td>'
            + '<td>' + oaEsc(r.object) + '</td>'
            + '<td>' + oaEsc(r.eq) + '</td>'
            + '<td>' + oaEsc(r.name) + ' <small class="text-muted">(#' + oaEsc(r.id) + '#)</small></td>'
            + '<td>' + oaEsc(kind == 'info' ? r.value : r.subType) + '</td>';
        (kind == 'info' ? fragInfo : fragAction).appendChild(tr);
    });
    tInfo.appendChild(fragInfo);
    tAction.appendChild(fragAction);
}

/** Charge les commandes des plugins demandés (une seule fois par plugin) et des ID donnés */
function oaLoadCmds(plugins, ids, done) {
    plugins = plugins.filter(function(p) { return !oaExposed.loadedPlugins[p]; });
    ids = ids.filter(function(id) { return !oaExposed.rendered[id]; });
    if (!plugins.length && !ids.length) {
        if (done) {
            done();
        }
        return;
    }
    plugins.forEach(function(p) { oaExposed.loadedPlugins[p] = 'loading'; });
    var hint = oaQ('#div_exposedHint');
    if (hint) {
        hint.textContent = 'Chargement des commandes…';
    }
    oaAjax({action: 'listCmds', plugins: JSON.stringify(plugins), ids: JSON.stringify(ids)}, function(rows) {
        plugins.forEach(function(p) { oaExposed.loadedPlugins[p] = true; });
        if (rows) {
            oaRenderRows(rows);
        }
        if (done) {
            done();
        }
    });
}

function filterExposedCmds() {
    // plugins choisis (boutons du haut)
    var plugins = {};
    var nbPlugins = 0;
    oaQA('.cb_exposedPlugin').forEach(function(cb) {
        var btn = cb.closest('.exposedPluginBtn');
        if (btn) {
            btn.classList.toggle('btn-primary', cb.checked);
            btn.classList.toggle('btn-default', !cb.checked);
        }
        if (cb.checked) {
            plugins[cb.getAttribute('data-plugin')] = true;
            nbPlugins++;
        }
    });
    var search = oaQ('#in_searchExposedCmd');
    var words = ollamaAgentFold(search ? search.value : '').split(/\s+/).filter(function(w) { return w !== ''; });
    var onlyCb = oaQ('#cb_onlyCheckedCmds');
    var onlyChecked = !!(onlyCb && onlyCb.checked);
    var checkedByPlugin = {};
    oaQA('#table_exposedCmds tbody tr.exposedCmdRow, #table_exposedActionCmds tbody tr.exposedCmdRow').forEach(function(row) {
        var plugin = row.getAttribute('data-plugin');
        var cb = row.querySelector('.cb_exposedCmd');
        var isChecked = !!(cb && cb.checked);
        if (isChecked) {
            checkedByPlugin[plugin] = (checkedByPlugin[plugin] || 0) + 1;
        }
        var inScope = (onlyChecked || nbPlugins === 0) ? isChecked : plugins[plugin] === true;
        var rowText = inScope && words.length ? ollamaAgentFold(row.textContent) : '';
        var matchSearch = words.every(function(w) { return ollamaAgentWordMatch(w, rowText); });
        oaToggle(row, inScope && matchSearch);
    });
    oaQA('.exposedPluginBadge').forEach(function(b) {
        var n = checkedByPlugin[b.getAttribute('data-plugin')] || 0;
        b.textContent = n ? n : '';
    });
    var nInfo = Object.keys(oaExposed.info).length;
    var nAction = Object.keys(oaExposed.action).length;
    var count = oaQ('#span_exposedCount');
    if (count) {
        count.textContent = nInfo + ' info(s)' + (nAction ? ' · ' + nAction + ' action(s)' : '') + ' cochée(s)';
    }
    var hint = oaQ('#div_exposedHint');
    if (hint) {
        var waiting = nbPlugins === 0 && !onlyChecked;
        hint.classList.toggle('alert-warning', waiting);
        hint.classList.toggle('alert-info', !waiting);
        hint.textContent = waiting
            ? 'Choisis un ou plusieurs plugins ci-dessus pour afficher leurs commandes. En attendant, seules les commandes déjà cochées sont affichées.'
            : "Les commandes cochées sont envoyées à chaque demande (l'agent les voit sans appeler d'outil) et il peut lire leur historique. Coche seulement l'utile : moins il y en a, plus il répond vite. Le « Commentaire » de l'équipement est envoyé avec.";
    }
}

function ollamaAgentCheckVisible(state) {
    oaQA('#table_exposedCmds tbody tr.exposedCmdRow').forEach(function(row) {
        if (oaShown(row)) {
            var cb = row.querySelector('.cb_exposedCmd');
            if (cb) {
                cb.checked = state;
                oaSetExposed(cb);
            }
        }
    });
    oaSaveExposed();
    filterExposedCmds();
}

function oaSetExposed(cb) {
    var kind = cb.getAttribute('data-kind');
    var id = cb.getAttribute('data-id');
    if (cb.checked) {
        oaExposed[kind][id] = true;
    } else {
        delete oaExposed[kind][id];
    }
}

/** À l'ouverture d'un agent : sa sélection, puis seulement les commandes utiles (cochées + plugins choisis) */
function oaExposedInit(_eqLogic) {
    var conf = _eqLogic.configuration || {};
    oaExposed = {
        info: oaIdsFrom(conf.exposed_list, conf.exposed_cmds),
        action: oaIdsFrom(conf.exposed_action_list, conf.exposed_action_cmds),
        loadedPlugins: {},
        rendered: {}
    };
    oaQA('#table_exposedCmds tbody, #table_exposedActionCmds tbody').forEach(function(t) { t.empty(); });
    // nouvel agent : recherche et filtre remis à zéro
    var search = oaQ('#in_searchExposedCmd');
    if (search) {
        search.value = '';
    }
    var only = oaQ('#cb_onlyCheckedCmds');
    if (only) {
        only.checked = false;
    }
    oaSaveExposed(); // reprend l'ancien format dans les nouveaux champs
    var plugins = [];
    var view = conf.exposed_view_plugins || {};
    Object.keys(view).forEach(function(p) {
        if (view[p] == 1) {
            plugins.push(p);
        }
    });
    var ids = Object.keys(oaExposed.info).concat(Object.keys(oaExposed.action));
    filterExposedCmds();
    oaLoadCmds(plugins, ids, filterExposedCmds);
}

/* ---------- Type d'agent ---------- */

var OLLAMA_AGENT_HELP = {
    general: 'Tous les outils, selon les cases cochées dans les onglets.',
    majordome: 'Chef d\'orchestre : lit tout ce que tu coches, pilote les actions cochées (jamais la sûreté : alarme, caméras, portes…), rythme de base programmé (briefing, courses, bilan). Agent par défaut de la messagerie.',
    repas: 'Outils du plugin repas uniquement : jour, semaine, courses, frigo, recettes, goûts.',
    energie: 'Lecture et historique des plugins cochés (enerSol, Solcast, Victron…).',
    agenda: 'Lire l\'agenda et y ajouter des lignes à partir d\'un message.',
    piscine: 'Piscine : filtre chaque jour le temps recommandé par la sonde, de préférence sur le surplus solaire, rien en hivernage, prévient une fois par souci et répond sur la chimie de l\'eau.',
    robot: 'Robot ménage : lance l\'aspirateur aux créneaux choisis les jours de travail, prévient seulement s\'il y a un souci, et obéit à quelques ordres par message.',
    surveillance: 'Santé de Jeedom : Zigbee, Z-Wave, IP, serveurs, démons, piles, logs. Commandes Santé mises à jour une fois par jour (3 h) ou à la demande.',
    vision: 'Levée de doute : analyse une image, remplit Verdict (INTRUSION / RAS / DOUTE / ERREUR), Intrusion, Fausse alarme et Description. Prioritaire, sans mémoire, modèle toujours chargé.'
};

function ollamaAgentApplyType() {
    var sel = oaQ('#sel_agentType');
    var type = (sel ? oaVal(sel) : '') || 'general';
    oaQA('.eqLogic .typeOnly').forEach(function(el) {
        var types = String(el.getAttribute('data-types') || '').split(',');
        oaToggle(el, types.indexOf(type) !== -1);
    });
    var help = oaQ('#div_agentTypeHelp');
    if (help) {
        help.textContent = OLLAMA_AGENT_HELP[type] || '';
    }
    // l'onglet affiché est masqué : retour au premier onglet
    var active = oaQ('.eqLogic .nav-tabs li.active');
    if (active && !oaShown(active)) {
        var first = oaQ('.eqLogic .nav-tabs a[href="#eqlogictab"]');
        if (first) {
            first.click();
        }
    }
}

/* ---------- Mémoire ---------- */

function ollamaAgentMemory(action, extra, done) {
    var idEl = oaQ('.eqLogicAttr[data-l1key="id"]');
    var id = idEl ? oaVal(idEl) : '';
    if (!id) {
        return;
    }
    var data = Object.assign({action: action, id: id}, extra || {});
    oaAjax(data, function(result) {
        if (!result) {
            return;
        }
        var ta = oaQ('#ta_agentNotes');
        if (ta) {
            ta.value = result.notes;
        }
        if (done) {
            done(result);
        }
    });
}

/* ---------- Règles d'énergie (agent Énergie) ---------- */

var oaRules = [];

/* Onglet « Fonctionnement » : sections lues côté serveur */
function oaOverview() {
    var div = oaQ('#div_overview');
    var idEl = oaQ('.eqLogicAttr[data-l1key="id"]');
    var id = idEl ? oaVal(idEl) : '';
    if (!div || !id) {
        return;
    }
    div.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Chargement...';
    oaAjax({action: 'overview', id: id}, function(r) {
        if (!r) {
            div.innerHTML = '';
            return;
        }
        var h = '';
        r.forEach(function(sec) {
            h += '<div class="panel panel-default"><div class="panel-heading"><b><i class="' + oaEscAttr(sec.icone) + '"></i> ' + oaEsc(sec.titre) + '</b></div>'
                + '<div class="panel-body"><ul style="margin:0;padding-left:18px">';
            (sec.lignes || []).forEach(function(l) {
                h += '<li>' + oaEsc(l) + '</li>';
            });
            h += '</ul></div></div>';
        });
        div.innerHTML = h;
    });
}

function oaEscAttr(t) {
    return oaEsc(t).replace(/"/g, '&quot;');
}

function oaAgentId() {
    var idEl = oaQ('.eqLogicAttr[data-l1key="id"]');
    return idEl ? oaVal(idEl) : '';
}

function oaRulesLoad(_eqLogic) {
    var raw = (_eqLogic && _eqLogic.configuration) ? _eqLogic.configuration.en_rules : '';
    var list = [];
    if (Array.isArray(raw)) {
        list = raw;
    } else if (raw) {
        try {
            list = JSON.parse(raw);
        } catch (e) {
            list = [];
        }
    }
    oaRules = Array.isArray(list) ? list : [];
    // champ caché toujours en JSON propre (sans le marquer modifié)
    var f = oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="en_rules"]');
    if (f) {
        f.value = JSON.stringify(oaRules);
    }
    oaRulesRender();
}

/** Écrit les règles dans le champ caché (sauvegardé avec l'agent) */
function oaRulesSave() {
    var f = oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="en_rules"]');
    if (f) {
        oaVal(f, JSON.stringify(oaRules));
    }
}

function oaRuleField(i, key, label, placeholder, pickType) {
    return '<div class="input-group input-group-sm" style="margin-top:3px">'
        + '<span class="input-group-addon" style="min-width:70px"><b>' + label + '</b></span>'
        + '<input class="form-control enRuleIn" data-i="' + i + '" data-k="' + key + '" value="' + oaEscAttr(oaRules[i][key] || '') + '" placeholder="' + oaEscAttr(placeholder) + '" />'
        + '<span class="input-group-btn"><a class="btn btn-default enRuleBtn" data-act="pick" data-i="' + i + '" data-k="' + key + '" data-type="' + pickType + '" title="{{Ajouter une commande}}"><i class="fas fa-list-alt"></i></a></span>'
        + '</div>';
}

function oaRulesRender() {
    var box = oaQ('#div_enRules');
    if (!box) {
        return;
    }
    if (!oaRules.length) {
        box.innerHTML = '<div class="alert alert-info">{{Aucune règle. Ajoute-en une, ou écris ce que tu veux à l\'IA ci-dessous.}}</div>';
        return;
    }
    var h = '';
    oaRules.forEach(function(r, i) {
        var on = r.on == 1 || r.on === true;
        h += '<div class="panel panel-default enRule" style="margin-bottom:8px;' + (on ? '' : 'opacity:.6') + '"><div class="panel-body" style="padding:8px">'
            + '<div class="input-group input-group-sm">'
            + '<span class="input-group-addon"><input type="checkbox" class="enRuleIn" data-i="' + i + '" data-k="on"' + (on ? ' checked' : '') + ' title="{{Active}}" /> ' + (i + 1) + '</span>'
            + '<input class="form-control enRuleIn" data-i="' + i + '" data-k="nom" value="' + oaEscAttr(r.nom || '') + '" placeholder="{{Nom de la règle}}" />'
            + '<span class="input-group-addon">{{depuis}}</span><input class="form-control enRuleIn" style="width:55px" data-i="' + i + '" data-k="duree" value="' + oaEscAttr(r.duree || '') + '" placeholder="0" /><span class="input-group-addon">min</span>'
            + '<span class="input-group-addon" title="{{Minutes entre deux changements de la même commande (vide = réglage de l\'agent)}}">{{pause}}</span><input class="form-control enRuleIn" style="width:50px" data-i="' + i + '" data-k="pause" value="' + oaEscAttr(r.pause === undefined ? '' : r.pause) + '" placeholder="10" /><span class="input-group-addon">min</span>'
            + '<span class="input-group-addon"><label style="margin:0;font-weight:normal"><input type="checkbox" class="enRuleIn" data-i="' + i + '" data-k="prevenir"' + (r.prevenir == 1 ? ' checked' : '') + ' /> {{prévenir}}</label></span>'
            + '<span class="input-group-btn">'
            + '<a class="btn btn-default enRuleBtn" data-act="up" data-i="' + i + '" title="{{Monter (plus prioritaire)}}"><i class="fas fa-arrow-up"></i></a>'
            + '<a class="btn btn-default enRuleBtn" data-act="down" data-i="' + i + '" title="{{Descendre}}"><i class="fas fa-arrow-down"></i></a>'
            + '<a class="btn btn-default enRuleBtn" data-act="dup" data-i="' + i + '" title="{{Dupliquer}}"><i class="fas fa-copy"></i></a>'
            + '<a class="btn btn-info enRuleBtn" data-act="test" data-i="' + i + '" title="{{Tester maintenant, sans rien faire}}"><i class="fas fa-play"></i> {{Tester}}</a>'
            + '<a class="btn btn-danger enRuleBtn" data-act="del" data-i="' + i + '" title="{{Supprimer}}"><i class="fas fa-trash"></i></a>'
            + '</span></div>'
            + oaRuleField(i, 'si', 'SI', 'batterie_pleine ET surplus >= 600', 'info')
            + oaRuleField(i, 'alors', 'ALORS', '#[Salle de bain][Chauffe-eau][Consigne]# = 65', 'action')
            + oaRuleField(i, 'sinon', 'SINON', '{{facultatif}}', 'action')
            + '<pre class="enRuleOut" data-i="' + i + '" style="display:none;margin:6px 0 0;white-space:pre-wrap"></pre>'
            + '</div></div>';
    });
    box.innerHTML = h;
}

function oaRuleOut(i, text) {
    var pre = oaQ('.enRuleOut[data-i="' + i + '"]');
    if (pre) {
        pre.style.display = text ? '' : 'none';
        pre.textContent = text || '';
    }
}

function oaRuleInsert(i, key, text) {
    var input = oaQ('.enRuleIn[data-i="' + i + '"][data-k="' + key + '"]');
    var cur = String(oaRules[i][key] || '');
    var pos = input && typeof input.selectionStart === 'number' && document.activeElement === input ? input.selectionStart : cur.length;
    var before = cur.slice(0, pos);
    var sep = before !== '' && !/\s$/.test(before) ? ' ' : '';
    oaRules[i][key] = before + sep + text + cur.slice(pos);
    oaRulesSave();
    oaRulesRender();
}

function oaRuleAction(act, i, btn) {
    switch (act) {
        case 'up':
        case 'down':
            var j = act === 'up' ? i - 1 : i + 1;
            if (j < 0 || j >= oaRules.length) {
                return;
            }
            var t = oaRules[i];
            oaRules[i] = oaRules[j];
            oaRules[j] = t;
            break;
        case 'dup':
            oaRules.splice(i + 1, 0, JSON.parse(JSON.stringify(oaRules[i])));
            oaRules[i + 1].nom = (oaRules[i + 1].nom || '') + ' (copie)';
            break;
        case 'del':
            oaRules.splice(i, 1);
            break;
        case 'pick':
            var k = btn.getAttribute('data-k');
            jeedom.cmd.getSelectModal({cmd: {type: btn.getAttribute('data-type')}}, function(result) {
                var sub = result.cmd && result.cmd.subType ? result.cmd.subType : '';
                oaRuleInsert(i, k, result.human + (k !== 'si' && sub !== '' && sub !== 'other' ? ' = ' : ''));
            });
            return;
        case 'test':
            if (!oaAgentId()) {
                oaAlert('{{Sauvegarde l\'agent d\'abord}}', 'warning');
                return;
            }
            oaRuleOut(i, '{{Test en cours…}}');
            oaAjax({action: 'energyTestRule', id: oaAgentId(), rule: JSON.stringify(oaRules[i])}, function(r) {
                oaRuleOut(i, r === null ? '{{Erreur}}' : r);
            });
            return;
        default:
            return;
    }
    oaRulesSave();
    oaRulesRender();
}

function oaRuleFromAi() {
    var input = oaQ('#in_enRuleAi');
    var text = input ? input.value.trim() : '';
    if (!text) {
        oaAlert('{{Écris ta consigne, ex. : l\'été garde 30 % de batterie pour la nuit}}', 'warning');
        return;
    }
    if (!oaAgentId()) {
        oaAlert('{{Sauvegarde l\'agent d\'abord}}', 'warning');
        return;
    }
    var b = oaQ('#bt_enRuleAi');
    if (b) {
        b.classList.add('disabled');
    }
    oaAlert('{{L\'IA écrit la règle…}}');
    oaAjax({action: 'energyRuleFromText', id: oaAgentId(), text: text}, function(r) {
        if (b) {
            b.classList.remove('disabled');
        }
        if (!r) {
            return;
        }
        oaRules.push(r.rule);
        oaRulesSave();
        oaRulesRender();
        var i = oaRules.length - 1;
        var lines = [];
        if (r.explication) {
            lines.push(r.explication);
        }
        (r.errors || []).forEach(function(e) {
            lines.push('❌ ' + e);
        });
        (r.warnings || []).forEach(function(w) {
            lines.push('⚠️ ' + w);
        });
        lines.push('{{Vérifie, teste, puis sauvegarde l\'agent.}}');
        oaRuleOut(i, lines.join('\n'));
        if (input) {
            input.value = '';
        }
        var last = oaQA('.enRule').pop();
        if (last && last.scrollIntoView) {
            last.scrollIntoView({block: 'center'});
        }
    });
}

function oaShowVars() {
    var pre = oaQ('#pre_enVars');
    if (!pre) {
        return;
    }
    if (oaShown(pre) && pre.textContent !== '') {
        oaToggle(pre, false);
        return;
    }
    if (!oaAgentId()) {
        oaAlert('{{Sauvegarde l\'agent d\'abord}}', 'warning');
        return;
    }
    oaToggle(pre, true);
    pre.textContent = '{{Calcul…}}';
    oaAjax({action: 'energyVars', id: oaAgentId()}, function(r) {
        if (!r) {
            pre.textContent = '{{Erreur}}';
            return;
        }
        var w = 0;
        r.vars.forEach(function(v) {
            w = Math.max(w, v.nom.length);
        });
        pre.textContent = r.vars.map(function(v) {
            var val = String(v.valeur) + (v.unite ? ' ' + v.unite : '');
            return (v.nom + '                              ').slice(0, w + 2) + (val + '            ').slice(0, 12) + v.description;
        }).join('\n') + '\n\n' + r.aide;
    });
}

/* ---------- Apprentissage (agent Énergie) ---------- */

var oaHabits = [];

function oaHabitsRender(r) {
    if (r && r.habitudes) {
        oaHabits = r.habitudes;
    }
    var span = oaQ('#span_enHouse');
    if (span && r && r.maison !== undefined) {
        span.textContent = r.maison;
    }
    var box = oaQ('#div_enHabits');
    if (!box) {
        return;
    }
    if (!oaHabits.length) {
        box.innerHTML = '<div class="alert alert-info">{{Aucune habitude proposée pour l\'instant.}}</div>';
        return;
    }
    box.innerHTML = oaHabits.map(function(h, i) {
        return '<div class="panel panel-default" style="margin-bottom:6px"><div class="panel-body" style="padding:6px 8px">'
            + '<b>' + oaEsc(h.texte) + '</b><br/><small>SI ' + oaEsc(h.rule.si) + ' ALORS ' + oaEsc(h.rule.alors) + '</small>'
            + '<div style="margin-top:4px"><a class="btn btn-success btn-xs enHabitBtn" data-act="add" data-i="' + i + '"><i class="fas fa-plus"></i> {{Ajouter}}</a> '
            + '<a class="btn btn-default btn-xs enHabitBtn" data-act="ignore" data-i="' + i + '"><i class="fas fa-ban"></i> {{Ignorer}}</a></div>'
            + '</div></div>';
    }).join('');
}

function oaHabitsLoad(action) {
    if (!oaAgentId() || !oaQ('#div_enHabits')) {
        return;
    }
    oaAjax({action: action || 'energyHabits', id: oaAgentId()}, function(r) {
        if (!r) {
            return;
        }
        oaHabitsRender(r);
        if (r.texte) {
            oaAlert(r.texte.replace(/\n/g, ' '), 'success');
        }
    });
}

function oaHabitAction(act, i) {
    var h = oaHabits[i];
    if (!h) {
        return;
    }
    if (act === 'add') {
        oaRules.push(h.rule);
        oaRulesSave();
        oaRulesRender();
        oaAlert('{{Règle ajoutée en bas de la liste : sauvegarde l\'agent pour la garder.}}', 'success');
    }
    oaAjax({action: 'energyHabitDrop', id: oaAgentId(), key: h.key, ignore: act === 'ignore' ? 1 : 0}, function(r) {
        if (r) {
            oaHabitsRender(r);
        }
    });
}

/* ---------- Réglage facile (étapes, « Trouver mes commandes », règles types) ---------- */

/** Sections « Ce que j'ai » : visibles si la case est cochée */
function oaHasApply() {
    oaQA('.oaHas').forEach(function(box) {
        var cb = oaQ('.oaHasCb[data-l2key="' + box.getAttribute('data-has') + '"]');
        oaToggle(box, !!(cb && cb.checked));
    });
    // Énergie : le pilotage (appareils, règles, mode) seulement si « Piloter les appareils » est coché
    var type = oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="agent_type"]');
    var pilot = oaQ('.oaHasCb[data-l2key="en_has_pilot"]');
    oaQA('.oaPilot').forEach(function(box) {
        oaToggle(box, !type || type.value !== 'energie' || !!(pilot && pilot.checked));
    });
}

/** Au chargement : une section déjà remplie reste visible, sauf si tu l'as décochée toi-même (case enregistrée à 0) */
function oaHasFromValues(conf) {
    oaQA('.oaHas').forEach(function(box) {
        var key = box.getAttribute('data-has');
        if (conf && conf[key] !== undefined && conf[key] !== null && String(conf[key]) !== '') {
            return; // choix enregistré : on le respecte
        }
        var filled = oaQA('.eqLogicAttr', box).some(function(el) {
            return el.type !== 'checkbox' && el.type !== 'hidden' && String(el.value || '').trim() !== '';
        });
        var cb = oaQ('.oaHasCb[data-l2key="' + box.getAttribute('data-has') + '"]');
        if (cb && filled && !cb.checked) {
            cb.checked = true;
        }
    });
    oaHasApply();
}

function oaDetect() {
    if (!oaAgentId()) {
        oaAlert('{{Sauvegarde l\'agent d\'abord}}', 'warning');
        return;
    }
    oaAjax({action: 'energyDetect', id: oaAgentId()}, function(r) {
        if (!r) {
            return;
        }
        var done = [];
        Object.keys(r).forEach(function(key) {
            var el = oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="' + key + '"]');
            if (el && String(oaVal(el) || '').trim() === '') {
                oaVal(el, r[key].valeur);
                done.push(r[key].quoi);
            }
        });
        var map = {en_ev_status: 'en_has_ev', en_heat_run: 'en_has_heat', en_wh_cmd: 'en_has_wh', en_alarm: 'hm_alarm_lights'};
        Object.keys(map).forEach(function(k) {
            var cb = oaQ('.oaHasCb[data-l2key="' + map[k] + '"]');
            if (r[k] && cb && !cb.checked) {
                cb.checked = true;
                cb.triggerEvent('change');
            }
        });
        oaHasApply();
        oaAlert(done.length ? '{{Trouvé : }}' + done.join(', ') + '{{. Vérifie puis sauvegarde.}}' : '{{Rien de plus à trouver : les champs sont déjà remplis ou rien ne correspond.}}', done.length ? 'success' : 'warning');
    });
}

function oaAddTemplates(kind) {
    if (!oaAgentId()) {
        oaAlert('{{Sauvegarde l\'agent d\'abord}}', 'warning');
        return;
    }
    oaAjax({action: 'energyTemplates', id: oaAgentId(), kind: kind}, function(r) {
        if (!r || !r.length) {
            return;
        }
        r.forEach(function(rule) {
            oaRules.push(rule);
        });
        oaRulesSave();
        oaRulesRender();
        oaAlert(r.length + '{{ règle(s) ajoutée(s) en bas, désactivées : remplace les #[…]# s\'il en reste, teste, coche « actif » puis sauvegarde.}}', 'success');
        var last = oaQA('.enRule').pop();
        if (last && last.scrollIntoView) {
            last.scrollIntoView({block: 'center'});
        }
    });
}

/** Champ texte multi-ligne (jeeDialog si possible) */
function oaAskText(title, value, done) {
    if (typeof jeeDialog !== 'undefined' && jeeDialog.prompt) {
        jeeDialog.prompt({title: title, inputType: 'textarea', value: value || '', callback: function(r) {
            if (r !== null) {
                done(r);
            }
        }});
        return;
    }
    var r = window.prompt(title, value || '');
    if (r !== null) {
        done(r);
    }
}

/** Importer un réglage (JSON : {configuration: {...}, rules: [...]}) : remplit la page, tu vérifies et sauvegardes */
function oaImport() {
    oaAskText('{{Colle le réglage (JSON)}}', '', function(txt) {
        var obj;
        try {
            obj = JSON.parse(txt);
        } catch (e) {
            oaAlert('{{Réglage illisible : }}' + e.message, 'danger');
            return;
        }
        var n = 0;
        Object.keys(obj.configuration || {}).forEach(function(key) {
            var el = oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="' + key + '"]');
            if (!el) {
                return;
            }
            if (el.type === 'checkbox') {
                el.checked = obj.configuration[key] == 1;
                el.triggerEvent('change');
            } else {
                oaVal(el, obj.configuration[key]);
            }
            n++;
        });
        if (Array.isArray(obj.rules)) {
            oaRules = obj.rules;
            oaRulesSave();
            oaRulesRender();
        }
        oaHasFromValues();
        oaAlert(n + '{{ réglage(s) et }}' + (obj.rules ? obj.rules.length : 0) + '{{ règle(s) importés : vérifie, teste, puis sauvegarde.}}', 'success');
    });
}

/** Exporter le réglage de l'agent (pour une sauvegarde ou pour le partager) */
function oaExport() {
    var conf = {};
    oaQA('.eqLogicAttr[data-l1key="configuration"]').forEach(function(el) {
        var k = el.getAttribute('data-l2key') || '';
        if (k.indexOf('en_') !== 0 || k === 'en_rules') {
            return;
        }
        var v = el.type === 'checkbox' ? (el.checked ? 1 : 0) : oaVal(el);
        if (v !== '' && v !== null && v !== undefined) {
            conf[k] = v;
        }
    });
    oaAskText('{{Réglage de l\'agent (copie-le)}}', JSON.stringify({configuration: conf, rules: oaRules}, null, 1), function() {});
}

/** « Que ferais-tu maintenant ? » : règles en phrases, rangées par appareil */
function oaPreview() {
    var box = oaQ('#div_enPreview');
    if (!box || !oaAgentId()) {
        return;
    }
    box.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    oaAjax({action: 'energyPreview', id: oaAgentId()}, function(r) {
        if (!r) {
            box.innerHTML = '';
            return;
        }
        var h = '';
        if (r.manque && r.manque.length) {
            h += '<div class="alert alert-warning">' + r.manque.map(oaEsc).join('<br/>') + '</div>';
        }
        h += '<div class="alert ' + (r.mode === 'piloter' ? 'alert-success">{{Mode Pilote : l\'agent agit.}}' : 'alert-info">{{Mode Observe : l\'agent ne touche à rien, il note dans le journal ce qu\'il aurait fait.}}') + '</div>';
        if (!r.regles.length) {
            h += '<div class="alert alert-info">{{Aucune règle : coche et remplis tes appareils, puis sauvegarde.}}</div>';
        }
        var group = null;
        r.regles.forEach(function(x) {
            if (x.groupe !== group) {
                group = x.groupe;
                h += '<h5 style="margin-top:12px"><b>' + oaEsc(group) + '</b></h5>';
            }
            var icon = x.attente ? '⏳' : (x.vraie ? (x.maintenant === 'déjà fait' ? '✅' : '▶️') : '⏸️');
            h += '<div style="margin:4px 0 4px 10px" title="' + oaEscAttr(x.detail) + '">' + icon + ' ' + oaEsc(x.phrase)
                + '<br/><small class="text-muted" style="margin-left:22px">{{Maintenant : }}' + oaEsc(x.maintenant.replace(/^Mettrait /, 'mettre ').replace(/^Lancerait /, 'lancer ').replace(/^Enverrait : /, 'envoyer : ').replace(/^Ferait : /, '')) + '</small></div>';
        });
        box.innerHTML = h;
    });
}

/* ---------- Chargement d'un agent (appelé par Jeedom) ---------- */

function oaHomeLoad(set) {
    var span = oaQ('#span_oaHome');
    if (!span) {
        return;
    }
    oaAjax({action: 'homeState', set: set || ''}, function(r) {
        if (r) {
            span.textContent = r.texte;
            span.className = 'label ' + (r.etat === 'normal' ? 'label-success' : 'label-warning');
        }
    });
}

if (!window.__ollamaAgentHomeEvents) {
    window.__ollamaAgentHomeEvents = true;
    document.addEventListener('click', function(e) {
        var t = e.target && e.target.closest ? e.target : null;
        if (!t) {
            return;
        }
        if (t.closest('#bt_oaHomeNormal')) {
            e.preventDefault();
            oaHomeLoad('normal');
        }
    });
}

function printEqLogic(_eqLogic) {
    var sel = oaQ('#sel_agentType');
    if (sel && (!_eqLogic.configuration || !_eqLogic.configuration.agent_type)) {
        sel.value = 'general';
    }
    ollamaAgentApplyType();
    var pre = oaQ('#pre_conversation');
    if (pre) {
        pre.style.display = 'none';
        pre.textContent = '';
    }
    var state = oaQ('#span_notesState');
    if (state) {
        state.innerHTML = '';
    }
    var ta = oaQ('#ta_agentNotes');
    if (ta) {
        ta.value = '';
    }
    if (_eqLogic.id) {
        ollamaAgentMemory('getMemory', {});
    }
    oaExposedInit(_eqLogic);
    oaHomeLoad('');
    ['det', 'bell'].forEach(function(k) {
        var key = OA_DET_KINDS[k].key;
        if (_eqLogic.configuration && _eqLogic.configuration[key] !== undefined) {
            oaVal(oaQ('.eqLogicAttr[data-l2key="' + key + '"]'), _eqLogic.configuration[key] || '');
        }
        oaDetRender(oaDetLoad(k), k);
    });
    oaFrigCamsRender((_eqLogic.configuration || {}).intr_cams_sel);
    oaRulesLoad(_eqLogic);
    oaSvLoad(_eqLogic.configuration || {});
    var conf0 = _eqLogic.configuration || {};
    oaHasFromValues(conf0);
    var pv = oaQ('#div_enPreview');
    if (pv) {
        pv.innerHTML = '';
        if (_eqLogic.id && (conf0.agent_type === 'majordome' || (conf0.agent_type === 'energie' && conf0.en_has_pilot == 1))) {
            oaPreview();
        }
    }
    oaHabits = [];
    oaHabitsRender(null);
    if (['energie', 'majordome'].indexOf((_eqLogic.configuration || {}).agent_type) !== -1) {
        oaHabitsLoad();
    }
    var dos = oaQ('#pre_enDossier');
    if (dos) {
        dos.style.display = 'none';
        dos.textContent = '';
    }
    var vars = oaQ('#pre_enVars');
    if (vars) {
        vars.style.display = 'none';
        vars.textContent = '';
    }
    var machOff = String((_eqLogic.configuration || {}).en_mach_off || '').split(',');
    oaQA('.enMach').forEach(function(c) {
        c.checked = machOff.indexOf(c.getAttribute('data-id')) === -1;
    });
}

/* ---------- Événements (posés une seule fois : Jeedom recharge ce script à chaque ouverture) ---------- */

if (!window.__ollamaAgentEvents) {
    window.__ollamaAgentEvents = true;

    document.addEventListener('change', function(e) {
        if (e.target && e.target.id === 'cb_oaAdvIA') {
            oaToggle(oaQ('#div_oaAdvIA'), e.target.checked);
        }
        if (e.target && e.target.classList && (e.target.classList.contains('oaHasCb') || e.target.getAttribute('data-l2key') === 'agent_type')) {
            oaHasApply();
        }
        if (e.target && e.target.classList && e.target.classList.contains('enRuleIn')) {
            var ri = parseInt(e.target.getAttribute('data-i'), 10);
            var rk = e.target.getAttribute('data-k');
            if (oaRules[ri]) {
                oaRules[ri][rk] = e.target.type === 'checkbox' ? (e.target.checked ? 1 : 0) : e.target.value;
                oaRulesSave();
                if (rk === 'on') {
                    oaRulesRender();
                }
            }
            return;
        }
        if (e.target && e.target.classList && (e.target.classList.contains('oaDetCmd') || e.target.classList.contains('oaDetCaps'))) {
            oaDetSave(oaDetKind(e.target));
        }
        if (e.target && e.target.classList && e.target.classList.contains('enMach')) {
            var off = [];
            oaQA('.enMach').forEach(function(c) {
                if (!c.checked) {
                    off.push(c.getAttribute('data-id'));
                }
            });
            oaVal(oaQ('.eqLogicAttr[data-l2key="en_mach_off"]'), off.join(','));
        }
        var t = e.target;
        if (!t || !t.closest) {
            return;
        }
        if (t.matches('.cb_exposedCmd')) {
            oaSetExposed(t);
            oaSaveExposed();
            filterExposedCmds();
        } else if (t.matches('.cb_exposedPlugin')) {
            if (t.checked) {
                oaLoadCmds([t.getAttribute('data-plugin')], [], filterExposedCmds);
            }
            filterExposedCmds();
        } else if (t.matches('#cb_onlyCheckedCmds')) {
            filterExposedCmds();
        } else if (t.matches('#sel_agentType')) {
            ollamaAgentApplyType();
        }
    });

    document.addEventListener('input', function(e) {
        if (e.target && e.target.classList && e.target.classList.contains('enRuleIn') && e.target.type !== 'checkbox') {
            var ri = parseInt(e.target.getAttribute('data-i'), 10);
            if (oaRules[ri]) {
                oaRules[ri][e.target.getAttribute('data-k')] = e.target.value;
                oaRulesSave();
            }
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && e.target && e.target.id === 'in_enRuleAi') {
            e.preventDefault();
            oaRuleFromAi();
        }
    });

    document.addEventListener('keyup', function(e) {
        if (e.target && e.target.matches && e.target.matches('#in_searchExposedCmd')) {
            filterExposedCmds();
        }
    });

    document.addEventListener('click', function(e) {
        var cam = e.target && e.target.closest ? e.target.closest('.oaCamAdd, .oaCamDel') : null;
        var ft = e.target && e.target.closest ? e.target.closest('.oaFrigTest') : null;
        if (ft) {
            oaAjax({action: 'intrusionTestFrigate', id: oaAgentId(), cam: ft.getAttribute('data-cam')}, function(r, res) {
                if (res && res.state === 'ok') {
                    oaAlert('{{Test lancé : image récupérée sur Frigate, analyse, puis message WhatsApp avec la photo.}}', 'success');
                }
            });
            return;
        }
        if (cam && cam.getAttribute('data-target') === 'frig') {
            // caméras dont les détections Frigate sont contre-vérifiées
            var fl = oaCamList(oaVal(oaQ('.eqLogicAttr[data-l2key="intr_cams_sel"]')));
            if (cam.classList.contains('oaCamDel')) {
                fl.splice(parseInt(cam.getAttribute('data-i'), 10), 1);
                oaFrigCamsRender(JSON.stringify(fl));
            } else {
                jeedom.eqLogic.getSelectModal({eqLogic: {eqType_name: 'frigate'}}, function(r) {
                    if (r && r.id && !fl.some(function(c) { return c.id === String(r.id); })) {
                        fl.push({id: String(r.id), n: r.human.replace(/^#|#$/g, '')});
                        oaFrigCamsRender(JSON.stringify(fl));
                    }
                });
            }
            return;
        }
        if (cam) {
            var drow = cam.closest('.oaDetRow');
            var list = drow.oaCams;
            var done = function() {
                drow.querySelector('.oaDetChips').innerHTML = oaCamChips(drow.oaCams, 'det');
                oaDetSave(oaDetKind(drow));
            };
            if (cam.classList.contains('oaCamDel')) {
                list.splice(parseInt(cam.getAttribute('data-i'), 10), 1);
                done();
            } else {
                jeedom.eqLogic.getSelectModal({eqLogic: {eqType_name: 'frigate'}}, function(r) {
                    if (r && r.id && !list.some(function(c) { return c.id === String(r.id); })) {
                        list.push({id: String(r.id), n: r.human.replace(/^#|#$/g, '')});
                        done();
                    }
                });
            }
            return;
        }
        var tst = e.target && e.target.closest ? e.target.closest('.oaDetTest') : null;
        if (tst) {
            var trow = tst.closest('.oaDetRow');
            var one = {cmd: trow.querySelector('.oaDetCmd').value.trim(), cams: trow.oaCams || [], caps: trow.querySelector('.oaDetCaps').value.trim()};
            if (one.cmd === '' || (!one.cams.length && one.caps === '')) {
                oaAlert('{{Choisis le détecteur et au moins une caméra}}', 'warning');
                return;
            }
            oaAjax({action: 'intrusionTestDetector', id: oaAgentId(), det: JSON.stringify(one), kind: oaDetKind(trow)}, function(r, res) {
                if (res && res.state === 'ok') {
                    oaAlert('{{Test lancé : photos, analyse, puis message WhatsApp avec le verdict (quelques secondes à quelques minutes selon le moteur).}}', 'success');
                }
            });
            return;
        }
        var det = e.target && e.target.closest ? e.target.closest('#bt_intrDetAdd, #bt_intrBellAdd, .oaDetPick, .oaDetDel, .oaDetCapPick') : null;
        if (det) {
            var dk = det.id === 'bt_intrBellAdd' ? 'bell' : (det.id === 'bt_intrDetAdd' ? 'det' : oaDetKind(det));
            if (det.id === 'bt_intrDetAdd' || det.id === 'bt_intrBellAdd') {
                var l = oaDetSave(dk);
                l.push({cmd: '', cams: []});
                oaDetRender(l, dk);
                oaDetSave(dk);
            } else if (det.classList.contains('oaDetCapPick')) {
                var ci = det.closest('.oaDetRow').querySelector('.oaDetCaps');
                jeedom.cmd.getSelectModal({cmd: {type: 'info'}}, function(result) {
                    ci.value = (ci.value.trim() ? ci.value.trim() + ' ; ' : '') + result.human;
                    oaDetSave(dk);
                });
            } else if (det.classList.contains('oaDetDel')) {
                det.closest('.oaDetRow').remove();
                oaDetSave(dk);
            } else {
                var inp = det.closest('.oaDetRow').querySelector('.oaDetCmd');
                jeedom.cmd.getSelectModal({cmd: {type: 'info'}}, function(result) {
                    inp.value = result.human;
                    oaDetSave(dk);
                });
            }
            return;
        }
        var b = e.target && e.target.closest ? e.target.closest('a, button') : null;
        if (b && b.classList.contains('enTpl')) {
            oaAddTemplates(b.getAttribute('data-kind'));
            e.preventDefault();
            return;
        }
        if (b && b.classList.contains('enHabitBtn')) {
            oaHabitAction(b.getAttribute('data-act'), parseInt(b.getAttribute('data-i'), 10));
            e.preventDefault();
            return;
        }
        if (b && b.classList.contains('enRuleBtn')) {
            oaRuleAction(b.getAttribute('data-act'), parseInt(b.getAttribute('data-i'), 10), b);
            e.preventDefault();
            return;
        }
        if (b && b.classList.contains('oaPick')) {
            var filter = {type: b.getAttribute('data-type')};
            if (b.getAttribute('data-subtype')) {
                filter.subType = b.getAttribute('data-subtype');
            }
            if (b.getAttribute('data-mode') === 'append') {
                oaAppendCmd(filter, b.getAttribute('data-key'));
            } else {
                oaSelectCmd(filter, oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="' + b.getAttribute('data-key') + '"]'));
            }
            return;
        }
        if (!b || !b.id) {
            return;
        }
        switch (b.id) {
            case 'bt_checkVisibleCmds':
                ollamaAgentCheckVisible(true);
                break;
            case 'bt_uncheckVisibleCmds':
                ollamaAgentCheckVisible(false);
                break;
            case 'bt_selectAgendaCmd':
                oaSelectCmd({type: 'action', subType: 'message'}, oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="agenda_cmd"]'));
                break;
            case 'bt_selectNotifyCmd':
                oaSelectCmd({type: 'action', subType: 'message'}, oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="notify_cmd"]'));
                break;
            case 'bt_intrArmed':
                oaAppendCmd({type: 'info'}, 'intr_armed');
                break;
            case 'bt_intrLights':
                oaAppendCmd({type: 'action'}, 'intr_lights');
                break;
            case 'bt_intrAlexa':
                oaSelectCmd({type: 'action', subType: 'message'}, oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="intr_alexa_cmd"]'));
                break;
            case 'bt_intrText':
                oaSelectCmd({type: 'action', subType: 'message'}, oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="intr_text_cmd"]'));
                break;
            case 'bt_selectImageCmd':
                oaSelectCmd({type: 'info'}, oaQ('.eqLogicAttr[data-l1key="configuration"][data-l2key="image_source"]'));
                break;
            case 'bt_enRuleAdd':
                oaRules.push({on: 1, nom: '', si: '', alors: '', sinon: '', duree: 0, prevenir: 0});
                oaRulesSave();
                oaRulesRender();
                break;
            case 'bt_enVars':
                oaShowVars();
                break;
            case 'bt_enAdvice':
                if (!oaAgentId()) {
                    oaAlert('{{Sauvegarde l\'agent d\'abord}}', 'warning');
                    break;
                }
                var box = oaQ('#div_enAdvice');
                var btn = oaQ('#bt_enAdvice');
                if (btn.classList.contains('disabled')) {
                    break;
                }
                btn.classList.add('disabled');
                box.className = 'alert alert-info';
                box.textContent = '{{Préparation du dossier et envoi à l\'IA…}}';
                oaToggle(box, true);
                oaAjax({action: 'energyAdviceNow', id: oaAgentId()}, function(r) {
                    if (r === null) {
                        btn.classList.remove('disabled');
                        oaToggle(box, false);
                        return;
                    }
                    var t0 = Date.now();
                    var note = r.notify ? '{{Envoyé aussi par}} ' + r.notify : '{{Aucune commande « Envoyer la réponse » réglée : le conseil s\'affiche seulement ici et dans la commande Réponse.}}';
                    box.textContent = '{{L\'IA réfléchit…}} (0 s)';
                    var poll = function() {
                        oaAjax({action: 'energyAdviceResult', id: oaAgentId(), since: r.since}, function(x) {
                            var s = Math.round((Date.now() - t0) / 1000);
                            if (x && x.done) {
                                btn.classList.remove('disabled');
                                box.className = 'alert ' + (x.statut === 'Erreur' ? 'alert-danger' : 'alert-success');
                                box.textContent = x.reponse + '\n\n— ' + note;
                                return;
                            }
                            if (s > 300 || x === null) {
                                btn.classList.remove('disabled');
                                box.className = 'alert alert-warning';
                                box.textContent = '{{Pas de réponse après 5 min : regarde le log ollamaAgent.}}';
                                return;
                            }
                            box.textContent = '{{L\'IA réfléchit…}} (' + s + ' s)';
                            setTimeout(poll, 3000);
                        });
                    };
                    setTimeout(poll, 3000);
                });
                break;
            case 'bt_enAdvWatch':
                oaAppendCmd({type: 'info'}, 'en_adv_watch');
                break;
            case 'bt_enDossier':
                var pre = oaQ('#pre_enDossier');
                if (!pre || !oaAgentId()) {
                    break;
                }
                if (oaShown(pre) && pre.textContent !== '') {
                    oaToggle(pre, false);
                    break;
                }
                oaToggle(pre, true);
                pre.textContent = '{{Préparation du dossier…}}';
                oaAjax({action: 'energyAdviceDossier', id: oaAgentId()}, function(r) {
                    pre.textContent = r === null ? '{{Erreur}}' : r;
                });
                break;
            case 'bt_enPreview':
                oaPreview();
                break;
            case 'bt_enImport':
                oaImport();
                break;
            case 'bt_enExport':
                oaExport();
                break;
            case 'bt_enDetect':
            case 'bt_enDetect2':
                oaDetect();
                break;
            case 'bt_enLearn':
            case 'bt_enHabitsNow':
                if (!oaAgentId()) {
                    oaAlert('{{Sauvegarde l\'agent d\'abord}}', 'warning');
                    break;
                }
                oaAlert('{{Apprentissage sur 14 jours…}}');
                oaHabitsLoad('energyLearn');
                break;
            case 'bt_enRuleAi':
                oaRuleFromAi();
                break;
            case 'a_overviewTab':
            case 'bt_overviewReload':
                oaOverview();
                break;
            case 'bt_healthNow':
                var pre = oaQ('#pre_healthResult');
                if (pre) {
                    pre.style.display = '';
                    pre.textContent = 'Analyse en cours...';
                }
                oaAjax({action: 'healthNow'}, function(result) {
                    if (pre) {
                        pre.textContent = result === null ? 'Erreur' : result;
                    }
                });
                break;
            case 'bt_reloadNotes':
                ollamaAgentMemory('getMemory', {}, function() {
                    var s = oaQ('#span_notesState');
                    if (s) {
                        s.innerHTML = '';
                    }
                });
                break;
            case 'bt_saveNotes':
                ollamaAgentMemory('saveNotes', {notes: (oaQ('#ta_agentNotes') || {}).value || ''}, function() {
                    var s = oaQ('#span_notesState');
                    if (s) {
                        s.innerHTML = '<span class="label label-success">Notes enregistrées</span>';
                    }
                });
                break;
            case 'bt_showConversation':
            case 'bt_clearConversation':
                ollamaAgentMemory(b.id == 'bt_showConversation' ? 'getMemory' : 'clearConversation', {}, function(r) {
                    var p = oaQ('#pre_conversation');
                    if (p) {
                        p.style.display = '';
                        p.textContent = r.conversation;
                    }
                });
                break;
            default:
                return;
        }
        e.preventDefault();
    });
}

/* Appelé par le Core avant l'enregistrement : la liste des veilles telle qu'affichée */
function saveEqLogic(_eqLogic) {
    if (oaQ('#div_svList')) {
        _eqLogic.configuration = _eqLogic.configuration || {};
        _eqLogic.configuration.sv_list = JSON.stringify(oaSvSave());
    }
    return _eqLogic;
}
