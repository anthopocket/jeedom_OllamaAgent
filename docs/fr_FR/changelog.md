# Changelog

## 2.94.3

- **Chauffe-eau en vacances** : le nombre de jours envoyé était arrondi en dessous ; comme le chauffe-eau compte ses jours à partir de l'envoi, il sortait des vacances **un jour trop tôt** (ce matin : dès hier midi au lieu de 6 h avant le retour). Arrondi au-dessus maintenant : il sort 6 h avant ton retour.

## 2.94.2

- Une question sur le **chauffe-eau** (« à quelle heure rallumer le chauffe-eau ? ») ne reçoit plus la réponse calculée du chauffage : elle va à l'agent Énergie.

## 2.94.1

- **Règles en clair** : l'onglet Fonctionnement (Énergie, Majordome) et un nouveau bouton « Règles en clair » montrent chaque règle avec sa condition, **ce qu'elle lit** (la variable et la commande Jeedom d'où elle vient, ou « calculé par le plugin ») et **ce qu'elle pilote** (commandes en clair). Le bouton écrit le texte dans « Réponse », sans IA.

## 2.94.0

- **Conseil du matin = analyse de la journée** : soleil prévu (kWh et heures), batterie maintenant → au plus haut (et vers quelle heure, ou « pleine vers … »), surplus ou « tout le soleil va dans la batterie », puis un conseil pour les machines. Fini « Journée sans soleil » quand le soleil remplit juste la batterie.

## 2.93.16

- **Noms des prévisions clarifiés** (lus le matin, « cette nuit » faisait penser à la nuit passée) : « Batterie point bas cette nuit » → « Batterie au plus bas la nuit prochaine », « Achat prévu cette nuit » → « Achat prévu la nuit prochaine », « Batterie au coucher du soleil » → « Batterie prévue au coucher du soleil ». Renommées à la mise à jour, sauf si tu les avais renommées toi-même.

## 2.93.15

- **Mode test : les actions dans le message** : chaque message d'une règle d'énergie dit en dessous ce qui a été fait, par exemple « 🔋 Batterie à 20 % : onduleur en « Charger only » » puis « → Victron MultiPlus-II › Choisir Mode = Charger only ».

## 2.93.14

- **Batterie basse et soleil** : « Off » ne convient plus quand il y a du surplus (≥ 100 W renvoyés) ou de la production prévue cette heure-ci (≥ 300 Wh) : en « Off » la batterie ne prend pas le surplus. « Charger only » est alors renvoyé toutes les 10 min, en silence et sans pause, tant que l'onduleur repasse en « Off ». La nuit, « Off » reste accepté (pas de combat, pas de message).

## 2.93.13

- **Batterie basse : « Off » convient aussi** : quand la batterie (firmware LG) met le MultiPlus-II en « Off », il ne décharge pas non plus, comme en « Charger only ». Le plugin ne renvoie plus « Charger only » et n'envoie plus de message ; il remet « On » quand la batterie est remontée (40 %), comme avant.

## 2.93.12

Garde-fous sur les modes renvoyés (ex. onduleur Victron) :
- **L'appareil qui repasse tout seul dans un autre mode** (le MultiPlus-II repasse en « Off » ce matin à 5:10, 6:51, 8:08, 8:14, 8:20 : rien dans Jeedom ne l'y met, c'est l'onduleur ou sa batterie) n'est plus combattu sans fin : 2 renvois, puis à la 3e fois en 2 h un seul message ⚠️ et plus de renvoi pendant 2 h.
- **Moins de messages** : « 🔁 je renvoie » et « ✅ bien passé » seulement la 1re fois ; un renvoi n'envoie plus en plus le message de la règle (« 🔋 Batterie à 20 % … » répété).

## 2.93.11

- **Message trompeur « ☀️ Vacances : surplus dans le chauffe-eau » la nuit** : c'était le « sinon » de la règle qui agissait (chauffe-eau mis en mode vacances, 3 jours), mais le message était celui du « alors ». Une règle a maintenant son message pour le « sinon » : « 🏖️ Chauffe-eau en mode vacances (3 j) », et « 🏖️ Plus de surplus : chauffe-eau en mode vacances » quand le surplus s'arrête.

## 2.93.10

- **Majordome, « Zone de la maison »** : le champ vide affichait en gris « #[Famille][GEO][Toulouse]# », qu'on pouvait prendre pour une zone déjà choisie ; il dit maintenant « Vide : pas de question… ». L'onglet Fonctionnement du Majordome indique la zone utilisée (ou ⚠️ si aucune) pour la question « tu pars en vacances ? ».

## 2.93.9

- **Chauffage : plus de préchauffage quand tu sors à pied** : en quittant la maison, on passe par la zone Approche. Le départ était noté après le calcul de « retour bientôt », qui voyait donc l'heure de départ de la veille et prenait la zone Approche pour un retour (PAC relancée à 07:43 ce matin, arrêtée 10 min plus tard). Le départ est maintenant noté d'abord : la zone Approche ne compte pour un retour que 30 min après être parti.

## 2.93.8

- **Agent Repas** : la préparation d'une recette n'est plus coupée (fin des étapes manquante sur les recettes longues) ; ingrédients jusqu'à 2000 caractères, préparation jusqu'à 4000.

## 2.93.7

Tests de l'agent Repas sur Jeedom :
- **« Donne-moi la recette des moules de jeudi soir »** : avec Claude, l'agent n'avait que le menu du jour en détail et répondait qu'il n'avait pas les quantités. Les jours cités (demain, jeudi, 31/12…) et la recette nommée sont maintenant fournis en détail (ingrédients, quantités, préparation).
- **Liste de recettes à choisir** : affichée entière, avec un plat par ligne (elle était coupée à 200 caractères sur une seule ligne).
- **Choix par ingrédient** : seules les recettes que le plugin Repas propose pour ce repas (plan, goûts, saison) sont listées ; s'il n'y en a aucune, toutes. Plus de recette avec un aliment que tu n'aimes pas dans la liste.

## 2.93.6

- **Agent Repas** : « quelles recettes j'ai au carnet avec du poulet ? » n'est plus pris pour « enregistre une recette » (réponse « ❌ Je n'ai pas réussi à enregistrer… ») : une question n'enregistre rien, sauf si elle dit « enregistrer ».

## 2.93.5

- **Agent Repas : la liste de courses suit vraiment** après un plat changé ou un repas retiré (avant, elle restait sur l'ancien menu jusqu'à la prochaine génération) : elle est régénérée pour la semaine concernée, en gardant les articles cochés et ceux ajoutés à la main ; la tuile Repas est mise à jour.

## 2.93.4

Contrôle de l'agent Repas :
- « Changer un repas » suit les mêmes garde-fous que les autres actions : refusé sur une simple question, proposé en mode « proposer », écrit au journal.
- La relance « rien mis au menu » ne se déclenche plus pour les couverts, une absence, les courses ou le frigo (« mets 2 couverts jeudi soir »).
- Vérifié contre le plugin Repas installé (v12.7) : toutes les fonctions utilisées existent.

## 2.93.3

- **Agent Repas : « mets une recette de moules pour jeudi soir »** n'est plus pris pour « enregistre une recette » (qui forçait la création d'une recette au lieu de la mettre au menu). Une demande pour un repas précis (jour + midi/soir) qui ne met rien au menu est relancée une fois, avec l'action changer_repas ; sinon il le dit.

## 2.93.2

- **Agent Repas, choix de recette plus simple** : « mets des moules jeudi soir » → il cherche d'abord dans le carnet au lieu de recréer une recette. Plusieurs possibles : la liste numérotée t'arrive directement (🍽️ … Réponds par le numéro) et ta réponse « 2 » met la 2e au menu tout de suite, sans repasser par l'IA (15 min pour répondre). Une seule : mise au menu directement.
- Recette déjà au carnet : message court au lieu de « rien créé, donne un autre nom… ».

## 2.93.1

- **Agent Repas : choix quand plusieurs recettes conviennent** (« mets des moules jeudi soir ») : il cherche dans le nom et les ingrédients, ne garde que celles qui vont pour ce repas, et te propose une liste numérotée (aimées d'abord, puis celles pas mangées depuis longtemps, avec le temps et la date du dernier repas) ; tu réponds par le numéro. Une seule recette ou le nom exact : mise au menu directement.

## 2.93.0

- **Agent Repas : changer le plat d'un repas par message** (« mets des moules jeudi soir », « change le repas de demain midi ») : une recette du carnet (par son nom ou son numéro), ou une autre au hasard. Si le plat n'est pas au carnet, l'agent crée la recette puis la met au menu, dans la même réponse. Les courses et les gamelles suivent toutes seules.

## 2.92.3

- Log : plus de ligne « [Worker] Démarrage eqLogicId='maintenance' » toutes les 5 min (la tâche de fond tourne toujours).

## 2.92.2

- **Questions de position relancées** : « tu pars en vacances ? » (zone quittée), « tu dors là-bas ? », « tu rentres quand ? » sans réponse → relance 🔁 au bout de 30 min, puis 1 h, pas plus. La réponse reste possible 3 h.

## 2.92.1

- **Chauffe-eau : « Mode normal » seulement au retour de vacances** : appuyé une seule fois, après un « Mode vacances » envoyé par le plugin. Avant, il était appuyé chaque fois que l'état valait la valeur « arrêt » (17), ce qui arrive aussi quand le chauffe-eau a simplement fini de chauffer.
- Le retour d'état ne sert plus qu'au **contrôle 1 min après** ; le champ s'appelle « vacances = » : mets la valeur propre au mode vacances.

## 2.92.0

Énergie simplifié, même fonctionnement :
- **Plus d'appel à l'IA quand un gros appareil démarre** : les règles réagissent déjà à la puissance (réglage « Gros appareil » retiré).
- **« Changé à la main » : une seule mémoire par appareil** (ordre envoyé / dans l'état voulu / changé à la main), effacée quand la condition change, au départ, au retour et au changement d'état de la maison. Code plus court, moins de cas tordus.
- **Conseil du matin seulement s'il y a du nouveau** : même conseil que la veille → pas de message (demandé, il répond toujours).

## 2.91.1

- **Recherche web pour les autres plugins retirée** : Claude n'a de nouveau aucun outil, comme en 2.90.0.

## 2.90.0

- **Nouvel onglet « Fonctionnement » sur chaque agent** : son rôle, son moteur IA et ses accès, ses temps de contrôle (passages du démon, attentes, contrôles), ses règles (avec les attentes), ses veilles, ses rendez-vous programmés et les scénarios Jeedom qui l'utilisent. Tout est lu dans la configuration du moment.

## 2.89.10

- **Chauffe-eau : contrôle après « Mode vacances » / « Mode normal »** : avec le retour d'état réglé, l'état est relu 1 min après l'appui (il ne s'affiche que toutes les minutes) ; s'il n'est pas passé, message ⚠️ (WhatsApp) et ligne au journal.

## 2.89.9

- **Retour à la maison** : un appareil « changé à la main » (ex. PAC arrêtée) reprend ses règles à chaque départ, retour ou changement d'état de la maison (vacances → normal…), même si la condition de la règle était déjà vraie. Avant, la PAC arrêtée à la main pendant le préchauffage restait arrêtée à ton retour.
- **Chauffe-eau : retour d'état** (facultatif) : commande d'état + valeur « arrêt / vacances » (ex. Etat = 17). Le plugin n'appuie sur « Mode vacances » que s'il n'y est pas déjà, et sur « Mode normal » que s'il est à l'arrêt.

## 2.89.8

- **Chauffe-eau sur le surplus : 20 min d'attente** (au lieu de 10) avant de le lancer, en vacances comme en temps normal, pour éviter l'effet yoyo.

## 2.89.7

- **Chauffe-eau en vacances + surplus** : batterie pleine et plus de « surplus » W renvoyés depuis 10 min → chauffe-eau en mode normal à la température « surplus ». Dès qu'on achète au réseau (> 200 W) ou que la batterie passe sous 90 % → retour en mode vacances. Sans surplus, il reste en mode vacances.

## 2.89.6

- **Chauffe-eau en vacances : son mode vacances, plus de consigne.** Carte Chauffe-eau : « Mode vacances » (ex. Bp Vacances, ou un slider en jours) envoyé quand la maison passe en Vacances ; « Mode normal » (facultatif, ex. auto) envoyé au retour et 6 h avant la date de retour.
- En vacances, plus de consigne ni de chauffe sur le surplus : le chauffe-eau reste dans son mode vacances.
- Retiré : la température « En vacances » (et le champ jours de la 2.89.5).

## 2.89.5

- **Chauffe-eau en vacances** : nouveau champ facultatif « Mode vacances du chauffe-eau » (commande en nombre de jours, ex. Chauffe-eau › vacances). En vacances, le plugin l'envoie avec le nombre de jours jusqu'à 6 h avant ton retour.
- Si la consigne ne peut pas descendre à la température « En vacances » (ex. minimum 50 °C), c'est maintenant signalé dans ce qui manque, au lieu de ne rien faire en silence.

## 2.89.4

- **Jour de travail / repos** : en **vacances** (état de la maison) ou un jour **férié / de congé** (plugin Réveil), c'est toujours repos, même en passant près d'une zone « travail ».
- Zone « travail » : il faut y être depuis **10 min** pour compter (la traverser en voiture ne fait plus basculer en « jour de travail »).

## 2.89.3

- « Infos pour l'IA » : **familles retirées** (Lumières, Volets, Prises, Mesures, « Sauf ces équipements »), retour au choix commande par commande comme avant la 2.89.0. Les réglages de familles déjà enregistrés sont ignorés.
- Gardé : types génériques posés sur les commandes des agents (2.89.1) et état lu par les types génériques pour le contrôle avant / après (2.88.6).

## 2.89.2

- « Infos pour l'IA » : familles de **mesures** (lecture seulement), pour tous les agents : **Puissances et consommations** (`POWER`, `CONSUMPTION`), **Températures et humidité**, **Portes et fenêtres**, **Présence**, **Batteries des modules**. Pour l'agent Énergie : « Puissances et consommations » remplace les compteurs cochés un par un.
- Un appareil piloté par un autre agent reste **lisible** par les familles ; seules ses actions sont retirées d'office.

## 2.89.1

- Types génériques sur les commandes de **tous les agents** (posés à la mise à jour et à chaque sauvegarde, seulement si la commande n'en a pas) :
  - Énergie : **Surplus disponible** et **Achat réseau** = Puissance (`POWER`), **Présent** = Présence (`PRESENCE`) ; prévisions (batterie pleine vers, point bas, production prévue…), décision, chauffage programmé = Générique ;
  - tous : Réponse, Statut, État de la maison, Retour prévu… = Générique (info) ; Demande, Nouvelle conversation, Bilan… = Générique (action) ; Rafraîchir santé = Rafraîchir ;
  - aucune n'est typée lumière, prise ou volet : les familles « Infos pour l'IA » et les applis ne les prennent pas pour des appareils.

## 2.89.0

- **Infos pour l'IA par famille** (tous les agents), avec les types génériques : coche **Lumières**, **Volets**, **Prises** et toutes les commandes typées ainsi sont données à l'agent (actions pour piloter, états pour lire et contrôler avant / après). Un nouvel appareil bien typé est pris tout seul.
  - **retirés d'office** : les appareils pilotés par les agents Énergie, Piscine ou Robot (chauffage, chauffe-eau, pompe…) et la sûreté ;
  - **« Sauf ces équipements »** : choisis une commande de l'appareil à retirer (ex. la prise du lave-linge) ;
  - les commandes **cochées à la main** s'ajoutent toujours, même un appareil retiré d'office (la sûreté reste refusée).

## 2.88.9

- Ménage : plus aucune mention des réglages de temps de course des volets (opening_time / closing_time) dans le code. Le plugin ne les a jamais modifiés (seulement lus en 2.88.2-2.88.3, retiré depuis la 2.88.4).

## 2.88.8

- Majordome : avant de passer la main, ses propres mots comptent aussi. « @majordome allume la lumière de la cuisine » reste chez lui (« allume » + « lumière » contre « cuisine ») au lieu de partir à l'agent Repas. « @majordome » lui-même ne compte pas comme un mot du sujet.
- Question d'un agent : une réponse comme « ok », « oui », « merci » lui revient mais n'est plus enregistrée dans ses notes (rien d'utile à retenir).

## 2.88.7

- Réponses sans numéros de commande : la ligne « (Fait : Commande #14743# exécutée avec succès ; …) » ajoutée sous la réponse de l'IA disparaît (le retour d'état suit, avec les pièces). Il ne reste que ce qui t'apprend quelque chose, en clair : « (Chambre Papa Volet roulant : déjà ouvert …) ». Les messages d'échec n'ont plus de « #123# » non plus.

## 2.88.6

- Info d'état d'une action trouvée par les **types génériques** quand le lien « Valeur » de la commande est vide ou inutilisable (texte) : `LIGHT_ON / LIGHT_OFF` → `LIGHT_STATE` (sinon `LIGHT_BRIGHTNESS`), `LIGHT_SLIDER` → `LIGHT_BRIGHTNESS`, `ENERGY_ON / ENERGY_OFF` → `ENERGY_STATE`, `FLAP_*` → `FLAP_STATE`. Le lien « Valeur », quand il est bon, reste prioritaire ; le nom des commandes ne sert plus qu'en dernier recours.
- Lumières et prises ont donc le même contrôle que les volets : vérifié **avant** (déjà allumée / éteinte → rien n'est envoyé) et **retour d'état** après.

## 2.88.5

- Volets : « Ouvrir / Fermer » sont liés chez Zigbee2MQTT à « Etat » (OPEN / CLOSE, du texte) : le plugin prend maintenant la **position en %** du volet (« Etat position »). Corrige :
  - **« état illisible »** au retour d'état ;
  - **le contrôle avant la commande** : un volet déjà ouvert n'est plus relancé (« ouvre les volets qui ne sont pas ouverts » les relançait tous).
- Message de retour d'état plus court, avec les pièces : « ✅ Volets ouverts : Salle de bain, Chambre Ami - Salle de jeux, Chambre Papa, Chambre Armand. » / « ⚠️ Chambre Papa : pas fermé (40 %). OK : … ».
- Consigne à l'IA : jamais de numéro de commande dans les réponses, la pièce et l'appareil.

## 2.88.4

- Retour d'état des volets : seulement **3 s d'attente** avant de regarder la position (rebond quand on demande 50 %), plus le temps de course du module.
- Rappel (inchangé depuis 2.79.3) : **avant** de lancer une commande, l'état ou la position est vérifié ; déjà dans l'état voulu → rien n'est envoyé.

## 2.88.3

- Retour d'état des volets :
  - **« état illisible » corrigé** : quand l'événement de Jeedom n'apporte pas une valeur numérique, la position est relue sur la commande (et le compte rendu aussi) ;
  - **3 s d'attente au moins** pour un volet : envoyé à 50 %, il remonte d'abord à 100 avant de descendre (rebond de l'état). Avec le temps de course du module s'il est plus long.

## 2.88.2

- Retour d'état des volets : certains modules (temps de course réglé, « opening_time / closing_time ») annoncent la position visée **dès l'ordre**, avant d'avoir bougé (« ✅ … vérifié en 1 s » vu dans le log). Pour ces volets, on attend au moins leur temps de course avant de dire que c'est bon (2 min au plus).

## 2.88.1

- Retour d'état : plus de lecture toutes les 2 s. L'attente passe par la **file d'événements de Jeedom** (le même push que le démon : `event::changes`) : réveil dès qu'une valeur d'état change, rien entre deux. Mêmes règles : tous bons → réponse aussitôt ; plus de changement depuis 1 min → compte rendu de ce qui manque.

## 2.88.0

- **Retour d'état vérifié après chaque action demandée** (volets, lumières, prises, curseurs), dans les 2 sens (ouvrir / fermer, allumer / éteindre, position) :
  - lu dans l'info d'état liée à la commande (ou le curseur du même volet), toutes les 2 s, dans le cache Jeedom mis à jour par les plugins dès que l'équipement répond ;
  - plusieurs appareils : on attend que **tous** soient bons → « ✅ Volets fermés : les 4 sont bons (vérifié en 23 s). » ;
  - abandon si l'état d'un appareil **n'a pas bougé depuis 1 min** (un volet qui roule change de position : on attend qu'il arrive ; 3 min au plus) → « ⚠️ Pas de retour d'état attendu : Chambre Papa Volet roulant pas fermé (40 %) (les autres sont bons). » ;
  - sans info d'état liée : pas de contrôle (rien à lire).

## 2.87.5

- Claude : un bloc d'actions avec **plusieurs commandes d'un coup** (`{"faire":"commande","ids":[…]}`) est compris : chaque commande est lancée. Avant, il devenait « commande #0 non autorisée » et rien n'était fait (vu sur « ferme les volets de l'étage »). La consigne donnée à Claude montre aussi un objet par commande.
- Santé : un routeur Zigbee (secteur) n'est hors ligne qu'après **12 h** sans être vu par Zigbee2MQTT (30 min avant). Un éclairage qu'on ne touche pas peut rester 3 h sans rien envoyer (Éclairage de la chambre Papa signalé à tort). Réglable « Routeurs Zigbee2MQTT ».

## 2.87.4

- Les commandes données à l'IA portent leur **lieu complet**, objets parents compris : « Volet roulant [Fermer] — lieu : Maison › Étage › Chambre Papa ». L'agent sait ainsi ce qui est à l'étage ou au rez-de-chaussée sans te le demander (consigne ajoutée : regarder le lieu des commandes avant de poser une question).
- Compréhension : quand le Majordome (agent par défaut) répond avec **Claude**, plus de fiche faite par Ollama avant. Claude comprend et pose ses questions lui-même ; ça évite l'attente (18 s perdues dans le log, Ollama n'ayant pas répondu à temps). La fiche reste pour les agents sous Ollama.

## 2.87.3

- « Chauffage programmé » montre aussi le **retour de vacances** : « 🏖️ Retour de vacances : chaud dimanche 27/12 à 19h00 » (la chauffe part avant, calculée comme d'habitude). Sans date de retour : « 🏖️ Vacances : pas de chauffage (date de retour inconnue) ». Mis à jour dès que l'état de la maison change.

## 2.87.2

- Compréhension : une reformulation **hors sujet** est écartée. Vu dans le log : « je pars en vacances » reformulé par l'IA en « Ferme les volets de l'étage ? » (d'où la réponse à côté du Majordome). La phrase reformulée doit partager au moins un mot qui compte, une heure ou un nombre avec ton message (« consigne », « chaud » et « chauffage » comptent comme le même sujet) ; sinon ton message est gardé tel quel.
- Seules les questions et les actions sont reformulées ; les infos et la discussion restent telles quelles.

## 2.87.1

- Compréhension plus rapide : la fiche (un appel IA, 31 s dans le log quand le modèle était déchargé) n'est faite **que si le sujet n'est pas déjà clair**. Une question dont les mots désignent un agent spécialisé (« quels sont les repas aujourd'hui ? » → Repas) part directement à lui. La fiche reste pour ce qui va au Majordome (volets, lumières…) et pour les phrases sans mot-clé.
- La fiche attend 12 s au plus (au lieu de 60) : au-delà, le message est traité sans elle.

## 2.87.0

- **Les agents posent des questions et retiennent tes réponses** :
  - consigne donnée à tous les agents : s'il manque une info pour bien faire (quelle pièce, quels appareils, quelle heure, quelle préférence), ne pas deviner, poser **une** question courte, après avoir regardé ses notes ;
  - quand la réponse d'un agent finit par une question, ta réponse suivante (sans @, dans les 15 min) **lui revient**, est **enregistrée dans ses notes** (« « Quels volets sont à l'étage ? » : Papa, Armand et Ami »), puis il fait ce qui était demandé. La fois suivante, il n'a plus besoin de demander ;
  - une autre question de ta part n'est pas prise pour la réponse ; notes pleines (40) : la plus ancienne part.
- Les notes de chaque agent restent visibles et modifiables dans l'agent (onglet Mémoire).

## 2.86.0

- **1 597 façons de dire de plus**, environ 200 par agent (2 049 au total), dans `core/config/phrases_plus.php` : chauffage 241, Majordome 222 (+ retour 64, vacances 42), énergie 209, repas 227, piscine 208, Jeedom 207, caméras 207.
  - tournures courantes (« chauffage off », « on prend sur EDF », « on n'a plus de lait », « la piscine filtre », « un démon est arrêté », « qui a sonné »…) et leurs variantes polies ou avec un mot en plus (« stp », « merci », « maintenant », « dis-moi … », « … en ce moment ») ;
  - lumières et volets pièce par pièce (salon, cuisine, couloir, chambres Papa / Armand / Ami, salle de bain) ;
  - recettes avec 15 ingrédients, 15 articles de courses, 5 caméras.
- Toutes reconnues telles quelles sans IA ; la fiche de compréhension garde les 30 plus proches en exemples.
- Tests : chaque phrase est vérifiée (comprise sans IA ou envoyée au bon agent).

## 2.85.0

- **Robot : 203 phrases de plus, une par commande du Roborock**, toutes comprises sans IA (452 façons de dire au total). Nouvelles commandes par message :
  - **puissance d'aspiration** : « robot mode turbo », « aspiration silencieuse », « aspiration à fond » (Maximum+), « mode auto »… ;
  - **lavage** : quantité d'eau (« plus d'eau », « peu d'eau », « sans eau », « lavage à fond ») et mode (« lavage en profondeur », « lavage rapide », « standard ») ;
  - **routines de l'appli** : « robot routine en profondeur », « balayage intensif » ;
  - **localiser** (« robot où es-tu », « fais du bruit »), **nettoyage ponctuel** (« nettoie ici »), **volume** (« volume à 50 », « coupe le son », « parle plus fort »), **verrou enfant**, **voyants**, **Ne pas déranger**, **synchroniser**, **rafraîchir la carte**, **arrêter le vidage** ;
  - **pièces changées** : « j'ai changé le filtre » remet le compteur à zéro ;
  - réponses lues sur le robot : **usure des pièces** (« les brosses sont usées ? »), **base** (« le réservoir est vide ? »), **dernier ménage** (heure, durée, m², fin).
- Tests : chaque phrase est vérifiée avec la commande qu'elle doit envoyer.

## 2.84.0

- **249 façons de dire courantes** (200 de plus), rangées dans `core/config/phrases.php`, facile à compléter : chauffage (« j'ai froid », « on crève de chaud », « coupe le chauffage à minuit », « chaud demain matin à 6h30 »…), retour (« j'arrive dans 20 minutes », « je rentre manger à midi »…), vacances (« je pars en congé », « les vacances sont finies »…), robot, volets et lumières (« ferme en haut », « ouvre la chambre d'Armand », « coupe la télé », « lumière douce au salon »…), énergie (« on tire sur EDF », « on tiendra la nuit sur batterie »…), repas, piscine, Jeedom, caméras.
  - reconnues telles quelles sans IA ; pour les autres messages, la fiche de compréhension reçoit les **30 plus proches** en exemples (pas les 249 : la réponse reste rapide) ;
  - « ferme les volets » et « allume la lumière » sont volontairement absentes : il demande lesquels et retient ta réponse.
- Robot : « pause », « reprends / continue le ménage », « vide le bac ».
- Tests : chacune des 249 phrases est vérifiée (comprise sans IA ou envoyée au bon agent).

## 2.83.0

- **Façons de dire courantes** : 46 phrases de tous les jours, pour tous les agents, reconnues **telles quelles, sans IA**, et données en exemples à la fiche de compréhension pour les phrases voisines. Par exemple :
  - chauffage : « coupe le chauffage », « stop chauffage », « chauffe la maison pour demain 6h », « la maison sera chaude quand », « oublie le chauffage de demain » ;
  - retour, vacances : « je serai là vers 19h », « on est en congés jusqu'au 3 janvier », « on est rentrés de vacances » ;
  - robot : « passe l'aspirateur » (aspiration seule), « fais le sol » (aspiration + lavage), « nettoie la cuisine », « range le robot », « il fait quoi le robot » ;
  - Majordome : « ferme tout », « ouvre en haut », « éteins tout », « allume dans la cuisine », « y a des fenêtres ouvertes », « il fait combien dans le salon », « résumé de la journée » ;
  - énergie : « on en est où de la batterie », « ça produit combien », « je peux lancer une machine », « la voiture est chargée » ;
  - repas, piscine, Jeedom, caméras : « on mange quoi », « ajoute du lait à la liste », « l'eau est bonne », « la pompe tourne », « des piles à changer », « montre-moi le jardin », « où est le chien », « qui a sonné ».
- Questions de précision : exemples donnés à la fiche (« allume la lumière » sans pièce → « Laquelle ? »).
- Tri des messages : « piscine » et « filtration » vont à l'agent Piscine (plus de partage avec Énergie) ; « température », « résumé », « journée » au Majordome.
- Tests : chaque phrase est vérifiée (comprise sans IA ou envoyée au bon agent).

## 2.82.1

- « Je pars en vacances » (« on part en vacances », « je suis en vacances »…) : compris sans IA. La maison passe en **Vacances** tout de suite, puis « ❓ Tu rentres quand ? ». La réponse (« le 2 janvier 18h », « dimanche soir ») note le retour, sans IA.
  - avec la date dans la phrase (« jusqu'au 5 janvier ») : retour noté directement ;
  - « je rentre de vacances » : retour en Normal ;
  - une question (« quand est-ce que je pars en vacances ? ») ne change rien.
- Avant, la phrase partait à l'IA du Majordome, qui répondait à côté.

## 2.82.0

- Équipements qui ne répondent plus : décidé d'après **ce que le réseau radio dit lui-même**, plus d'après le silence vu par Jeedom (un routeur qui n'a rien à dire n'est pas en panne) :
  - **Zigbee2MQTT** : commande « Dernière communication » (last_seen). Z2M interroge les routeurs (prises, éclairages, volets) toutes les 10 min : hors ligne s'il n'a pas été vu depuis **30 min** (réglable « Routeurs Zigbee2MQTT »). Sur pile : **25 h** (ils se signalent au moins une fois par jour) ;
  - **Z-Wave JS** : « Statut nœud ». Mort (Dead) = hors ligne ; vivant = en ligne, même muet depuis longtemps. Sur pile endormi : délai depuis son dernier réveil (25 h), pour attraper une pile vide ;
  - autres plugins : délai d'alerte Jeedom de l'équipement, sinon les délais réglés, comme avant.
- **Confirmation** : un module n'est déclaré hors ligne que s'il manque encore au contrôle suivant (10 min plus tard). Une absence passagère ne déclenche rien, mais compte pour « instable » (3 coupures en 48 h).

## 2.81.0

- **Compréhension des messages** : avant de répondre ou d'agir, le message est rangé dans une fiche par l'IA (modèle du tri des messages, sinon celui de l'agent par défaut), au format imposé :
  - **type** : question, action, info ou discussion ;
  - **phrase reformulée**, claire : « que l'on soit à la consigne à 22h30 » → « allume le chauffage à 22h30 » ; « à quelle heure la maison sera chaude ? » reste une question, donc aucune action possible ;
  - la phrase reformulée passe d'abord par les réponses sans IA (chauffage, retour, robot), puis par l'agent comme avant.
- **Question si ce n'est pas clair** : « ferme les volets » → « ❓ Lesquels : étage, rez-de-chaussée ou tous ? ». Ta réponse (sans mot d'appel, dans les 15 min) complète la demande.
- **Réponses retenues** : ce que tu as précisé est mémorisé. La même phrase, la fois suivante, est comprise directement, sans question ; les précisions servent aussi d'exemples pour les phrases voisines (100 au plus).
  - « /appris » : liste ce qui a été appris ; « /appris efface » : tout oublier.
- Les messages courts (« oui », « et samedi ? ») et les suites de conversation ne passent pas par la fiche. IA indisponible : message pris tel quel.

## 2.80.6

- **Une question ne déclenche plus jamais une action.** « À quelle heure la maison sera chaude ? » avait allumé le chauffage. Quand le message est une question (« quand », « à quelle heure », « combien », « est-ce que »…, ou finit par « ? »), le plugin refuse toute action de l'IA (chauffage, commandes) et lui demande de répondre. « Tu peux allumer le chauffage ? » et « allume le chauffage ? » restent des demandes.
- « À quelle heure la maison sera chaude ? », « quand est-ce qu'on sera à la consigne ? » : réponse calculée sans IA, à partir de la température, de la consigne, de l'état réel du chauffage et de ce qui est programmé :
  - « 🔥 Chauffage en marche, 18,6 °C pour une consigne de 19 °C : chaud vers 19h40. »
  - « ❄️ Chauffage arrêté, 18,6 °C pour une consigne de 19 °C. Programmé : Chaud à 22h30. Allumé maintenant, ce serait chaud vers 19h40. »
  - « 🌡️ Déjà chaud. »

## 2.80.5

- Majordome = le patron : on ne parle qu'à lui, les autres agents travaillent pour lui.
  - Il ne renvoie plus jamais vers un autre agent (« écris à @Énergie ») : il répond lui-même, ou le fait avec ses outils (chauffage, actions…), ou dit en une phrase qu'il ne peut pas.
  - « @majordome … » : quand la question est clairement d'un autre agent (mots « batterie », « repas », « caméra »…), il la lui passe sans rien te demander ; sinon il répond. Toujours sans demander à l'IA de deviner l'agent (c'est elle qui envoyait les volets à Surveillance).

## 2.80.4

- « Que l'on soit à la consigne à 22h30 », « je veux qu'il fasse chaud pour 6h » : compris sans IA comme « maison chaude à cette heure », avec le démarrage calculé en temps réel (comme « allume le chauffage à 22h30 »). Avant, la phrase partait au Majordome qui répondait de tête.
- Majordome : il reçoit l'**état réel** des appareils de l'agent Énergie (« Chauffage : ARRÊTÉ — changé par toi… », puissance, chauffe-eau…). Avant, il le devinait d'après le journal de l'agent Énergie et pouvait dire « en marche » alors que tu l'avais arrêté.

## 2.80.3

- Code passé à l'analyseur PHPStan (niveau 5, avec les classes du core Jeedom) : pas d'erreur bloquante trouvée. Nettoyage de ce qu'il a relevé :
  - démon : variable des commandes prioritaires initialisée avant la première boucle ;
  - mode test Énergie : code mort sur l'heure de préchauffage (jamais atteint) retiré ;
  - commentaires orphelins retirés.

## 2.80.2

- Temps réel : un changement d'**état** (présence, zone OwnTracks, porte, fenêtre, alarme : commandes binaires ou texte) relance l'agent **tout de suite**, 5 s au plus après le passage précédent. Avant, il attendait le délai entre deux passages (60 s par défaut), réglé pour les mesures qui bougent sans arrêt : « Tu es parti » arrivait 20 à 60 s après le changement de zone.
- Les mesures (puissances, températures) gardent le délai réglé.
- Démon à redémarrer.

## 2.80.1

- Robot ménage par message : le type de nettoyage demandé est réglé avant de lancer (« Type nettoyage » du plugin Roborock). Avant, « lance uniquement l'aspiration » démarrait avec le dernier mode, ici aspiration + lavage :
  - « aspiration », « aspire », « balaie » → **aspiration seule** ;
  - « lavage », « lave », « serpillière » → **lavage seul** ;
  - les deux dans la phrase → **aspiration et lavage** ;
  - rien de précisé (« lance le robot », « lance l'aspirateur ») → mode laissé tel quel ;
  - marche aussi pour une pièce : « @robot aspire dans la cuisine » ;
  - la réponse dit le mode : « 👍 Ménage lancé : aspiration seule. »

## 2.80.0

- Chauffage demandé par message (« allume le chauffage demain à 6h ») : l'heure dite est l'heure où la maison doit être **chaude**, comme pour le retour du travail. La chauffe démarre avant, calculée avec le modèle thermique appris (température intérieure et extérieure, perte, puissance), **recalculée chaque minute** jusqu'au démarrage :
  - réponse : « ⏰ Maison chaude demain à 06h00 : chauffe lancée vers 04h40 selon la température » ;
  - déjà chaud : rien avant l'heure dite ; consigne inatteignable : 6 h d'avance au plus ;
  - sans modèle appris : lancé à l'heure dite, comme avant ;
  - « éteins le chauffage à 22h » reste à l'heure exacte.
- « Chauffage programmé » affiche « Chaud demain à 06h00 ».

## 2.79.4

- Pilotage des équipements plus simple : **cocher des commandes dans « Actions exposées »** (onglet Infos pour l'IA) suffit à autoriser l'agent à les lancer. La case « Contrôle des équipements », cachée dans les réglages IA avancés, n'est plus nécessaire. On la voyait mal, et un agent avec des commandes cochées répondait quand même « pas le droit ».
- Si rien n'est coché, la réponse le dit : « aucune commande à piloter n'est cochée pour moi ».
- Les interdits restent : sûreté (alarme, portes, garage) jamais pilotée.

## 2.79.3

- Actions demandées à l'IA : l'état est vérifié avant de lancer. Si l'équipement est déjà comme demandé, la commande n'est pas envoyée et l'IA le dit (« la lampe du salon est déjà allumée »). Ça vaut pour les réponses de Claude comme d'Ollama.
  - **allumer / éteindre** : lu dans l'info liée à la commande (état ou intensité, 0 = éteint) ;
  - **ouvrir / fermer un volet** : position 100 % = déjà ouvert, 0 % = déjà fermé. Pour « Ouvrir », « Haut », « Bas » sans info liée, c'est la position du curseur du même volet qui sert ;
  - **curseur** : déjà à la valeur demandée = rien envoyé ;
  - état illisible ou sans info liée : la commande est lancée comme avant.

## 2.79.2

- Messagerie : le Majordome reconnaît l'éclairage et les volets même sans être nommé. Nouveaux mots : éclairage, spots, led, ampoule, plafonnier, applique, prise, store, et les verbes conjugués (allume, éteins, ouvre, ferme, monte, descend). « allume l'éclairage de la cuisine » va directement au Majordome au lieu d'être deviné par l'IA.

## 2.79.1

- Messagerie : « @majordome ouvre les volets de l'étage » partait à l'agent Surveillance. Le Majordome relayait la question à un agent spécialisé même quand on l'appelait par son nom, et l'IA de routage se trompait :
  - **appelé par son nom** (« @majordome … »), le Majordome répond lui-même, sans relayer ;
  - **choisi par ses mots** (« ouvre les volets », « allume la lumière »), il ne relaie que si les mots d'un autre agent sont dans le message (« repas », « batterie »…), sans demander à l'IA.

## 2.79.0

- Machines hOn, programmes nommés comme le plugin hOn les nomme, au choix comme pendant le cycle :
  - **au choix** (machine « Prêt »), le code de « Programme sélectionné » (« hqd_20_degrees », « iot_delicate ») est traduit par le plugin hOn en son libellé (« 20°C », « Délicat (hOn) »). C'est exactement le « Nom du programme » publié pendant le cycle, sous lequel la courbe est apprise ;
  - **la température** est prise dans « Réglage température » (desired_temp) au choix, puisque hOn met « Température » à 0 tant que la machine est arrêtée, et dans « Température » pendant le cycle ; tempLevel pour le sèche-linge ;
  - le code saisi dans l'onglet Machines est traduit pareil ;
  - les essais des versions 2.78.6 à 2.78.9 sont remplacés par cette règle unique.

## 2.78.9

- Machines : machine « Prêt », hOn met « Température » à 0, mais « Réglage température » garde la valeur choisie (20 °C). L'agent prend maintenant la première température utile des deux.

## 2.78.8

- Machines : la température « 20 °C (fixe) » de ton lave-linge donnait la clé « 20°C · 20 °C (fixe) », différente de celle apprise (« 20°C · 20 °C »). La température est maintenant réduite à son nombre (« 20 °C (fixe) » → 20), et « fixe » est ignoré dans la comparaison des noms.

## 2.78.7

- Machines, programme reconnu quel que soit le nom sous lequel il a été appris. Le programme choisi est cherché dans les programmes déjà mesurés sous tous ses noms : programme sélectionné réglé dans l'onglet Machines, programme en cours, nom traduit, première ligne de « Infos du programme », code hOn, avec ou sans la température. S'il reste inconnu, la réponse cite les programmes déjà mesurés, pour voir tout de suite d'où vient l'écart.

## 2.78.6

- Machines : un programme déjà mesuré était annoncé « je ne connais pas encore ce programme ». Machine « Prêt », le nom du programme (prCodeTranslated) est vide chez hOn : l'agent ne voyait que la température (« 20 °C »), alors que le programme avait été appris sous son nom pendant le cycle (« 20°C · 20 °C »). Maintenant :
  - le nom est pris dans « Infos du programme » quand le nom traduit est vide ;
  - un même programme écrit un peu autrement (espaces, °C répétés) est reconnu ;
  - sans programme sélectionné, l'ancienne fiche du programme et la température seule ne comptent plus comme un choix.

## 2.78.5

- « Chauffage programmé » restait à « Allumé aujourd'hui à 05h00 » après l'allumage de 5 h. Le démon, qui tourne en continu, gardait en mémoire l'ancienne valeur (cache de Jeedom) et la réaffichait chaque minute. Les états enregistrés par l'agent (programmations, présence, mode de la maison, mains…) sont maintenant relus en base à chaque fois, pour que le démon voie aussi ce qu'un message ou la tâche planifiée vient d'écrire.

## 2.78.4

- Chauffage programmé, **plusieurs demandes** : « allume le chauffage demain à 5h » puis « éteins-le demain à 8h » gardent les deux. Chacune s'exécute à son heure puis disparaît. À la même heure, la nouvelle remplace l'ancienne. La commande « Chauffage programmé » les montre dans l'ordre : « Allumé demain à 05h00 ; Éteint demain à 08h00 ».
- Annuler :
  - « annule le chauffage programmé » annule directement s'il n'y en a qu'une ; s'il y en a plusieurs, il les liste et demande laquelle ;
  - « annule le chauffage de 8h » annule seulement celle-là ;
  - « annule tout le chauffage » les annule toutes.

## 2.78.3

- Agent Énergie, nouvelle commande info **« Chauffage programmé »** : ta demande programmée est visible, par exemple « Allumé demain à 05h00 », ou « — » s'il n'y a rien. Elle est mise à jour dès que tu programmes, annules, ou quand l'heure passe. Elle est créée à la mise à jour, sans resauvegarder l'agent.
- « annule le chauffage programmé » (ou « supprime », « oublie ») retire la demande.

## 2.78.2

- « Relance le chauffage demain à 6h » créait une règle permanente, qui revenait chaque mardi entre 6 h et 7 h. Maintenant :
  - compris sans IA (« relance », « rallume », « remets » le chauffage ou la PAC), et programmé **une seule fois**, comme « lance le chauffage à 22h30 » ;
  - « demain à 15h » dit le matin tombe bien demain ;
  - l'IA peut programmer le chauffage une fois (« quand ») et ne doit plus proposer de règle pour une demande ponctuelle.

## 2.78.1

- Conseil « ☁️ … si ce gros appareil peut attendre, décale-le » envoyé à tort à 17:34, alors que tu étais absent et qu'aucune machine ne tournait. Le saut de consommation venait de la PAC lancée par l'agent pour ton retour. Maintenant :
  - pas de conseil « gros appareil » quand personne n'est à la maison ;
  - la puissance du chauffage que l'agent pilote (« Puissance du chauffage » de la carte) est retirée avant de chercher un saut.

## 2.78.0

- Nouvel agent **Piscine** :
  - **Filtration du jour** = le temps recommandé par la sonde iopool. Elle attend le surplus solaire de l'agent Énergie (600 W réglables) entre 10 h et 22 h, s'arrête quand on achète du réseau, et rattrape ce qui manque avant l'heure de fin. Au moins 30 min de marche et 10 min d'arrêt entre deux ordres. Sans agent Énergie : dès 10 h.
  - **Hivernage** (case à cocher, ou sonde en mode WINTER) : la pompe ne tourne pas, pas d'alerte.
  - **Main :** filtration changée à la main, un « ✋ » et l'agent n'y touche plus de la journée.
  - **Alertes, une fois par souci :** eau à corriger (sonde au rouge ou « Action requise », avec pH, ORP et température), pompe en marche mais 0 W au compteur.
  - **Questions par message :** l'IA reçoit les vraies mesures et le volume du bassin, pour dire quel produit et quelle dose.
  - **Commandes trouvées toutes seules** (Piscine synthèse, sonde iopool, compteur pompe piscine) ; on peut en choisir d'autres.
  - Une valeur illisible ne fait rien décider.
- Agent Énergie : sa carte piscine se tait si un agent Piscine pilote la même pompe (un seul maître).

## 2.77.0

- Modules radio (Zigbee, Z-Wave, Bluetooth) revus toutes les 10 min, sans ping, au lieu d'une fois par jour à 3 h. Un capteur revenu n'est plus cité « (ne répond plus) » le matin avec des données de la nuit.
- **Capteur instable :** un module qui coupe 3 fois ou plus en 48 h est considéré muet, même quand il répond, jusqu'à ce qu'il reste 48 h sans couper.
  - Sa valeur ne sert plus aux décisions : fenêtre ouverte pour le chauffage, listes d'ouverts.
  - Il est cité « (capteur instable) ».
  - Le contrôle de 9 h le signale une fois : « 〰️ Coupe souvent (3 fois ou plus en 48 h) ».

## 2.76.0

- Fiabilité : un capteur muet ne fait plus prendre de décision. Avant, une valeur vide comptait pour 0 ou pour « non ».
  - **Règles de l'agent Énergie** (cartes et règles libres) : si une mesure de la condition est illisible (charge de la batterie, réseau, consommation, températures, ou une commande vide), la règle ne change rien à ce passage, et l'appareil reste à elle pour qu'une règle du dessous ne le reprenne pas. Ça couvre le cas de la batterie « à 20 % » et remplace la correction faite seulement pour elle en 2.75.4.
  - **Présence illisible** (OwnTracks muet un instant) : la dernière présence connue est gardée, pas de « Tu es parti », pas d'arrêt du chauffage.
  - **État d'un appareil illisible** (PAC hors ligne) : pas pris pour un arrêt à la main (pas de « ✋ »), et l'IA lit « état illisible » au lieu de « ARRÊTÉ ».
  - **Alarme illisible** (centrale muette) : la veille « absent et alarme pas armée » ne prévient pas à tort.
- IA, tous les agents : une prévision n'est pas une mesure, une décision passée garde son heure exacte (pas de « cette nuit » pour 17:59 hier), et une valeur illisible est signalée plutôt que devinée.

## 2.75.5

- Préchauffage lancé juste après ton départ (ce matin à 08:39) : en partant, tu traverses la zone Approche, et l'agent l'a prise pour un retour. Maintenant, la zone Approche ne compte comme un retour que 30 min ou plus après ton départ.
- Le temps depuis ton départ ou ton retour suit la même horloge que le reste de l'agent.

## 2.75.4

- Protection de la batterie : une charge illisible (Victron MQTT muet un instant, valeur vide) comptait pour 0 % et passait l'onduleur en « Charger only » à tort. C'est ce qui s'est passé hier à 17:59, alors que la batterie était vers 29 %. Maintenant, il faut une vraie mesure, au-dessus de 0 et au plus au seuil bas, pendant 2 min.

## 2.75.3

- Robot ménage : case « Créneaux » laissée vide = les créneaux par défaut (10:00 Routine: Balayage intensif, 13:00 vac_and_mop), même après une sauvegarde.

## 2.75.2

- Robot ménage : « où est roborock ? », « où sont les robots ? », « batterie du robot ? » sont pris par l'agent Robot, avec l'état réel et sans IA. Avant, « où est » envoyait la question à l'agent Vision, qui cherchait le robot sur les caméras.

## 2.75.1

- Robot ménage, plusieurs robots : un agent Robot par aspirateur, chacun avec ses créneaux et ses alertes. Par message, le robot nommé (« robot étage rentre à la base », « @robotetage passe dans la chambre ») est le seul à obéir ; sans nom, tous obéissent (« lance les robots », « où en sont les robots ? », une ligne par robot). Une pièce sans nom de robot : il demande lequel.

## 2.75.0

- Nouvel agent **Robot ménage** (aspirateur Roborock), pour remplacer le scénario d'aspirateur :
  - **Créneaux** réglables, une ligne par créneau, par défaut « 10:00 Routine: Balayage intensif » et « 13:00 vac_and_mop » (aspiration + lavage, puis Démarrer). Chaque créneau est lancé une fois par jour, entre son heure et 30 min après.
  - **Seulement si :** jour de travail (même calcul que l'agent Énergie : Réveil, congés, fériés, week-end) et passé dans une zone « travail… » aujourd'hui ; et tu n'es pas à la maison (rentré déjeuner : il attend que tu repartes). Les deux cases se décochent.
  - Jamais s'il nettoie déjà ou s'il est en erreur. Pas de message quand il démarre.
  - **Alertes, une fois par souci :** erreur du robot ou de la base (avec son texte), eau propre vide, eau sale pleine, sac absent, pièce d'usure sous 10 % (réglable). Rien au premier passage ni quand le souci disparaît.
  - **Par message, sans IA :** « lance le robot », « arrête l'aspirateur », « robot rentre à la base », « @robot passe dans la cuisine », « robot il en est où ? ». Pour les autres questions, l'IA de l'agent répond avec l'état réel du robot.
  - Pense à désactiver l'ancien scénario d'aspirateur.

## 2.74.3

- Nouvel onglet « Infos pour l'IA » sur tous les agents (Énergie, Repas, Vision, Surveillance, Agenda…), et plus seulement sur Général et Majordome. Tu coches les commandes info que l'agent peut lire. À chaque question, leur valeur actuelle est donnée à l'IA (Ollama ou Claude). Chaque agent a sa propre liste. Le pilotage d'actions reste réservé au Général et au Majordome.

## 2.74.2

- Agent Énergie, réponses de l'IA : l'IA reçoit maintenant l'état réel de chaque appareil des cartes, lu sur les commandes info. Exemple : « Chauffage : ARRÊTÉ — changé par toi… ». Elle reçoit aussi la puissance du chauffage, la consigne du chauffe-eau, le mode de l'onduleur, la borne et la consommation totale, avec la consigne de ne jamais déduire l'état d'un appareil des règles ni de ta présence. Fini « le chauffage est en marche (tu es là) » quand tu l'as arrêté.

## 2.74.1

- Carte Chauffage, ligne « Fenêtre ouverte » : la case d'activation est maintenant devant le nom de la ligne (elle était cachée dans « arrêter après »). Décochée, les fenêtres n'arrêtent plus le chauffage.

## 2.74.0

- Carte Chauffage, nouvelle ligne « Fenêtre ouverte » : une fenêtre ouverte depuis le temps réglé (10 min par défaut) arrête la PAC, avec le message « 🪟 Fenêtre Chambre ouverte depuis 10 min : chauffage arrêté ». Quand tout est refermé, la PAC repart toute seule si les autres règles le demandent (tu es là, préchauffage…). Cette règle passe avant toutes les autres de la carte.
  - Capteurs vides = toutes tes commandes de type générique Fenêtre (contacts zigbee inversés d'office). Sinon, choisis-les ; « ! » devant un capteur qui vaut 1 quand c'est fermé.
  - Un capteur qui ne répond plus n'arrête pas le chauffage.
  - La veille Surveillance « fenêtre ouverte et chauffage » fait alors doublon : tu peux la supprimer.
- Variables pour tes règles : `fenetre_ouverte` (nombre) et `{fenetres}` (noms).

## 2.73.10

- Ménage du code : 4 fonctions qui ne servaient plus nulle part retirées, ainsi qu'une valeur enregistrée par le démon que rien ne lisait. Aucun changement de comportement.
- Textes de la page remis d'accord avec ce que fait l'agent :
  - « Jour de travail si » : explique que c'est automatique (zones « travail… », plugin Réveil) et que, si tu remplis cette case, ta condition passe avant tout le reste.
  - L'avance s'appelle « avance « je rentre à… » » : elle ne sert plus au préchauffage des jours de travail, qui vient du calcul.
  - « Zones de travail » : inutile si le nom de la zone contient « travail ».
  - La case « Piloter les appareils (plus tard…) » s'appelle « Mes appareils » : elle affiche ou replie les cartes, l'agent pilote de toute façon chaque carte cochée.

## 2.73.9

- Jour de travail : toute zone OwnTracks dont le nom contient « travail » (travail Airbus, travail Agence, travail paleficat…) compte comme lieu de travail, sans avoir à les lister. Ça marche avec la commande Zone de l'agent, ou tout seul avec les lieux OwnTracks.

## 2.73.8

- Préchauffage d'un jour de travail : seulement l'heure calculée (« Heure de préchauffage », selon la température prévue à ton retour). L'heure fixe « retour moins 1 h » remise en 2.73.7 est retirée.

## 2.73.7

- Préchauffage à l'heure habituelle de retour remis : un jour de travail, la PAC repart une heure (ton avance) avant ton heure de retour, même si tu es encore au travail. Toujours rien un jour de repos, une nuit dehors ou en congé. Plus de message « 🚗 Tu rentres bientôt » : seul « 🔥 Préchauffage lancé pour ton retour » reste.

## 2.73.6

- Jour de travail : un congé ou un férié déclaré dans le plugin Réveil compte comme jour de repos même si un réveil est posé ce jour-là (exception à 8 h…). Avant, l'exception passait devant le congé.

## 2.73.5

- Agent Énergie, jour de travail automatique : dans une zone de travail → travaillé ; sinon le week-end → repos ; en semaine, le plugin Réveil décide : congé, férié, absence ou pas de réveil ce jour-là → repos (pas de préchauffage à l'heure habituelle, machines jusqu'à l'heure du jour de repos). Ta règle « Jour de travail si », si tu en as une, reste prioritaire.

## 2.73.4

- Agent Énergie, jours de repos (week-end, ou ta règle « jour de travail ») : plus de préchauffage calé sur l'heure de retour habituelle. Le chauffage repart en zone Approche, sur « je rentre à… » ou à ton retour. La semaine ne change pas.

## 2.73.3

- Agent Énergie : les réévaluations (machine, voiture, gros appareil…) n'envoient plus rien quand il n'y a rien à faire (fini « Rien à faire, la batterie ne sera pas pleine aujourd'hui »).
- Rendez-vous programmés (Majordome…) : seulement des faits précis et utiles (heure, nom, action) ; pas de généralités ni de causes inventées ; rien de concret → aucun message.
- Nouveau Majordome : plus de « bilan du soir » à 20 h 30 par défaut.

## 2.73.2

- Veille « Absent, alarme pas armée » : plus de message quand tu désarmes à distance avant de rentrer. Il faut maintenant que l'alarme soit désarmée depuis la durée choisie (15 min) en plus de l'absence, et rien n'est envoyé si tu es en train de rentrer (zone Approche, « je rentre à… »).
- Agent Énergie : un seul conseil par programme de machine. Si le programme lu « clignote » (vide une minute puis revenu), plus de deuxième message identique.

## 2.73.1

- Agent Repas : « enregistre-la », « sauvegarde les recettes », « ajoute-la au carnet » sont vérifiés. Si l'IA répond sans avoir rien créé dans le carnet du plugin repas, elle est relancée une fois pour créer la ou les recettes. Si ça ne marche toujours pas, elle le dit franchement (« ❌ Je n'ai pas réussi à enregistrer… ») au lieu de prétendre que c'est fait.

## 2.73.0

- Veille « Équipement hors ligne » : un contrôle par jour (à 9 h, d'après le contrôle de santé de la nuit), et seulement les vraies coupures : plus de 12 h sans aucune communication. Un module 230 V qui se tait quelques heures n'est plus signalé. Chaque équipement n'est signalé qu'une fois par coupure ; plus de message « de nouveau en ligne ». Le contrôle toutes les 30 min est supprimé.

## 2.72.10

- Contre-vérification Frigate : Vision répond à une seule question, « y a-t-il vraiment une personne ? », sans chercher à savoir si c'est un habitant, un ouvrier ou un intrus (elle répondait « doute » alors qu'elle voyait bien la personne). Le bouton 🧪 pose exactement la même question que pour de vrai, avec le deuxième regard sur la personne recadrée en cas de doute.

## 2.72.9

- Bouton 🧪 de la contre-vérification Frigate : le verdict de Vision vient en premier (« Vision → 👤 personne confirmée : … »), puis la source de l'image. Avant, le message était coupé à 300 caractères et le verdict pouvait disparaître.

## 2.72.8

- Frigate : si l'image d'une détection ne se télécharge pas (« snapshots » désactivés dans Frigate pour la caméra), l'agent prend sa **miniature** avant de se rabattre sur l'image en direct.
- Bouton 🧪 de la contre-vérification : le message dit d'où vient l'image (détection, miniature ou direct) et, si c'est le direct, **pourquoi** (aucune détection pour ce nom de caméra, liste des détections qui ne répond pas, image de la détection introuvable).

## 2.72.7

- Tous les agents : réponse à la question posée seulement, en une ou deux phrases ; les détails, explications et propositions seulement si tu les demandes. Agent Repas : « c'est quoi ce soir ? » → le nom du plat, la recette ou les courses seulement sur demande. Les demandes programmées ne changent pas.

## 2.72.6

- Relais : marche aussi quand l'agent appelé est de type « Général » (ton Majordome n'était pas reconnu, il gardait toutes les questions).
- Log Claude : le début du jeton n'est plus écrit dans le log, seulement sa longueur.

## 2.72.5

- Relais du Majordome : les mots du sujet (« repas », « recette », « batterie »…) choisissent l'agent avant l'IA, qui ne tranche plus qu'en cas de doute. Le log dit à qui le Majordome a passé la question, ou pourquoi il l'a gardée.

## 2.72.4

- Retour proche : ne passe plus à 1 à l'heure habituelle de retour (fini « 🚗 Tu rentres bientôt » alors que tu es encore au travail). Il vient seulement de la zone Approche, d'un « je rentre à 22h30 » ou de la date de retour des vacances. Le chauffage pour ton retour continue avec l'heure de préchauffage.
- Messagerie : le Majordome passe la question à l'agent du sujet (repas, énergie, vision, agenda, surveillance) au lieu d'y répondre lui-même. S'il n'y a aucun agent du sujet, il répond.

## 2.72.3

- Conversations : chaque message précédent porte son heure (« [16:03] »). L'IA ne « corrige » plus une réponse juste à son heure parce que l'heure a avancé (ex. « préchauffage dans 5 min » dit à 16h03, puis « je me corrige, c'était 16h08 » à 16h21).
- Agent Énergie : l'IA connaît la consigne de retour (variable « consigne », celle de la PAC si tu l'as choisie).

## 2.72.2

- Commande à choix avec un état (mode du MultiPlus) : si l'appareil est déjà dans le mode voulu, rien n'est envoyé et aucun message ne part (avant : au premier passage, « On » était renvoyé alors qu'il l'était déjà).

## 2.72.1

- Commandes à choix avec un état (ex. mode du MultiPlus) : l'agent vérifie que le mode est bien passé. Sinon il renvoie la commande au plus toutes les 10 min (« 🔁 MultiPlus toujours en « On » au lieu de « Charger only » : je renvoie la commande », un message au 1er et au 3e essai), puis « ✅ … bien passé » quand c'est bon.

## 2.72.0

- Agent Énergie, nouvelle carte « Protection de la batterie (mode de l'onduleur) » : batterie à 20 % ou moins (2 min de suite), l'onduleur passe en « Charger only » (il ne décharge plus la batterie, elle se recharge) ; remontée à 40 %, il revient en « On ». Entre les deux, rien ne change. Seuils et modes réglables, notification courte à chaque changement.

## 2.71.4

- Contre-vérification Frigate : seulement une notification « 👤 Personne vue par Caméra garage à 14:30 : … » avec la photo, quand Vision confirme qu'il y a bien une personne. Plus de lumières, d'annonce ni de suivi, et la commande « Intrusion » de l'agent n'est pas touchée (aucun scénario déclenché). Vision vérifie seulement qu'il s'agit bien d'une personne (Frigate se trompe parfois : ombre, animal, reflet).

## 2.71.3

- Contre-vérification Frigate : l'agent demande à Frigate la détection de **personne des 2 dernières minutes** sur la caméra (avant : la dernière détection, qui pouvait être une voiture ou une vieille image). Aucune personne récente : rien n'est analysé.

## 2.71.2

- Contre-vérification Frigate : bouton 🧪 sur chaque caméra choisie. Il récupère l'image sur le serveur Frigate (dernière détection, sinon image en direct), la fait analyser par Vision et t'envoie la photo avec la source et le verdict. Alarme armée ou non, sans lumières ni suivi. Si rien n'est récupéré, le message dit quelle adresse ne répond pas.

## 2.71.1

- Contre-vérification Frigate : tu choisis les caméras avec le bouton « Caméra Frigate » sous la case (avant : toutes les caméras, sans les voir). Sans caméra choisie, rien n'est contre-vérifié.

## 2.71.0

- Agent Vision, nouvelle case « Contre-vérifier les détections Frigate » : quand l'alarme est armée et qu'une caméra Frigate voit une personne, Vision analyse l'image de l'évènement (puis la personne recadrée en cas de doute). Tu n'es prévenu (photo « 🚨 INTRUSION », lumières, annonce, suivi) que si Vision confirme. Fausse alerte ou doute : journal seulement. Si Vision ne peut pas analyser, tu es prévenu quand même.
- Objets analysés par défaut : les personnes seulement (plus les voitures).

## 2.70.1

- Messages « hors ligne » plus simples à lire : regroupés par pièce, une ligne par pièce, sans noms techniques (« 1 module sans nom », pas de famille zigbee/IP). Un capteur de porte ou fenêtre muet est cité « (ne répond plus) ».

## 2.70.0

- Agent Surveillance, nouvelle veille « Équipement hors ligne » (IP, zigbee, Z-Wave, Bluetooth) : d'après le contrôle de santé, rafraîchi toutes les 30 min tant que la veille existe. Hors ligne depuis la durée choisie (60 min par défaut) : un seul message pour tous ceux qui viennent de tomber, **au plus un par équipement et par jour**, puis « ✅ De retour » s'il y avait eu un message. Exclusions par nom (ex. Ping mesh).
- Portes et fenêtres : un capteur hors ligne est cité « (capteur muet) » au départ et le soir, et ignoré par « ouvert pendant que le chauffage tourne ».

## 2.69.1

- « Ouvert à mon départ » / « Ouvert le soir » : vraiment un seul message par départ (ou par soir). Modifier la veille pendant l'absence (cocher « Inversé », ajouter un capteur) relançait le message.

## 2.69.0

- Veilles de portes et fenêtres (départ, soir, chauffage, ouvert trop longtemps) : une ligne par capteur, avec sa propre case « Inversé ».
- Bouton « Toutes mes portes et fenêtres (types génériques) » : ajoute les commandes typées Porte, Fenêtre, Garage ou Portail. Les contacts zigbee sont inversés d'office (ils valent 1 quand c'est fermé).
- La case « Inversé » de la veille entière (2.68.0) est reportée sur chaque capteur.

## 2.68.0

- Agent Surveillance, nouvelles veilles de sûreté (lecture seule : l'agent prévient, il n'arme rien et n'ouvre rien) :
  - « Ouvert à mon départ » : un message après X min d'absence avec ce qui est resté ouvert, une fois par départ, rien si tout est fermé ;
  - « Ouvert le soir » : à l'heure choisie (23:00 par défaut), la liste de ce qui est ouvert, une fois par soir ;
  - « Ouvert pendant que le chauffage tourne » : porte ou fenêtre ouverte depuis X min alors que la PAC de l'agent Énergie tourne ;
  - « Alerte (incendie, panne de la centrale…) » : message immédiat et annoncé, répété toutes les 10 min.
- Case « Inversé (1 = fermé) » sur les veilles de portes, fenêtres, fuites et alertes (contacts zigbee qui valent 1 quand c'est fermé).
- Plusieurs capteurs dans une même veille : le bouton liste les ajoute à la suite, et le message nomme celui qui est concerné (« Fenêtre (Chambre Papa) »).
- Bouton « Tester » des portes et fenêtres : dit ce qui est ouvert maintenant, pour vérifier la case « Inversé ».

## 2.67.2

- « Consigne à ton retour » est maintenant dans la carte Chauffage, sous « Température de la maison ». Elle était cachée dans les réglages avancés.

## 2.67.1

- Mode test : seulement les actions et les infos. Plus de 🧪 pour les conseils (qui partaient en double), les questions, les règles proposées ni l'apprentissage de la nuit.

## 2.67.0

- « Lance le chauffage à 22h30 », « éteins le chauffage dans 20 min » : programmé, plus fait tout de suite. Réponse « ⏰ Chauffage allumé à 22h30. » (avec « demain » si l'heure est déjà passée), puis « 👍 Chauffage allumé. » à l'heure dite.

## 2.66.2

- Chauffage par message : une seule réponse claire (« 👍 Chauffage allumé. » ou « 👍 Chauffage éteint. Il reste arrêté jusqu'à ton prochain départ ou retour. »), sans le 🧪 du journal ni « 👍 remis comme le veut la règle » en plus.

## 2.66.1

- Moteur Claude : une action écrite sans le bloc ```actions (par ex. `{"faire":"chauffage","etat":"marche"}` tout seul) est quand même faite, et le JSON ne t'est plus renvoyé tel quel.

## 2.66.0

- Nouvel outil « chauffage » pour l'IA des agents Énergie et Majordome. Une demande tournée autrement (« il fait froid, mets un peu de chauffage »), même avec des fautes, est comprise par l'IA, puis faite par le plugin : il vérifie l'état et répond court (« 🔥 déjà en marche » ou « 👍 Chauffage éteint… »). La réponse du plugin remplace le texte de l'IA, et l'IA n'utilise plus les commandes « state on / state off » de la PAC.

## 2.65.1

- « Allume / éteins le chauffage » : les fautes de frappe passent (« eteints », « allumes », « arret »…).

## 2.65.0

- « Allume le chauffage », « éteins la PAC », « coupe le chauffage » : compris sans IA, comme le bouton. L'agent regarde d'abord l'état (« 🔥 Le chauffage est déjà en marche. »), sinon il agit et répond « 👍 Chauffage éteint. Je n'y touche plus jusqu'à ton prochain départ, retour ou surplus. ».
- Réponses de l'IA (moteur Claude) : si une action est refusée, la réponse ne prétend plus l'avoir faite. Elle dit seulement « ❌ Pas fait : … ».

## 2.64.0

- Plus de « 🔥 Préchauffage lancé » (ni d'ordre envoyé) quand la PAC tourne déjà, par exemple si tu l'as lancée à la main avant.
- « Je rentre à 22h30 », « j'arrive dans 20 min », « je serai là vers 19h » : l'heure de retour est notée sans IA, avec une seule réponse « 👍 Retour à 22h30 noté. ». Le chauffage est relancé à temps, même un jour de repos ou après une soirée prévue dehors.
- Retour à la maison : plus de message de l'IA. Si le chauffage tourne déjà (préchauffage), rien n'est envoyé.

## 2.63.0

- Correctif : un agent désactivé bloquait encore les appareils de ses règles (« déjà pilotée par une règle de l'agent… »). Seuls les agents actifs comptent maintenant.
- Vacances / Absent : il faut être revu à la maison 10 min pour que l'état se termine. Un trou de géolocalisation ne finit plus les vacances.
- Tests : 80 cas du chauffage et du chauffe-eau sur des journées simulées (PAC qui ne répond pas, géolocalisation qui clignote, retour du travail, soirée dehors, vacances, surplus, réglages décochés, redémarrage, changements à la main).

## 2.62.0

- Chauffage : la PAC ne s'arrête qu'après 10 min d'absence. Un trou de géolocalisation ne la coupe plus.
- Chauffe-eau, vacances : dans les 6 h avant ton retour, la température normale revient tout de suite, même s'il n'y a pas d'achat au réseau. Avant, elle pouvait rester à 20 °C jusqu'au soir.
- Sans Majordome, la maison est toujours en « Normal » : un état Absent ou Vacances ne peut plus rester bloqué.
- Nouveaux tests : tous les cas du chauffage et du chauffe-eau sur une journée simulée (à la maison, départ, main, surplus, vacances).

## 2.61.0

- Chauffage sur le surplus, sans va-et-vient : une fois lancée par le surplus, la PAC continue tant qu'on n'achète pas au réseau et que la batterie reste au-dessus de 90 %. Avant, la PAC mangeait elle-même le surplus et s'arrêtait aussitôt, puis repartait 10 min plus tard.
- Correctif : quand une règle de l'agent remettait en marche un appareil (par ex. le surplus), la règle d'arrêt prenait ça pour un changement à la main et laissait la PAC tourner. Le changement à la main est maintenant suivi par appareil, et ce que fait l'agent lui-même n'en est plus un.
- Le message « ✋ changé à la main » dit maintenant « jusqu'au prochain changement (départ, retour ou surplus) ».

## 2.60.4

- Correctif : la création d'un équipement échouait (erreur MySQL « Unknown column 'oaQuiet' »). Deux variables internes étaient prises pour des colonnes de la base.

## 2.60.3

- Correctif : « ✋ … changé à la main » était renvoyé chaque minute. Une autre règle sur le même appareil (« chauffage sur le surplus », toujours fausse) effaçait la mémoire du changement à chaque passage. Seul un vrai changement de la condition d'une règle la remet à zéro.

## 2.60.2

- Changement à la main : quand tu remets l'appareil dans l'état que veut la règle (par exemple tu relances le chauffage en étant à la maison), le pilotage normal reprend tout de suite. Tu es prévenu (« 👍 Arrêt PAC remis comme le veut la règle : je reprends le pilotage normal ») si le mode test est coché ou la règle à « prévenir ».

## 2.60.1

- Changement à la main : il est maintenant reconnu même juste après une commande de l'agent. Le critère est l'heure du dernier changement d'état de l'appareil : s'il a bougé après notre commande, c'est toi qui l'as changé, et on n'y touche plus. Avant, un arrêt fait quelques secondes après une remise en marche était pris pour une commande perdue, et la PAC repartait 10 min plus tard. S'il n'a pas bougé depuis notre commande, elle est perdue et on la renvoie.

## 2.60.0

- **Changement à la main respecté** : si tu arrêtes (ou rallumes) un appareil piloté par une règle, par exemple le chauffage quand tu es à la maison, l'agent ne le remet plus dans l'état de la règle. Il le laisse tel quel jusqu'au prochain changement de la condition (départ, retour, surplus…), puis la règle reprend la main. Tu es prévenu une fois (« ✋ Arrêt PAC changé à la main : je n'y touche plus jusqu'à ton prochain départ ou retour ») si le mode test est coché ou la règle à « prévenir ». Une commande perdue (l'appareil n'a jamais atteint l'état voulu) est toujours renvoyée.

## 2.59.4

- Messagerie : « merci », « ok super », « 👍 »… ne déclenchent plus de réponse. Avant, « Merci » partait à l'agent Vision, qui refaisait une analyse des caméras.
- Énergie : l'évènement de retour devient « tu viens de rentrer à la maison » (au lieu de « quelqu'un »). En mode test, les lignes internes « Réévaluation : … » ne sont plus envoyées, puisque le message de l'IA qui suit suffit.

## 2.59.3

- Machines : sans programme choisi, une machine n'est plus « prête » du tout. Avant, les variables le disaient encore à l'IA, qui en parlait dans « Infos énergie ». Sans programme, il n'y a ni conseil, ni lancement au soleil, ni mention dans les messages.

## 2.59.2

- Conseil : une machine prête sans programme choisi n'apparaît plus dans le conseil. Avant, elle donnait « je ne connais pas ce programme, je te laisse choisir ». Le conseil sur la machine vient quand tu choisis le programme.

## 2.59.1

- Correctif chauffage : le préchauffage pour ton retour s'arrêtait puis repartait (« Préchauffage lancé », « Chauffage arrêté », « Préchauffage lancé »…). En chauffant, la maison repoussait l'heure de lancement calculée, et la règle « arrêté quand tu es absent » reprenait la main. Une fois lancé, le préchauffage est maintenant gardé jusqu'à ton retour (ou 2 h après l'heure prévue), et la règle d'arrêt ne joue plus pendant le préchauffage.

## 2.59.0

- Agent Énergie : le **mode observation est retiré**. L'agent pilote toujours. Pour suivre ce qu'il fait, coche **Mode test** (partie Notifications) : un message court à chaque action (« ☀️ Batterie pleine : surplus dans le chauffe-eau », « 🔥 Préchauffage lancé pour ton retour »…) et à chaque info qui change.

## 2.58.5

- Mode test : plus de message sur l'heure de préchauffage prévue. Tu es prévenu quand le préchauffage est lancé (« 🔥 Préchauffage lancé pour ton retour »). Si tu es à la maison, le message est « 🔥 Chauffage en marche : tu es là ».

## 2.58.4

- Mode test : « 🔥 Préchauffage prévu à… » n'est plus renvoyé chaque fois que l'heure glisse d'une minute. Le message part seulement quand un préchauffage apparaît ou que l'heure bouge d'au moins 15 min.

## 2.58.3

- Mode test, agent en observation : au lieu de « Observation : « Chauffage arrêté quand… » → j'aurais : Lancerait [Chauffage et Ventilation][Arrêt PAC]… », tu reçois « 👀 J'aurais fait : ❄️ Chauffage arrêté : personne à la maison ». Le détail reste dans le journal.

## 2.58.2

- Mode test de l'agent Énergie : des messages courts et clairs, un par règle appliquée (« ☀️ Batterie pleine : surplus dans le chauffe-eau (65 °C) », « 🚿 Chauffe-eau revenu à 55 °C », « 🔥 Chauffage en marche », « ❄️ Chauffage arrêté : personne à la maison », « ☀️ Surplus dans la voiture »…), et des phrases pour les infos (« 🔋 La batterie est pleine », « 🚪 Tu es parti », « 🏠 Tu es rentré », « 🚗 Tu rentres bientôt », « 🔥 Préchauffage prévu à 16h20 »).

## 2.58.1

- Agent Énergie : case **Mode test** (« Me prévenir »). Elle envoie un message pour chaque action, avec la commande et la valeur, et pour chaque ligne du journal : cycle de machine, observation (« j'aurais… »). Elle envoie aussi chaque changement d'une info d'état : présent, retour proche, batterie pleine, jour de travail, heure de préchauffage, batterie pleine vers. Les messages « ⚡ » habituels sont alors remplacés pour éviter les doublons. À décocher après les essais.

## 2.58.0

- Absences courtes et vacances, sans nouveau mécanisme, à partir de l'état de la maison du Majordome :
  - **Nuit dehors** (état Absent) : le chauffage ne se relance pas à ton heure de retour habituelle. Dès que tu es vu au travail ou que tu rentres, tout reprend comme d'habitude.
  - **Vacances** (avec date de retour) : pas de relance habituelle. Le chauffage se relance avant la date de retour, avec le préchauffage appris ou au moins 3 h d'avance. Le chauffe-eau ne chauffe que sur le surplus et redescend à sa température « En vacances » (20 °C par défaut, nouveau champ de la carte). Sa température normale revient 6 h avant ton retour.
  - **Surplus** : inchangé, il passe avant tout, quel que soit l'état.

## 2.57.1

- Les règles libres que la 2.56 avait désactivées (préfixe « [remplacée par la grille] ») sont réactivées avec leur nom d'origine à l'enregistrement de l'agent Énergie, ou à la mise à jour.

## 2.57.0

- **Agent Énergie remis comme en début d'après-midi** (2.50) : cartes Mes appareils, règles, conseil, machines (créneau solaire, courbes, programme connu ou non). Sont retirés : la grille de la maison, le tableau état × appareil, les dérogations, et le lien entre l'état de la maison et l'énergie (variables `absent_nuit`, `vacances`, `heures_avant_retour`, retour proche selon les vacances).
- Conservés : l'état de la maison du Majordome (Normal, Absent, Vacances) pour les repas et les questions de position ; le correctif de la commande Réseau (une grille 2.55 rangée par erreur dessus est retirée, avec un avertissement dans le log) ; le champ en double retiré ; une carte décochée reste décochée.

## 2.56.0

- **Correctif important** : en 2.55, la grille était rangée sous la même clé que la commande **Réseau** de l'agent Énergie. La page ne s'enregistrait plus (erreur « push is not a function ») et la commande Réseau pouvait être écrasée. La grille a maintenant sa propre clé. Si la commande Réseau a été effacée, un avertissement est écrit dans le log : choisis-la de nouveau.
- Correctif : le champ « Puissance du chauffage » était présent deux fois dans la page.
- Ménage de l'agent Énergie : les **cartes** Chauffage et Chauffe-eau disent quoi (commandes, consigne, hors-gel, températures, seuils de surplus) et la **grille** dit quand. Leurs anciennes règles propres (« arrêter en mon absence », « relancer avant mon retour », surplus du chauffe-eau) sont remplacées par la grille, qui est le seul maître de ces deux appareils. Les règles libres qui les touchaient sont désactivées à l'enregistrement, avec le préfixe « [remplacée par la grille] ». Nouveaux réglages : consigne et hors-gel pour le chauffage, marche et arrêt (facultatifs) pour le chauffe-eau.
- La grille n'a plus ses propres commandes (version 2.55) : elle utilise celles des cartes. Par défaut, chauffage et chauffe-eau sont en marche les jours de travail et de repos, arrêtés en absence et en vacances, avec le surplus solaire utilisé partout.

## 2.55.1

- Grille de la maison : chauffe-eau avec consigne (facultative), une température normale (par ex. 55 °C) et une température « sur le surplus » (par ex. 65 °C). Avec Surplus coché, il monte à la température « surplus » quand le surplus solaire dépasse le seuil (après 5 min), puis revient à la normale ou s'arrête selon la case Chauffe-eau.

## 2.55.0

- Agent Énergie : la **grille de la maison** remplace le tableau libre. Elle a une ligne par cas : Travail et Repos (l'état Normal, selon le jour), Absent et Vacances. En face, des cases à cocher : Chauffage (avec la consigne), Chauffe-eau, Surplus solaire. Les commandes se règlent une seule fois au-dessus de la grille : consigne, marche et arrêt facultatifs, hors-gel, chauffe-eau marche et arrêt, seuil de surplus, relance avant le retour. Chauffage coché : la consigne quand quelqu'un est là ou rentre bientôt, le hors-gel sinon. Surplus coché : en marche sur le surplus solaire, même si l'appareil est décoché. La grille est le seul maître du chauffage et du chauffe-eau, ce qui supprime les contradictions entre règles.

## 2.54.0

- **État de la maison** (machine à états) : Normal, Absent (soirée ou nuit dehors), Vacances (avec date de retour). Les transitions sont fixes : on change d'état par une phrase au Majordome ou par un oui à ses questions de position (zone de la maison quittée → vacances ? ; zone de nuit dehors le soir → tu dors là-bas ?). Le retour en Normal est automatique : vu au travail, rentré, ou date passée. L'IA ne décide plus rien, elle comprend seulement tes phrases. Les réponses « oui », « oui jusqu'à jeudi 18h » et « non » sont traitées sans IA.
- Repas : retirés jusqu'au retour (gamelles comprises), remis si tu rentres plus tôt.
- Agent Énergie : tableau « Selon l'état de la maison » (appareil × Absent × Vacances). En vacances, les appareils repartent quelques heures avant le retour (3 h par défaut, avec `retour_proche`). Nouvelles variables de règles : `absent_nuit`, `vacances`, `heures_avant_retour`.
- Majordome : commandes « État de la maison » et « Retour prévu », réglages des zones, bouton « Revenir en Normal ».
- Retiré : les dérogations par appareil (versions 2.51 à 2.53), remplacées par l'état de la maison. Les dérogations encore en cours sont ignorées.

## 2.53.0

- Dérogations : nouvelle fin « au travail ». La dérogation s'arrête dès que tu es vu dans une zone de travail (zone OwnTracks et « zones de travail » de l'agent Énergie, par ex. Airbus, Agence). La marche normale reprend alors, avec la chauffe avant ton retour comme d'habitude, et une fin de secours s'applique si tu n'es pas vu. Le Majordome l'utilise pour « nuit dehors, au travail demain ».

## 2.52.2

- Majordome : ce que tu dis passe avant la présence détectée. La géolocalisation peut être en retard, ou tu prépares ton départ depuis la maison : il ne te contredit plus avec « tu es à la maison ».

## 2.52.1

- Majordome : il distingue le départ (« je pars », « je suis en vacances ») du retour (« je suis là dans 10 min », « j'arrive », « je rentre »). Il sait par l'agent Énergie si quelqu'un est à la maison et si un retour est proche. Au retour, il ne dit que ce qui change : repas à remettre si tu rentres plus tôt, dérogation à finir. S'il hésite, il pose une seule question courte sans rien faire. Le dernier message compte plus que la conversation d'avant.

## 2.52.0

- Majordome : il ne parle plus des alertes passées (intrusion, démon, veilles), puisque tu les as déjà reçues. Son résumé des autres agents ne contient plus les réponses ni le journal des agents Vision et Surveillance. Il garde l'état actuel : appareils hors ligne, piles.
- Majordome : il ne propose plus de règle ni d'action qu'on ne lui a pas demandée (fini « je peux te proposer une règle pour les lumières »). Ce qui est programmé se fait tout seul, sans qu'il en parle. Ce qui ne l'est pas, il n'en parle pas non plus.
- Rendez-vous programmés : s'il n'y a rien d'utile ou de nouveau à dire, l'agent répond « RIEN » et aucun message n'est envoyé. Une ligne est écrite dans le journal.
- Rendez-vous par défaut du Majordome : ce qui t'attend aujourd'hui, ce qui est prévu demain et ce qui reste à régler maintenant, sans les alertes de la journée. Ceux que tu n'as pas modifiés sont mis à jour.

## 2.51.2

- Repas retirés : le compte rendu est court (« Repas du 15/12 midi et soir retiré, gamelle du 14/12 soir annulée »). L'IA sait que les courses et les gamelles se mettent à jour toutes seules : elle ne te renvoie plus vers @Repas pour le faire.

## 2.51.1

- Repas retiré au départ : si le midi retiré était une gamelle (restes du soir d'avant), la gamelle est annulée aussi. Le soir ne prévoit plus la portion en plus.
- Majordome : il connaît la liste des appareils que l'agent Énergie pilote vraiment (règles actives) et ses dérogations en cours. Il ne parle plus de chauffage ou de préchauffage si rien n'est réglé.
- Test fiabilisé (il dépendait de l'heure de lancement).

## 2.51.0

- Dérogations (agent Énergie) : la marche normale, ce sont les règles. Une dérogation sort un appareil de sa marche normale (coupé, ou autre consigne) jusqu'à une heure ou jusqu'à ton retour. Elle passe avant les règles, puis les règles normales reprennent la main. Tu peux la demander par la messagerie (« coupe le chauffe-eau jusqu'à samedi 14 h »), ou le Majordome la pose quand tu pars, avec une fin choisie avec réflexion (« pas là ce soir, au travail demain » → fin demain matin, avant le créneau normal). Elle ne vise qu'un appareil qui a une marche normale, jamais la sûreté, et dure 30 jours au plus. Elle est visible et annulable dans l'agent Énergie, avec un message à la fin. En mode « Proposer », elle est proposée avant d'être faite.

## 2.50.0

- Départ et repas : le Majordome et l'agent Repas peuvent retirer un repas que tu ne prendras pas à la maison (midi, soir ou la journée). Le plugin repas le passe à 0 couvert et ne le compte plus dans les courses. Il suffit de dire « annule » pour revenir aux couverts automatiques. Quand tu dis que tu pars, le Majordome te le propose. Ça passe par l'action `absence_repas`, et le Majordome n'a pas besoin de la case repas.
- Majordome : il ne parle que de ce qui figure dans les données (pas de chauffage ni d'équipement non réglé) et n'invente plus de cause à une panne (il rapporte « pile vide », « hors ligne depuis… »). Sur la messagerie, il répond court : 6 points au plus, le plus important d'abord.

## 2.49.0

- Majordome recentré : il fait le lien entre les agents au lieu de refaire leur travail. À chaque demande, il reçoit ce que savent les autres agents : la dernière réponse de chacun, la décision et la prévision de l'agent Énergie, la santé de Jeedom, le dernier verdict de l'agent Vision, le repas du jour et le journal des dernières 24 h de chaque agent. Il s'appuie dessus et cite l'agent concerné. Pour une demande détaillée d'un seul domaine, il répond court et te propose d'écrire à l'agent concerné (@nom).
- Rendez-vous du Majordome : résumé du matin et bilan du soir faits à partir des autres agents. La liste de courses du vendredi est retirée : elle reste à l'agent Repas. Les rendez-vous par défaut non modifiés sont mis à jour à l'installation de la version, et ceux que tu as écrits sont gardés.
- Messagerie : le Majordome reçoit les questions qui touchent plusieurs sujets, le résumé de la journée et le confort (lumières, volets, départ et retour).

## 2.48.2

- Messagerie simplifiée : le choix de conversation par l'IA (version 2.48.0) est retiré. Une réponse courte va au dernier agent qui t'a répondu ; si tu parles à deux agents en même temps, préfixe avec `@repas …`. On garde le délai « Suite sans mot d'appel », compté depuis la réponse de l'agent (15 min si le réglage est à 0).

## 2.48.1

- Relecture : le kWh mesuré au compteur en fin de cycle ne modifie plus un programme qui a déjà sa courbe (cohérent avec « programme connu non réenregistré »).
- Messagerie : le délai de suite suit le réglage « Suite sans mot d'appel » (15 min si 0) au lieu d'un délai fixe de 15 min. Les messages du système (« ⏳ réfléchit… », erreurs) ne remplacent plus la dernière réponse retenue d'un agent. Le choix de conversation réessaie si Ollama est occupé.
- Aides mises à jour (alarme : annonce dès le déclenchement ; courbes : programme connu non réenregistré ; messagerie : plusieurs conversations).

## 2.48.0

- Messagerie, plusieurs conversations en parallèle : le plugin retient chaque agent qui t'a répondu et le début de sa réponse, et non plus seulement le dernier agent. Pour une réponse courte (6 mots au plus) dans les 15 min : si un seul agent t'a répondu, elle va à cet agent ; si plusieurs t'ont répondu, l'IA choisit la conversation que tu continues (« enregistre la » → l'agent Repas qui a proposé la recette, même si le Majordome a répondu après). Si c'est une nouvelle demande, le tri normal reprend.

## 2.47.8

- Messagerie : le délai « Suite sans mot d'appel » compte maintenant depuis la réponse de l'agent et non plus depuis la question. Une recette longue à préparer ne fait plus expirer la conversation. Valeur conseillée : 15 min, pour répondre « enregistre-la » sans @agent.

## 2.47.7

- Courbes machines : un programme déjà mesuré n'est plus réenregistré, sa courbe et ses kWh restent ceux du premier cycle. Pour le refaire, supprime sa courbe dans l'onglet Machines. Un programme inconnu (ou « sans programme ») est toujours enregistré.

## 2.47.6

- Alarme armée + détecteur déclenché : message WhatsApp immédiat « 🚨 Alarme armée : … déclenché à HH:MM. Analyse des caméras en cours… » et annonce sur l'enceinte tout de suite, sans attendre photos ni analyse. Les lumières restent réservées au verdict INTRUSION. Si toutes les caméras disent RAS, un message « ✅ Analyse terminée : rien d'anormal » clôt l'alerte. L'alarme elle-même n'est jamais touchée.

## 2.47.5

- Programme jamais mesuré (ni courbe ni kWh appris) : le conseil ne propose pas d'heure, il dit qu'il ne connaît pas encore ce programme et te laisse choisir. Nouvelle variable de règles machine_connu (1 = programme déjà mesuré), par ex. pour ne lancer automatiquement que les programmes connus.
- Machine prête : l'agent attend que le programme soit choisi avant de conseiller (durée, kWh et courbe du bon programme), et conseille de nouveau si tu changes de programme ou de température (1 min suffit entre deux conseils dans ce cas). Les commandes de programme et de température sont écoutées par le démon.

## 2.47.4

- Onglet Machines : courbes apprises en tableau compact (le plus récent en haut, défilement), un seul graphique affiché (celui de la ligne cliquée), filtre quand il y a beaucoup de programmes, bouton pour oublier une courbe (et son kWh appris).

## 2.47.3

- Revue du code : retrait du code mort (readHistory, curveSummary, adviceInstruction, watchFromCard, enAct, frigateBurst/burst : jamais appelés).
- Textes remis d'accord avec le code : règles réévaluées sur vrai changement (et non « toutes les 5 min »), démon au plus toutes les 60 s (et non 20 s), santé une fois par jour à 3 h, « le conseil ne pilote rien, seules tes règles pilotent », veille alarme une fois par départ, nouvelles veilles (texte « Terminé », démons, équations) dans la documentation.

## 2.47.2

- Photos commentées par caméra : plus de « Seule cette caméra m'est accessible » / « Je n'ai accès qu'à cette caméra » (consigne + nettoyage), plus de « . » orphelin ni de nom de caméra répété au début du texte.
- « Où est … sur les caméras » est traité comme une question (une seule réponse), même avec le mot « caméras ».

## 2.47.1

- Correction : « Ajouter une veille » en créait 2 (et Tester / bouton liste s'exécutaient 2 fois) après avoir rouvert un agent : les événements de la liste des veilles sont maintenant posés une seule fois.

## 2.47.0

- Veille « Démon de plugin arrêté » : après l'alerte, l'IA de l'agent analyse pourquoi (état Jeedom du démon, dépendances, fin des logs du plugin avec les erreurs en priorité, clés et mots de passe masqués) et envoie en 3 phrases la cause probable et la première chose à faire. En arrière-plan : l'alerte part tout de suite.

## 2.46.1

- Veille « Démon de plugin arrêté » : contrôle une fois par heure (au lieu de toutes les 2 min) ; un message dès qu'un démon est trouvé arrêté, un autre quand il repart.

## 2.46.0

- Surveillance : nouvelle veille « Démon de plugin arrêté ». Un message si le démon d'un plugin (gestion automatique activée) reste arrêté plus de N min (5 par défaut, le temps que Jeedom le relance), un seul par arrêt, puis « ✅ Démon … reparti ». Plugins à ignorer dans le champ (ex. mcpia, enerSol). Contrôle toutes les 2 min, indépendant du bilan santé quotidien.

## 2.45.5

- Correction : « image introuvable ou illisible » sur une caméra au nom en majuscules (GARAGE). Le nettoyage des photos (100 max) triait les fichiers par nom au lieu de la date et effaçait la photo qu'on venait de prendre. Il garde maintenant les 150 plus récentes, jamais celle en cours.

## 2.45.4

- Log : plus de ligne « passage des 5 minutes ignoré » toutes les 5 min.

## 2.45.3

- Onglet Machines : le nom de chaque machine (et sa pièce) s'affiche en titre de son bloc.

## 2.45.2

- Courbes des machines : le cycle entier est gardé, du départ à « Terminé ». Départ dès que la machine passe en marche (état), même à faible puissance (prise d'eau) ; les moments à faible puissance (trempage, anti-froissage du sèche-linge) restent dans la courbe et les kWh ; fin à « Terminé ». Sans commande d'état : départ au-dessus de 10 W, fin après 10 min sous 5 W.

## 2.45.1

- Onglet Machines : commande « Température de lavage ». Le programme et sa température sont appris ensemble (« Coton · 40 °C » et « Coton · 60 °C » ont chacun leurs kWh, durée et courbe) ; la température est gardée dans le profil.

## 2.45.0

- Agent Énergie : nouvel onglet « Machines ». Pour chaque machine hOn (lave-linge, sèche-linge…, avec ou sans démarrage à distance) : commandes Programme sélectionné, Programme en cours, État machine et Puissance (W), choisies avec le bouton liste (vide = lu automatiquement dans hOn), et les courbes apprises en graphique.
- Le programme sélectionné sert à prévoir kWh / durée / courbe ; le programme en cours range la courbe ; l'état (« Terminé ») termine le cycle.

## 2.44.1

- Courbes des machines : plus de « phases » ; la courbe réelle est affichée en graphique sous chaque machine (puissance moyenne minute par minute, pics en clair).
- Choix du créneau solaire avec la vraie courbe : énergie de la machine heure par heure comparée au surplus prévu de chaque heure (un gros surplus pendant une heure de faible conso ne compte plus pour la suite). L'IA reçoit la courbe en Wh heure par heure.

## 2.44.0

- Agent Énergie : courbes de consommation des machines. Avec une commande de puissance (W) par machine, le démon relève la puissance toutes les 10 s pendant chaque cycle (lancé par l'agent ou à la main). Début au-dessus de 10 W, fin après 10 min sous 5 W ou dès que hOn dit « terminé » ; une pause (trempage) ne coupe pas le cycle.
- Par programme : courbe minute par minute (moyenne et pic), durée réelle, kWh, pic de puissance et phases de forte conso (chauffe), mis à jour à chaque cycle. Résumé affiché sous chaque machine.
- La durée et les kWh appris servent au choix du créneau solaire ; nouvelles variables de règles machine_pic (W) et machine_duree (min) ; l'IA reçoit la forme de la courbe (« forte conso de 0 à 15 min ~2000 W ; le reste ~150 W »).

## 2.43.0

- Intrusion : deuxième regard sur chaque DOUTE. Le zoom de la zone suspecte (pleine résolution) est renvoyé au modèle avec une question fermée « est-ce une personne ? ». NON → RAS, rien envoyé, « doute levé au zoom » dans le journal. OUI → INTRUSION (lumières, annonce, vidéo). Réponse illisible → reste DOUTE. Le contexte de la caméra est utilisé aussi.

## 2.42.0

- Agent Vision : « Contexte des caméras », une ligne par caméra (« Nom : où elle est, ce qu'on y voit, ce qui est normal »). Ajouté à chaque analyse (intrusion, sonnette, photos, questions comme « où est le chien ? ») et à la rédaction de la réponse : réponses mieux situées, moins de faux doutes (reflets, phares, objets connus).

## 2.41.5

- Correction importante : Jeedom rend déjà décodé le JSON gardé dans la configuration ; le plugin le relisait comme du texte et perdait son état à chaque passage. Conséquences corrigées : veilles renvoyées chaque minute (au lieu d'une fois / du rappel prévu), état des règles d'énergie, machines, apprentissage, actions et questions en attente qui repartaient de zéro.
- Veille « Absent, alarme pas armée » : un seul message par départ, plus de rappel ; ça recommence au départ suivant.

## 2.41.4

- « Où est… » : même quand aucune caméra n'est sûre (le modèle hésite sur plusieurs), l'IA désigne UNE seule caméra, la plus probable : une seule photo, une seule réponse, sans parler des autres.

## 2.41.3

- Questions aux caméras : chaque caméra répond SÛR / PEUT-ÊTRE / RIEN. Dès qu'une caméra voit clairement ce qui est cherché, les « peut-être » des autres caméras sont oubliés (ni photo, ni mention dans la réponse). « Où est… » : une seule caméra, la plus sûre.

## 2.41.2

- Veille « Absent, alarme pas armée » : si la présence ou l'alarme est inconnue (règle « Tu es là si » vide ou commande introuvable), un avertissement est écrit dans le log (1 fois par heure) au lieu de ne rien faire en silence.
- Bouton Tester de cette veille : dit si tu es là / absent, si l'alarme est armée, et si la veille peut fonctionner.

## 2.41.1

- Messagerie : un message court (6 mots au plus) dans les 15 min après une réponse va au même agent, sans demander à l'IA (« @agent enregistre-la », « @agent oui », « @agent et pour 2 ? »).
- Tri par l'IA : « aucun » n'est plus retenu quand c'est la suite d'une conversation de moins de 30 min.

## 2.41.0

- Agent Repas : peut créer une recette dans le carnet du plugin repas quand tu le demandes (WhatsApp « @agent crée-moi une recette de … »). Avec Claude : bloc d'action « recette » ; avec Ollama : outil repas_creer_recette. C'est le plugin repas qui l'enregistre et l'adapte au plan (origine « IA »). Un nom déjà pris est refusé.

## 2.40.1

- Veilles : messages clairs (« 🥛 Réfrigérateur trop chaud : 9,2 °C depuis 30 min (alerte au-dessus de 8 °C) »), virgule et unité sur la valeur et le seuil.
- Bouton Tester : « Test — voici le message que tu recevras : « … » En ce moment : 5,1 °C → tout va bien, pas d'alerte. »

## 2.40.0

- Veilles : nouveau type « Équation Jeedom » : tu écris ta condition comme dans un scénario (#[Objet][Équipement][Commande]# == "Terminé", &&, ||, >, <, matches, stateDuration()…), évaluée par Jeedom lui-même. Durée 0 = message une fois quand elle devient vraie ; sinon quand elle est vraie depuis N min. Message libre ({valeur} = résultat). Pas de message si elle est déjà vraie au démarrage. Le bouton liste insère la commande à l'endroit du curseur ; Tester dit si elle est vraie maintenant.

## 2.39.1

- Veille « Fin de cycle » avec une commande texte (État machine) : notification au passage à « Terminé », et seulement là (plus sur « Prêt », un cycle annulé ne notifie pas). Une seule notification par passage.

## 2.39.0

- Agent Vision : toute question par la messagerie (« où est le chien ? », « le portail est ouvert ? », « combien de voitures devant ? ») → photos de toutes les caméras en même temps, chaque photo regardée avec la question, puis UNE réponse rédigée, avec la photo des caméras utiles. « Envoie une photo » / « montre les caméras » gardent les photos commentées une par une.
- Nouvel outil regarder_cameras pour les agents Majordome / général (ou avec « lecture de tout Jeedom ») : ils peuvent regarder les caméras via l'agent Vision en plus de lire Jeedom, pour répondre à n'importe quelle question sur la maison (moteur Ollama : Claude n'appelle pas d'outils).
- Tri de la messagerie : le Majordome / l'agent général sont décrits comme « toute question sur la maison ».

## 2.38.4

- « @agent où est le chien ? » : envoyé à l'agent Vision (mots-clés où est, chien, chat, animal, cherche…), qui prend une photo de toutes les caméras en même temps, cherche sur chacune et répond où c'est (avec la photo des caméras qui le voient), ou « Pas vu » avec la liste des caméras regardées.

## 2.38.3

- Messagerie : le tri peut répondre « aucun » quand aucun agent ne s'occupe du sujet (ex. « où est le chien ? ») : le message va à l'agent par défaut, sinon au Majordome / agent général, sinon une réponse liste les agents. Avant, il choisissait un agent hors sujet (Repas).
- Machines hOn avec commandes texte (État machine, Mode machine ou Phase traduits) : marche / fin de cycle lues par le texte (« Prêt », « Terminé » = fini ; « Lavage », « Pause » = en marche ; « Hors ligne » = ni l'un ni l'autre). Le Mode machine en texte n'était jamais compris.
- Apprentissage des démarrages de machines : fonctionne aussi avec des commandes texte (Phase, sinon Mode, sinon État machine).

## 2.38.2

- Vidéo de l'intrusion envoyée aussi pour un DOUTE (pas seulement pour une INTRUSION), pour lever le doute.

## 2.38.1

- Zoom : demandé aussi pour un DOUTE (cadre autour de ce qui fait douter), plus seulement quand une personne est visible.
- Zoom : le cadre donné par l'IA sur la mosaïque des 3 photos est maintenant reporté sur la bonne photo (il était appliqué à la mauvaise échelle, le zoom tombait à côté ou était écarté).
- Zoom : cadre cherché dans toute la réponse de l'IA (il pouvait être coupé de la description) ; Frigate consulté pour tous les objets suivis, pas seulement les personnes.
- Pas de zoom : la raison est écrite dans le journal.
- Photos d'un détecteur : toutes les caméras Frigate sont lues en même temps à chaque tour (au lieu d'une après l'autre) ; durée de la prise de photos dans le log.

## 2.38.0

- Allègement : le démon ne réévalue plus les règles à chaque petite variation (puissance Victron, Modbus…) : il faut un vrai changement (au moins 5 % pour un nombre, tout changement pour un état).
- Réaction au plus toutes les 60 s par agent (30 s minimum) au lieu de 20 s.
- Passage régulier seulement si utile : chaque minute si une règle dépend de l'heure ou d'une durée (et pour les veilles), sinon toutes les 5 min.
- Les commandes écoutées ne sont plus relues chaque minute : rechargées seulement quand un agent est sauvegardé (secours toutes les 30 min).
- Contrôle de santé (pings, ports, tous les équipements) une fois par jour à 3 h au lieu de toutes les 5 min ; toujours possible à la demande. « Ratés de suite » passe à 1 par défaut.
- Les passages n'écrivent plus en base quand rien n'a changé.
- Bilan toutes les heures dans le log (info) : nombre de passages, temps de calcul, évènements reçus et petites variations ignorées.

## 2.37.0

- Veilles : liste libre « Mes veilles » avec **Ajouter une veille** : type, nom, commande, seuil et durée réglables pour chaque ligne (plus de valeur en dur pour le réfrigérateur et le congélateur).
- Fin de cycle : une ligne par machine (lave-linge, sèche-linge…), message séparé pour chacune.
- Nouveaux types : valeur trop haute, valeur trop basse, ouvert / allumé trop longtemps.
- Les anciennes cartes sont reprises automatiquement dans la liste.

## 2.36.2

- Veilles : la fin de cycle lit maintenant le plugin hOn (« Mode machine » ou « État machine ») : message « Lave-linge : cycle terminé (programme) » une fois par cycle.
- Veilles : la carte « gel » est remplacée par « Réfrigérateur trop chaud » (seuil 8 °C, annonce si tu es là).
- Veilles : cartes « Conso anormale » et « Tourne trop longtemps » supprimées.

## 2.36.1 (2026-12-13)
- Veilles : **le moteur est dans le code, tu ne remplis que les commandes**. Une carte fixe par veille (fuite d'eau, absent et alarme pas armée, gel, congélateur, sonde muette, conso anormale, tourne trop longtemps, fin de cycle) : case Activer, commandes, et un seuil seulement pour gel, congélateur et conso. Durées, répétitions, annonces et messages sont fixés dans le plugin (détail sous chaque carte). Bouton Tester par carte.

## 2.36.0 (2026-12-13)
- **Agent Surveillance : veilles de la maison** (pour remplacer des scénarios). Modèles prêts à remplir : **fuite d'eau** (alerte immédiate, annonce sur l'enceinte si tu es là, répétée toutes les 10 min, retour à la normale), **absent et alarme pas armée** (rappel après 15 min, l'alarme n'est jamais armée par l'agent), **gel / trop froid**, **congélateur / trop chaud**, **sonde muette** (plus de nouvelle depuis N min), **consommation anormale**, **tourne trop longtemps**, **fin de cycle** (lave-linge…). Pour chacune : commandes, seuil, durée, « toujours / si tu es absent / la nuit », répétition, annonce, retour à la normale, message personnalisable ({nom}, {valeur}, {duree}, {seuil}), bouton Tester.
- Message seulement : l'agent prévient par sa commande d'envoi, il n'agit sur rien. Le démon temps réel surveille les commandes des veilles (réaction en quelques secondes, passage chaque minute pour les durées).
- Réglages de l'onglet Surveillance : « Tu es là si », « Alarme armée si » (sinon ceux des agents Énergie/Majordome et Vision), enceinte et volume.

## 2.35.2 (2026-12-13)
- **Aucune clé d'API ne part vers Claude** : dernier contrôle juste avant l'envoi, sur tout le texte (instructions et demande). Sont retirés : les clés exactes de ce Jeedom (clé API du core, clés de chaque plugin, Market, jeton Claude), les paramètres d'URL key=, apikey=, api=, token=, sig=…, les clés reconnues par leur préfixe (sk-, sk-ant-, ghp_, AIza…, xox…), les « clé / key / token / mot de passe : valeur », les jetons Bearer/JWT, les identifiants dans les URL et toute longue chaîne aléatoire de 32 caractères ou plus.

## 2.35.1 (2026-12-13)
- Correction : un agent sur Claude (Majordome, Général, Surveillance) répondait « données vides » à « quel est l'état de Jeedom ? ». Le dossier envoyé à Claude contient maintenant la **santé de Jeedom** (équipements hors ligne par famille, serveurs, démons, piles), sans aucune adresse IP, et pour le Majordome **la maison maintenant** (présence, alarme armée, jour de travail, retour bientôt, parti/rentré depuis, températures si réglées).

## 2.35.0 (2026-12-13)
- Agent Surveillance : **analyse du signal radio (LQI) retirée** (seuil LQI retiré de la configuration) et **analyse des erreurs des logs retirée** (case « Inclure les erreurs des logs » retirée, plus d'erreurs de logs dans le bilan santé ni dans l'outil etat_jeedom). Restent : équipements hors ligne par famille, ping IP, serveurs, démons, piles.

## 2.34.0 (2026-12-13)
- **Messagerie : mots-clés larges par type d'agent** (repas, énergie, agenda, surveillance, vision, majordome), en plus du nom, du type et des mots saisis. Avec « @agent … », le message va directement à l'agent dont les mots-clés reviennent le plus (« machine » trouve « machines », une expression comme « lave linge » compte double) ; égalité ou aucun mot : l'IA choisit comme avant. Plus rapide et sans appel à Ollama dans la plupart des cas.
- « @mot » marche avec tous ces mots (@camera, @piscine, @recette…). Descriptions des agents enrichies pour l'IA. La liste des mots compris s'affiche sous « Mots-clés d'appel ».

## 2.33.0 (2026-12-13)
- **Agent Vision sur WhatsApp : photo à la demande.** L'agent Vision peut maintenant répondre sur la messagerie (onglet Messagerie, « Répond sur la messagerie »). « @vision qui est devant la maison ? » ou « @agent fais une analyse d'image » : une photo de chacune de ses caméras (radars et sonnette, sans doublon) prise maintenant, analysée selon la demande et envoyée avec la description.

## 2.32.1 (2026-12-13)
- Bouton Tester : la vidéo est toujours demandée (même sur RAS) pour vérifier les enregistrements Frigate, avec un message « vidéo en préparation, elle arrive dans environ 45 s ». Le log ollamaAgent note l'adresse demandée à Frigate et la taille reçue (« [Vidéo] »).

## 2.32.0 (2026-12-13)
- **Vidéo de l'intrusion** : intrusion avérée sur une caméra Frigate → l'extrait de ses enregistrements de 30 s avant à 30 s après le déclenchement (réglable, 5 à 120 s) est récupéré (`/api/<caméra>/start/…/end/…/clip.mp4`) et envoyé sur WhatsApp, environ 45 s après. Il faut que Frigate enregistre la caméra. Plus de 15 Mo : réduit en 720p si ffmpeg est installé. Le bouton Tester l'envoie aussi sur un doute ou une intrusion. Réglage « Vidéo de l'intrusion » dans la partie Radars.

## 2.31.2 (2026-12-13)
- Agent Vision : page réorganisée en trois parties titrées. **Caméras** (serveur Frigate) ; **Radars : alarme armée** (activer, alarme armée si, radars et caméras, lumières, annonce sur l'enceinte avec volume, messages texte, suivi) ; **Interphone : on sonne** (sonnette et caméras, tu es là si, annonce sur l'enceinte avec volume).

## 2.31.1 (2026-12-13)
- Agent Vision : **volume des annonces** (0 à 100) pour l'annonce d'intrusion et pour l'annonce de la sonnette. Avec Alexa, le volume passe dans le champ Volume de « Faire parler Alexa ». Vide = volume actuel de l'enceinte.

## 2.31.0 (2026-12-13)
- **Sonnette : une seule photo, et selon ta présence.** Tu es là : l'enceinte annonce qui sonne (« On sonne : livreur Amazon avec un colis »). Tu es absent (ou présence inconnue) : photo + description sur WhatsApp. Nouveaux réglages « Sonnette : tu es là si » (vide = présence de l'agent Énergie ou Majordome) et « Sonnette : enceinte » (vide = enceinte de l'annonce d'intrusion). Le bouton Tester fait les deux et dit quelle voie aurait été prise.

## 2.30.0 (2026-12-13)
- **Agent Vision : sonnette → « qui c'est ».** Nouvelle ligne « Sonnette → caméras » : la commande qui signale qu'on sonne (ex. Sonnerie de l'interphone) et ses caméras (bouton Caméra Frigate). Quand on sonne, alarme armée ou non : 3 photos, l'IA dit qui c'est (livreur et société, facteur, visiteur, enfant, démarcheur…, combien, ce qu'ils tiennent), puis la meilleure photo part sur WhatsApp avec la description. Une fois par 30 s au plus, bouton Tester, aucune commande d'intrusion touchée, rien de piloté.

## 2.29.0 (2026-12-13)
- **Zoom sur la personne en cas d'intrusion ou de doute** : une seconde photo « 🔍 Zoom », en qualité maximale. D'abord l'image recadrée de Frigate s'il a vu une personne sur cette caméra depuis le déclenchement (lecture seulement) ; sinon le cadre donné par l'IA, découpé dans la photo pleine résolution avec une marge.
- Les photos sont prises en pleine résolution (réduites seulement pour l'analyse) : la photo envoyée est plus nette.

## 2.28.1 (2026-12-13)
- Agent Vision : **une seule photo envoyée** par caméra, celle où l'on voit le mieux ce qui se passe (choisie par l'IA, sinon celle du milieu). L'analyse se fait toujours sur les 3 photos côte à côte.

## 2.28.0 (2026-12-13)
- **Plusieurs caméras sur un radar : chacune est analysée et a son message** (avant : seule la conclusion la plus grave partait). Les photos de toutes les caméras sont prises au même moment (un tour par seconde, chaque caméra à chaque tour), puis analysées une par une. Test : un message par caméra. Alarme : un message par caméra qui n'est pas RAS ; lumières et annonce dès la première caméra qui voit une intrusion, puis suivi de toutes les caméras.

## 2.27.4 (2026-12-13)
- Correction : jeeWhatsapp refusait la photo (« Chemin de fichier non autorisé ») parce qu'elle était dans le dossier du plugin. La photo est maintenant copiée dans le dossier temporaire de Jeedom (`jeedom::getTmpFolder`, autorisé) avant l'envoi ; les copies de plus d'une heure sont effacées.

## 2.27.3 (2026-12-13)
- Correction : pas de photo dans WhatsApp. jeeWhatsapp envoie les photos par sa commande « Envoyer un média » (titre = chemin du fichier, message = légende), pas par « Envoyer un message ». L'agent la prend tout seul sur le même équipement WhatsApp (intrusion, test, suivi, et réponses avec image).
- Message de l'agent Vision court : 25 mots demandés à l'IA, et 300 caractères au plus envoyés (coupé à la fin d'une phrase), sans mise en forme.

## 2.27.2 (2026-12-13)
- Agent Vision : réponse courte après le verdict, le nombre de personnes visibles et ce que fait chacune en quelques mots (ex. « 2 personnes : une assise sur le canapé à l'ordinateur, une debout près de la fenêtre »). Même chose pendant le suivi.

## 2.27.1 (2026-12-13)
- Agent Vision : description complète dans WhatsApp. Une légende de photo est limitée par WhatsApp : si la description est longue, la photo part avec le début, puis la description complète suit dans un second message. Mise en forme de l'IA (astérisques, titres) retirée.
- L'analyse demande combien de personnes sont visibles et décrit chacune (où, quoi, tenue).

## 2.27.0 (2026-12-13)
- **Bouton « Tester » sur chaque détecteur** de l'agent Vision : photos des caméras, analyse, puis message WhatsApp avec la photo et le verdict (même RAS), tout de suite, alarme armée ou non. Pas de lumières, d'annonce ni de suivi, et les commandes Intrusion / Verdict de l'agent ne bougent pas (aucun scénario déclenché). Teste le détecteur tel qu'il est à l'écran, sans sauvegarder.

## 2.26.0 (2026-12-13)
- **Agent Vision : radar → photos → analyse, sans les détections Frigate.** L'analyse déclenchée par les détections de Frigate est retirée (ainsi que « Objets à analyser »). Frigate ne sert plus qu'à fournir les images.
- **Caméras choisies avec un bouton** « Caméra Frigate » (sélecteur des équipements du plugin Frigate), plus de liste en dur.
- **Serveur Frigate** réglable dans l'agent (ex. `http://192.168.1.20:5000`) ; vide = adresse lue dans la caméra. Le nom de la caméra vient du SNAPSHOT LIVE, sinon de l'identifiant de l'équipement.
- Le suivi après une intrusion prend une photo en direct des caméras du radar à chaque tour et l'analyse (avant : il attendait les détections Frigate).

## 2.25.0 (2026-12-13)
- **Option « Images vers Claude (essais) »** dans la configuration du plugin, décochée par défaut. Cochée, les images des agents dont le Moteur IA est Claude (agent Vision et photos d'intrusion compris) partent vers Claude : pratique pour tester sans carte graphique. Décochée, rien ne change : les images ne quittent jamais la maison. Si Claude ne répond pas, le secours Ollama reste actif.

## 2.24.0 (2026-12-13)
- **Agent Vision : captures Jeedom sur les détecteurs.** Chaque détecteur (radar, zone d'alarme…) peut avoir, en plus ou à la place des caméras Frigate, des **captures Jeedom** : une commande info dont la valeur est l'URL de l'image (ex. « SNAPSHOT LIVE » de Frigate ou l'URL d'une caméra), ou une URL. Bouton « Capture » pour les choisir. Alarme armée, quand le détecteur se déclenche : 3 images à 1 s d'écart, analysées, même suite que l'intrusion. L'image est seulement lue, rien n'est piloté.
- La partie s'appelle « Surveillance intrusion (alarme armée) » ; la ligne des caméras Frigate devient « Détections Frigate analysées » (décocher tout = seuls les détecteurs déclenchent).

## 2.23.2 (2026-12-13)
- Correction : le démon temps réel ralentissait tout Jeedom (pages très longues à s'ouvrir). Sa boucle tournait sans pause dès que des commandes bougeaient (Victron, MQTT, Zigbee…) et écrivait son battement en base à chaque tour. Maintenant : au moins 1 s par tour, battement toutes les 30 s.
- Le démon n'écoute plus les commandes publiées par Majord'IA lui-même : chaque passage les mettait à jour et relançait un passage 20 s plus tard, sans fin.

## 2.23.1 (2026-12-13)
- Correction : avec WhatsApp (jeeWhatsapp) comme commande « Envoyer la réponse », les réponses et le conseil du jour n'arrivaient pas : le nom de l'agent partait dans le titre, que jeeWhatsapp lit comme un numéro. Maintenant titre vide (groupe canal) et « [Agent] » en tête du message.

## 2.23.0 (2026-12-13)
- **Conseil du jour pragmatique, un seul message**, calculé par l'agent et envoyé tel quel (plus d'IA pour ça) :
  - soleil en trop aujourd'hui : « ☀️ Soleil en trop aujourd'hui de 12h à 15h : c'est le moment pour les machines, le chauffe-eau à 60 °C et les gros appareils. »
  - sinon : « ☁️ Journée sans soleil : décale ce qui peut attendre à mardi entre 12h et 15h, si tu peux. » (ou « pas de surplus prévu d'ici N jours »).
- Retirés : l'astuce chauffage aux heures douces, la ligne « chauffe-eau reste à 50 °C », les réglages cycle de machine et volume du chauffe-eau.
- La réévaluation sur évènement (voiture branchée, machine prête…) passe toujours par l'IA.

## 2.22.1 (2026-12-13)
- Conseil IA : plus aucun prix ni euro (réglage « Prix du kWh » retiré). Les conseils donnent le moment et les kWh en jeu ; sans surplus, simplement « pas de surplus solaire prévu d'ici N jours », sans « lance-les quand tu veux ».

## 2.22.0 (2026-12-13)
- **Vrais conseils, calculés par l'agent.** Avec un tarif Base, seul le vrai surplus (batterie pleine) fait gagner. L'agent fait le bilan jour par jour (simulation heure par heure pour aujourd'hui et demain, puis prévisions Solcast jusqu'à J+9 avec la batterie et ta consommation habituelle) et calcule :
  - **Machines** : le prochain jour et l'heure où le soleil paie un cycle, avec le gain en euros ; sinon « pas de surplus d'ici N jours, le moment ne change rien ».
  - **Chauffe-eau** : monter à la consigne haute seulement sur un vrai surplus (kWh stockés et euros), sinon rester à la consigne normale.
  - **Chauffage** : +1 °C pendant le surplus (la maison stocke le soleil) ; sans soleil, chauffer aux heures les plus douces de la semaine, où la PAC rend mieux.
- L'IA ne fait plus que reformuler ces conseils (3 lignes, jour, heure et gain), sans rien ajouter.
- Nouveaux réglages dans « Conseil de l'IA » : énergie d'un cycle de machine (1 kWh), volume du chauffe-eau (200 L).

## 2.21.2 (2026-12-13)
- **Conseil IA : plus de chiffre pour la nuit.** L'achat réseau et la batterie de la nuit ne sont plus envoyés à l'IA comme des certitudes (le chauffage peut tout changer) ; elle ne les annonce plus.
- Plus de phrase vague (« évite les usages inutiles », « lance quand tu veux, le coût est le même »). Sans surplus aujourd'hui : une seule ligne, le créneau de surplus de demain, sinon « Rien à faire aujourd'hui. »

## 2.21.1 (2026-12-13)
- **Conseil IA : production solaire ≠ surplus.** L'agent calcule lui-même ce que la prévision veut dire et le met en tête du dossier : vrai surplus seulement quand la batterie est pleine (heures données), sinon « pas de surplus aujourd'hui », car une machine lancée au soleil vide la batterie et se paie au réseau la nuit. Il donne alors le créneau de surplus de demain. L'IA ne conseille plus de lancer une machine « pour profiter du soleil » quand la batterie ne se remplira pas.

## 2.21.0 (2026-12-12)
- **Conseil IA court** : 3 lignes au plus, une action par ligne avec l'heure, rien sur ce qui ne change pas, pas de numéro de règle ni de détail technique. « Rien à faire aujourd'hui. » quand il n'y a rien.
- **Réévaluation en direct** : l'IA renvoie un message de 1 ou 2 phrases dès qu'il se passe quelque chose : voiture branchée, machine hOn prête, retour à la maison, gros appareil qui démarre (hausse de consommation réglable, 1500 W par défaut), ou une commande de « Relancer aussi quand change ». Le démon le voit en quelques secondes ; 10 min au moins entre deux messages, une fois par heure au plus pour un gros appareil. Désactivable.

## 2.20.2 (2026-12-12)
- **« Demander un conseil maintenant »** : la réponse de l'IA s'affiche sous le bouton (avec le temps d'attente), au lieu de partir seulement vers la commande d'envoi. Si aucune commande « Envoyer la réponse » n'est réglée, c'est indiqué.

## 2.20.1 (2026-12-12)
- **Agent Énergie : toute la prévision Solcast pour l'IA.** Le dossier du conseil a une partie « Prévision solaire » : la journée heure par heure, le total avec sa fourchette (plus nuageux / dégagé), ce qui est déjà produit et l'écart avec la prévision, l'indice de fiabilité, l'heure suivante, les meilleures heures restantes, demain avec sa fourchette et les jours suivants (J+2 à J+9 quand Solcast les donne).
- Nouvelles variables pour les règles : `prod_jour`, `prod_jour_min`, `prod_jour_max`, `prod_faite`, `prod_suivante`, `prod_demain_min`, `prod_demain_max`, `prod_apres_demain`.
- Sans Solcast choisi, l'équipement « global » (prévision sur plusieurs jours) est pris tout seul.

## 2.20.0 (2026-12-12)
- **Agent Vision : détecteurs associés à des caméras.** Dans « Surveillance intrusion », chaque détecteur (zone d'alarme, contact, mouvement…) peut être relié à une ou plusieurs caméras Frigate. Alarme armée (totale ou partielle), quand il se déclenche : 3 photos à 1 s d'écart par caméra, côte à côte dans une seule image, analysées ensemble en local, puis même suite que l'intrusion (RAS : journal ; doute : photo ; intrusion : photo, lumières, Alexa, suivi jusqu'au désarmement). Écoute en direct par Jeedom, une fois par minute au plus par détecteur.

## 2.19.2 (2026-12-12)
- Carte **Chauffe-eau** sans va-et-vient : 60 °C quand la batterie est pleine et le surplus suffisant depuis 10 min ; retour à 50 °C seulement quand on achète plus de 200 W ou que la batterie passe sous 90 % (le chauffe-eau consomme lui-même le surplus en chauffant).

## 2.19.1 (2026-12-12)
- **Page de l'agent selon son type** : le premier onglet ne montre que ce qui sert (Énergie : essentiel, ce que l'IA suit, conseil ; Majordome : appareils, règles en phrases, événements ; Vision : image et intrusion ; Repas et Agenda : boutons prêts), puis la commande d'envoi. Modèle Ollama avec le moteur ; les réglages IA techniques sont repliés (« Réglages IA avancés »).
- Onglets cachés quand ils ne servent pas : Mémoire (Général, Majordome, Repas, Agenda), Messagerie & programmation (pas pour Vision), Plugins & outils (Général, Majordome, Agenda), Surveillance (Général, Majordome, Surveillance), Infos & Actions exposées (Général, Majordome).

## 2.19.0 (2026-12-12)
- **Agent Énergie : conseil IA** (le pilotage passe en option) :
  - **Ce que l'IA doit suivre** : une liste de commandes ; l'agent résume leur historique sur 14 jours (moyenne par heure en semaine et le week-end, hier heure par heure, 7 derniers jours) et repère les habitudes ;
  - **Conseil de l'IA** chaque matin à l'heure choisie (et « Conseil du jour », un message à l'agent ou le bouton) : avec la prévision calculée, l'IA propose les décisions de la journée ; l'agent ne pilote rien ;
  - **Voir ce que l'agent envoie à l'IA** : le dossier complet, lisible ;
  - le pilotage (appareils, règles, mode) reste disponible en cochant « Piloter les appareils ».

## 2.18.0 (2026-12-12)
- **Agent Énergie et Majordome en version simple** :
  - **Mes appareils** : des cartes avec quelques réglages (chauffage marche/arrêt, chauffe-eau, voiture, machines hOn, piscine, message de la nuit ; pour le Majordome : lumières au départ, à l'armement de l'alarme, lumière au retour). L'agent écrit lui-même les règles ;
  - **Ce que fait l'agent** : chaque règle en phrase, rangée par appareil, avec « Que ferais-tu maintenant ? » et ce qui manque ;
  - **Mode Observe** par défaut : rien n'est piloté, le journal dit ce qu'il aurait fait (seulement quand ça change). Puis **Pilote** ;
  - les règles libres, l'apprentissage, les habitudes et le temps réel passent dans « Réglages avancés » ;
  - « Trouver mes commandes » remplit aussi les cartes (relais « Arrêt PAC » compris : marche = state off).

## 2.17.1 (2026-12-12)
- Le démon fait tous les passages des règles : à chaque changement important, et chaque minute pour les règles qui dépendent de l'heure (« entre 18h et 18h10 », préchauffage, « depuis N min »), les machines et l'apprentissage de la nuit. Le passage des 5 minutes du cron ne sert plus que si le démon est arrêté (ou ne répond plus depuis 2 minutes).

## 2.17.0 (2026-12-12)
- **Démon temps réel** : il écoute les changements de Jeedom et réévalue les règles des agents Énergie et Majordome dès qu'une info importante bouge (batterie, réseau, présence, alarme, borne, température, état de la PAC, commandes des conditions, machines hOn), au plus toutes les 20 s (réglable : « Temps réel » dans les réglages avancés). Le passage des 5 minutes reste en secours ; un seul passage à la fois par agent. Démarré et surveillé par Jeedom (page du plugin, gestion automatique).

## 2.16.1 (2026-12-12)
- Boutons **Importer / Exporter** le réglage d'un agent (champs + règles en JSON) : pour une sauvegarde, ou coller un réglage tout prêt.
- « #commande# = On » : un mot seul est lu comme un choix, sans avertissement.

## 2.16.0 (2026-12-12)
- **Réglage en 4 étapes** (agents Énergie et Majordome) : 1. l'essentiel (6 champs), 2. ce que j'ai (chauffage, voiture, machines, alarme, lumières : n'affiche que ce qui sert), 3. les règles, 4. activer ; le reste dans « Réglages avancés ».
- **Trouver mes commandes** : remplit les champs vides (Solcast, Victron, OwnTracks, borne OCPP, température, alarme…), à vérifier avant de sauvegarder.
- **Règles types** d'un clic, remplies avec tes commandes : chauffage marche/arrêt (sens du relais compris), chauffage par consigne, chauffe-eau, piscine, voiture (borne + MultiPlus-II), machines hOn, achat la nuit, départ / alarme. Ajoutées désactivées, à tester puis cocher.
- Un nouvel agent ne reçoit plus d'exemples : seulement ce que tu as déjà réglé.

## 2.15.0 (2026-12-12)
- **Appareils marche / arrêt tenus** : une commande On/Off liée à un état est renvoyée tant que l'appareil n'est pas dans l'état voulu (ex. relais Zigbee « Arrêt PAC », logique inversée comprise) ; On et Off d'un même appareil = une seule règle maître.
- **Un appareil, un seul agent maître** : une règle sur un appareil déjà piloté par un autre agent est refusée (pas de contradiction).
- **Majordome avec règles et habitudes** : départs, retours, alarme (lue seulement), action `eteindre_lumieres`, exemples posés.
- **Apprentissage de la maison sans compteur historisé** : « Chauffage en marche si » + puissance de chauffe saisie.

## 2.14.0 (2026-12-12)
- **Tout en règles : tu es maître des règles.** Plus aucune décision cachée dans le code :
  - la **voiture** (soir pleine charge + batterie au repos, journée sur le surplus, pause, batterie remise en marche), les **machines hOn** (créneau solaire, question en hiver, report) et le **confort garanti** sont des règles pré-remplies, lisibles, testables, modifiables ;
  - nouvelles actions : `#commande# au moins / au plus valeur` (limite qui vaut pour toutes les règles), `lancer_machine`, `demander_machine`, `machine_demain`, texte libre pour une commande à choix (*Charger only*) ;
  - nouvelles variables : `courant_surplus`, `machine_prete`, `machine_creneau`, `machine_meilleur`, `machine_limite`, `machine_achat`… ;
  - « pause » par règle (anti-va-et-vient réglable, 0 pour suivre le soleil) ;
  - seuils de l'apprentissage des habitudes et « soleil suffisant » des machines réglables ;
  - le code ne garde que les calculs et deux verrous : sûreté et anti-va-et-vient. Les anciens réglages sont repris en règles.

## 2.13.1 (2026-12-12)
- **Confort garanti** : les consignes de chauffage choisies ne descendent jamais sous un minimum (19 °C) quand tu es là ou rentres bientôt, même sans soleil ni batterie : on chauffe quand même. Le solaire ne fait qu'ajouter (préchauffage). Batterie : 15 kWh par défaut.

## 2.13.0 (2026-12-12)
- **L'agent Énergie apprend la maison** : °C perdus par heure selon l'extérieur, kWh pour gagner 1 °C, puissance du chauffage (14 jours d'historique, chaque nuit), corrigeables à la main ; température prévue à ton retour et **heure de préchauffage** (variables des règles et commandes info).
- **Il apprend tes habitudes** : gestes répétés à la même heure, en partant, en rentrant (variables `depuis_depart`, `depuis_retour`), heures des machines hOn. Proposés en règles dans l'agent (Ajouter / Ignorer), jamais appliqués seuls.

## 2.12.1 (2026-12-12)
- Batterie sur Off / remise en marche : accepte « commande = valeur » pour une commande à choix, ex. MultiPlus-II *Choisir Mode = Charger only* puis *Choisir Mode = On* (le mode Off du MultiPlus-II coupe la sortie AC).

## 2.12.0 (2026-12-11)
- **Pilotage énergie modifiable par toi** :
  - les calculs deviennent des **commandes info** de l'agent Énergie (surplus, batterie pleine vers, point bas cette nuit, achat prévu, jour de travail, présent, dernière décision…), mises à jour toutes les 5 min même sans pilotage, pour tes scénarios ;
  - le chauffage et le surplus ne sont plus codés en dur : **règles « SI … ALORS … SINON … »** dans l'agent (ajouter, modifier, désactiver, dupliquer, monter/descendre, tester), avec variables, commandes Jeedom, calculs, « depuis N min », messages ; celle du dessus gagne ; les anciens réglages sont repris en règles ;
  - **l'IA écrit une règle** à partir d'une phrase (bouton « Écrire avec l'IA », ou par message à l'agent avec validation oui / non) ;
  - la voiture et les machines restent des briques réglables ; sûreté, anti-va-et-vient et journal restent dans le code.

## 2.11.1 (2026-12-11)
- Voiture en journée : la maison et la batterie d'abord, la voiture ne prend que le reste. Le courant de la borne est réglé sur le surplus à chaque passage (ce qui part au réseau + ce que la voiture prend déjà), mis au minimum puis en pause si le soleil ne suffit plus. La batterie reste en marche. Le soir, quand la maison consomme peu : charge au courant maximal et batterie sur Off. Une charge lancée à la main en journée est elle aussi réglée sur le surplus.

## 2.11.0 (2026-12-11)
- **Pilotage énergie** (agent Énergie), sans enerSol : prévision calculée en code (Solcast heure par heure + batterie + consommation habituelle des 14 derniers jours) : batterie pleine à quelle heure, point bas cette nuit, achat et surplus, heures de soleil. Ordre : batterie > chauffage > surplus. Toutes les 5 min :
  - **Chauffage** : préchauffage sur le surplus, consigne d'absence, remontée avant ton retour les jours de travail ;
  - **Voiture (OCPP)** : charge au soleil en journée, sinon le soir quand la maison consomme peu ; **batterie sur Off** (MultiPlus-II) pendant la charge, remise en marche ensuite ;
  - **Consignes sur surplus** (chauffe-eau…) et **charges marche/arrêt** (piscine, sèche-serviettes…), une à la fois, coupées si on achète au réseau ;
  - **Machines hOn** préparées : meilleur créneau avant l'heure limite (jour de travail ou de repos via Réveils / zones OwnTracks) ; **en hiver sans soleil, il demande** : oui (lancer), non (demain) ou une heure ; consommation apprise par programme avec un compteur.
- Rapports seulement à la demande : l'agent Énergie (et le Majordome si « énergie » est coché) lit la prévision calculée. Le briefing du majordome ne parle plus d'énergie.
- Anti-va-et-vient (10 min par commande), verrou de sûreté, journal des décisions.

## 2.10.0 (2026-12-11)
- **Surveillance intrusion** (agent Vision) : quand l'alarme est armée (commandes au choix, ex. Risco P1/P2 Armé, total ou partiel), chaque détection Frigate (personne, voiture… au choix) est analysée sur l'image **encadrée par Frigate**.
  - Fausse alerte : rien n'est envoyé, noté dans le journal.
  - Doute : photo + verdict sur WhatsApp.
  - Intrusion : photo + verdict, lumières choisies, annonce Alexa, puis **suivi** toutes les 15 s des caméras qui voient quelqu'un, jusqu'au désarmement (10 min au plus).
  - Toutes les caméras Frigate sont trouvées seules (une nouvelle caméra est surveillée d'office, décochable). L'alarme n'est jamais touchée ; les lumières passent le verrou de sûreté.
- Remplace le scénario « Notif détection Frigate (toutes caméras) ».

## 2.9.0 (2026-12-11)
- **Événements** (Majordome et Général) : l'agent se réveille quand une commande change (ex. alarme armée, présence OwnTracks), avec une condition (=1, >20, =Absent…) et une consigne. Temps de repos réglable entre deux réveils.
- **Autonomie** pour ce que personne n'a demandé (événements, demandes programmées) : Proposer (il demande avant d'agir), Agir et prévenir, ou Observer. Quand tu lui écris toi-même, il agit directement.
- **Questions par la messagerie** : « Je propose : … » ; tu réponds oui, non ou une heure (« 18h ») sans mot d'appel. Les actions sont revérifiées (liste cochée, sûreté) au moment de les faire. Question valable 2 h par défaut.
- **Limites** en code : nombre d'actions par heure, jamais la même action deux fois en 15 min.
- **Journal** des décisions : log `ollamaAgent_journal` (événements, propositions, réponses, actions faites ou refusées).

## 2.8.0 (2026-12-11)
- Code découpé en briques (`core/class/agent/`, une par domaine), sans changement de fonctionnement, et banc de test hors Jeedom (`tests/run.sh`).
- Nouveau type d'agent **Majordome (chef d'orchestre)** : lit tout ce qu'on coche (comme Général), pilote les actions cochées, agent par défaut de la messagerie. À la création, rythme de base programmé (briefing du matin en semaine et le week-end, courses le vendredi midi, bilan du soir), modifiable.
- **Sûreté de la maison** : aucun agent ne peut agir sur l'alarme, les caméras, l'interphone, les modes, serrures, portail, garage, sirènes, VPN/SSH (contrôlé dans le code, même si la commande est cochée). Liste perso en plus dans la configuration.
- **Claude peut agir** : il demande ses actions dans un bloc, l'agent les vérifie (actions cochées, sûreté) et les exécute : commandes cochées, ajout dans l'agenda (couverts, maison vide, repas dehors), notes.
- **Fiabilité** : une demande bloquée est abandonnée avec un message d'erreur (jamais de silence) ; contrôle toutes les heures de Claude (installé, jeton, jeton bientôt expiré, erreurs à répétition) et d'Ollama (joignable) ; alerte par message Jeedom et par l'envoi du majordome, une fois par jour.

## 2.7.0 (2026-12-11)
- Commandes adaptées au type d'agent : boutons prêts à l'emploi (Repas : Menu du jour, Liste de courses, Idée pour ce soir ; Énergie : Conseil du jour, Bilan d'hier ; Agenda : Ma semaine), question modifiable dans l'agent. Vision : plus de Moteur utilisé, Nouvelle conversation ni Mémoire ; Surveillance : plus de Moteur utilisé.
- Demande : l'image peut venir de l'option « files » (comme pour WhatsApp, utilisé par le scénario Sonnette) ; un titre qui n'est pas une image (ex. « Sonnette ») est ignoré au lieu de faire échouer l'analyse.
- Agent repas : le régime et le plan diététique sont lus à chaque demande dans le plugin repas (jamais recopiés) : dans les infos données à Claude et avec le nouvel outil `repas_regime` pour Ollama. Les demandes du plugin repas lui-même ne les reçoivent pas en double.
- Le plugin s'appelle désormais **Majord'IA** (seul le nom affiché change : l'identifiant reste ollamaAgent, rien à refaire).
- Nouveau moteur **Claude** à côté d'Ollama, avec l'abonnement Claude Pro/Max (Claude Code en mode `claude -p`, jeton `claude setup-token`), au choix par agent : Ollama, Claude ou Auto (Claude sauf mot sensible).
- Claude ne fait que répondre : aucun outil, il ne lit rien et n'agit sur rien. L'agent lui donne les infos (commandes cochées, plugins autorisés, repas, agenda 14 jours, notes, mémoire).
- Images, Vision et Surveillance toujours sur Ollama (local).
- Configuration, partie Ollama : boutons « Arrêter les demandes en cours » (coupe toutes les demandes Ollama et Claude, y compris celles du plugin repas, sans secours, puis décharge les modèles) et « Décharger les modèles » (libère la carte graphique).
- Appels des autres plugins (`askDirect`, ex. plugin repas) : avec l'option `agent` (ID de l'agent), le Moteur IA de cet agent est respecté (Claude, Auto ou Ollama, avec secours).
- Secours : si Claude ne répond pas, la demande repart sur Ollama ; la vision en cours finit, est déchargée le temps du secours, puis rechargée.
- Dépendances : installation de Claude Code dans le dossier du plugin (en www-data, l'installateur refuse root) (seulement utile si un agent utilise Claude). Configuration : bouton « Connecter mon abonnement Claude » (lien de connexion, on colle le code, le jeton s'enregistre tout seul), modèle, mots sensibles, bouton « Tester Claude ». Nouvelle commande info « Moteur utilisé ».

## 2.6.0 (2026-11-28)
- `lire_historique` donne de vraies statistiques : minimum et maximum avec leur heure, moyenne pondérée dans le temps, dernière valeur, tendance par heure, énergie en kWh pour une puissance en W, écart pour un compteur (kWh, m³).
- Périodes au choix : `heures`, ou `du` / `au` (« hier », « début du mois », « il y a 3 jours », « 28/11 08:00 »…). Regroupement par heure, jour, semaine ou mois (moyenne, somme, min, max, ou écart d'index = consommation du jour).
- Nouvel outil `duree_etat` : depuis quand une commande a sa valeur (porte ouverte, chauffage en marche…), ou la dernière période où elle a eu une valeur donnée.
- Nouvel outil `resume_pieces` (agent Général ou lecture totale) : les résumés Jeedom de chaque pièce (température, lumières, ouvertures…).
- Lecture groupée : `lire_commande`, `lire_historique` et `duree_etat` acceptent plusieurs ID en un seul appel (moins d'allers-retours avec le modèle, donc plus rapide sur CPU).
- Contrôles : une commande d'un équipement ou d'un plugin désactivé est signalée (valeur peut-être périmée) et ses actions sont refusées. Les listes (select) n'acceptent que les valeurs prévues, par valeur ou par libellé. Les curseurs (slider) respectent le min et le max de la commande.
- Sécurité : les mots de passe, tokens, clés d'API, identifiants dans les URL et jetons Bearer/JWT sont masqués (***) dans tout ce qui part vers le modèle et dans les logs. La valeur d'une commande nommée « token », « password », « apikey »… n'est jamais envoyée.
- Idées reprises du plugin mcpIA de TiTidom, réécrites avec les fonctions du Core.

## 2.5.1 (2026-11-23)
- WhatsApp : les agents ne répondent plus à tous les messages du groupe, seulement quand on les appelle : « @agent … » en début de message (l'IA choisit le bon agent), ou « @repas … », « @energy … » pour un agent précis. Mot d'appel modifiable, /agents et /oublie toujours actifs.
- Option « Suite sans mot d'appel » (minutes) pour enchaîner (« et samedi aussi ») ; option « À tous les messages » pour revenir à l'ancien fonctionnement.

## 2.5.0 (2026-11-23)
- Ouverture des agents beaucoup plus rapide : la page ne fabrique plus une ligne (ni ne lit la valeur) pour chaque commande de Jeedom. L'onglet « Infos & Actions exposées » charge à la demande les commandes cochées, puis celles d'un plugin au premier clic sur son bouton.
- La sélection est enregistrée dans deux champs (liste d'ID) au lieu de milliers de cases. Les anciennes sélections sont reprises automatiquement à l'ouverture de l'agent (sauvegarder pour les convertir).
- Recherche et filtre remis à zéro en passant d'un agent à l'autre.

## 2.4.1 (2026-11-23)
- Conformité avec la doc développeurs du Core 4.4 : `"require": "4.4"` dans info.json ; JavaScript basé uniquement sur les fonctions du Core (jeeValue, setJeeValues, triggerEvent, empty, domUtils.ajax, domUtils(…) pour le chargement, jeeDialog.toast pour les messages) ; addCmdToTable écrit selon le modèle de la doc (createElement + setJeeValues + appendChild). Solutions de repli supprimées.

## 2.4.0 (2026-11-23)
- Interface entièrement réécrite en JavaScript pur, sans jQuery (page des agents et configuration du plugin) : compatible avec les versions de Jeedom qui ne fournissent plus jQuery. Utilise jeeValue / setJeeValues / jeeDialog et domUtils.ajax de Jeedom quand ils existent, avec repli (fetch + jeton Jeedom).
- Les écouteurs ne sont posés qu'une fois, même quand Jeedom recharge la page du plugin (pas d'actions en double).

## 2.3.9 (2026-11-23)
- Onglet « Infos & Actions exposées » réorganisé : 1) on choisit un ou plusieurs plugins (boutons, avec le nombre de commandes cochées), seules leurs commandes s'affichent ; 2) on coche l'utile, avec recherche pour affiner et boutons « Cocher / Décocher les infos affichées ». Sans plugin choisi : seules les commandes déjà cochées sont affichées. Le choix des plugins est retenu pour chaque agent.

## 2.3.8 (2026-11-23)
- Correction importante : les valeurs JSON de la configuration (état précédent de la surveillance, compteur de contrôles réseau ratés, dernier agent par expéditeur) étaient relues de travers, car Jeedom les décode déjà. Conséquences corrigées : « Premier contrôle » à chaque passage, « Nouveaux hors ligne » jamais rempli, équipements IP jamais déclarés hors ligne, suite de conversation WhatsApp mal suivie.

## 2.3.7 (2026-11-23)
- Onglet « Infos & Actions exposées » : recherche à plusieurs mots (« victron batterie »), sans accents et avec les équivalents français / anglais, colonne Plugin, compteur des commandes cochées, liste plus haute.

## 2.3.6 (2026-11-23)
- Le champ « Commentaire » des équipements Jeedom est envoyé à l'agent avec leurs commandes (lire_plugin, infos exposées, recherche, lire_commande), une seule fois par équipement : un bon endroit pour expliquer une valeur (unité, signe, capacité…).

## 2.3.5 (2026-11-23)
- Filtre de `lire_plugin` : équivalents français / anglais (batterie = battery, soc, charge ; solaire = pv, solar ; consommation = consumption, load ; réseau = grid…), sans tenir compte des accents. Si rien ne correspond, l'agent reçoit la liste des noms de commandes pour réessayer, au lieu d'un résultat vide.

## 2.3.4 (2026-11-23)
- Réponse d'Ollama reçue au fil de l'eau : le délai (timeout) ne coupe plus que si Ollama ne produit plus rien pendant ce temps ; une réponse longue mais qui avance n'est plus perdue (plafond : 4 × le délai).
- `lire_plugin` compact : commandes visibles et non vides, groupées par équipement, 60 commandes / 6 000 caractères au plus, et paramètre `filtre` (ex. batterie) pour ne lire que l'utile. Évite de déborder le contexte du modèle (cause des 300 s sans réponse).
- Log : temps de réponse, taille du contexte en tokens, et avertissement si le contexte dépasse num_ctx.
- WhatsApp : en cas d'erreur, message lisible (« Désolé, je n'ai pas pu répondre… ») au lieu de l'erreur technique.

## 2.3.3 (2026-11-23)
- Ping plus patient : un essai rapide, puis pour ceux qui n'ont pas répondu, 3 essais avec 3 s de délai (réglables). Test de port : 2 essais, 5 s de délai (réglable).
- Un équipement IP ou un serveur n'est déclaré hors ligne qu'après 2 contrôles ratés de suite (réglable) ; avant, il apparaît « en vérification » dans le bilan.
- La surveillance et le préchargement des modèles tournent en arrière-plan : ils ne retardent plus les tâches des autres plugins, et deux contrôles ne se chevauchent jamais.

## 2.3.2 (2026-11-23)
- Correction : avec « Décharger juste après la réponse », le modèle était déchargé à chaque appel d'outil puis rechargé (demandes très lentes). Il reste chargé pendant toute la demande et n'est déchargé qu'à la fin.
- Surveillance : le tout premier contrôle sert de point de départ (plus d'alerte « Nouveaux hors ligne » pour ce qui était déjà en panne).
- Surveillance : équipements sur pile (contacts de fenêtre…) sans délai d'alerte Jeedom : délai de 25 h par défaut (réglable).
- Surveillance : la clé ou le contrôleur Zigbee / Z-Wave (Z-Stick, coordinateur) n'est plus compté comme équipement.

## 2.3.1 (2026-11-23)
- Correction : la page de configuration du plugin s'affichait vide (classe de la messagerie non chargée : « Class ollamaAgentMessaging not found »).
- Correction : même défaut dans le worker lors du tri d'un message reçu (les réponses WhatsApp ne partaient pas) et dans le script d'installation.

## 2.3.0 (2026-11-23)
- Intégration directe de jeeWhatsapp : il suffit de choisir l'équipement. Écoute sur « Reçu le » (mis à jour après le message et l'expéditeur : bon expéditeur, et deux messages identiques déclenchent bien). Réponse dans le groupe canal (titre vide) ou en privé.
- Laissés à jeeWhatsapp : messages commençant par son mot-clé d'interactions, réponses aux questions « Demander » des scénarios, messages des groupes additionnels, médias sans texte.
- Expéditeurs autorisés : numéro, identifiant LID ou profil jeeWhatsapp (user_mapping) ; l'expéditeur refusé est écrit dans le log.
- Avertissement si les interactions jeeWhatsapp sont actives sans mot-clé (double réponse).
- Correction : le titre par défaut de la réponse était « #agent# », pris pour un numéro par jeeWhatsapp. Il est maintenant vide.
- Correction : un numéro écrit avec des espaces dans « Expéditeurs autorisés » n'était pas reconnu.

## 2.2.0 (2026-11-23)
- Messagerie (jeeWhatsapp, Telegram…) : un message reçu est envoyé au bon agent puis la réponse est renvoyée à l'expéditeur. Tri par mot d'appel (@repas, « agenda: ») ou par l'IA (petite demande sans outils, avec la suite de conversation prise en compte). Expéditeurs autorisés obligatoires, commandes /agents et /oublie, accusé de réception en option. Vision jamais utilisée par la messagerie.

## 2.1.0 (2026-11-23)
- Sorties structurées : champs déclarés « nom;type;description » (binaire, nombre, texte, liste(a|b|c)), une commande info par champ + « Sorties (JSON) ». Après la réponse, une 2e demande courte sans outils (format JSON imposé, température 0) remplit les champs ; valeurs vides ou hors liste ignorées. Champs mis à jour avant Réponse.

## 2.0.0 (2026-11-23)
- **Correction importante :** la v1.9 avait perdu la fonction de lancement des demandes : la commande Demande plantait. Rétablie, et un contrôle automatique vérifie maintenant que chaque fonction appelée existe.
- Type d'agent **Vision** : commandes Verdict (INTRUSION / RAS / DOUTE / ERREUR), Intrusion, Fausse alarme (1 seulement si RAS), Description, action Analyser. Image depuis une URL (Frigate…), un fichier ou une commande info ; réduite à 640 px avant l'analyse. Mémoire coupée, prioritaire et modèle toujours chargé d'office.
- **Envoi de la réponse** : commande message au choix (Telegram, Pushover, Alexa…), avec l'image pour la vision ; RAS non envoyés par défaut.
- **Demandes programmées** : lignes « heure;jours;demande » (ex. 07:00;1-5;briefing du matin).
- Commande **Durée dernière réponse** (s) pour chaque agent.
- Réponse en « toujours répéter » : deux réponses identiques déclenchent quand même les scénarios.

## 1.9.0 (2026-11-23)
- Option « Agent prioritaire » (ex. vision) : quand il démarre, les demandes en cours des autres agents qui utilisent la carte graphique sont coupées (Ollama arrête la génération), il passe tout de suite, puis les agents interrompus relancent leur demande automatiquement. Statuts « En pause (agent prioritaire) » / « En attente (agent prioritaire) ».
- Les agents « Calcul sur le processeur » ne sont jamais interrompus.

## 1.8.0 (2026-11-23)
- Réglage « Garder le modèle en mémoire » par agent : défaut Ollama, toujours chargé (keep_alive -1) ou déchargé juste après la réponse (keep_alive 0).
- Les modèles « toujours chargés » (ex. vision) sont rechargés automatiquement après chaque demande d'un autre agent et toutes les 5 minutes s'ils ne sont plus en mémoire.
- Option « Calcul sur le processeur » (num_gpu 0) : l'agent n'utilise pas la carte graphique.

## 1.7.2 (2026-11-22)
- Correction : erreur MySQL « Unknown column 'pingOk' » à la sauvegarde d'un agent (propriétés statiques de la classe vues par Jeedom comme des colonnes de eqLogic).

## 1.7.1 (2026-11-22)
- La conversation n'est plus dans le cache : elle est enregistrée dans la table `ollamaAgent_message` de la base Jeedom (survit aux redémarrages, incluse dans les sauvegardes). 200 derniers échanges gardés par agent ; supprimés avec l'agent. Reprise automatique de la conversation v1.7 à la mise à jour.
- Liste « hors ligne au contrôle précédent » de la surveillance enregistrée dans la configuration : plus de fausses alertes « Nouveaux hors ligne » après un redémarrage.

## 1.7.0 (2026-11-22)
- Mémoire de conversation par agent : les derniers échanges (5 par défaut) sont renvoyés à Ollama, avec ce que l'agent a fait (ajout agenda, actions). Oubliée après 30 min sans échange (réglable, 0 = jamais).
- Notes permanentes par agent : l'agent retient ce que tu lui dis (« retiens que… ») avec les outils `retenir` et `oublier_note` ; tu les lis et les corriges dans l'onglet Mémoire. Envoyées à chaque demande, 40 au plus.
- Commande « Nouvelle conversation », `/oublie` dans Demande, info « Mémoire - échanges ».
- Une seule demande à la fois par agent : une demande envoyée pendant qu'une autre tourne attend, puis voit l'échange précédent.
- Bilan santé : seule la consigne est gardée en mémoire (pas l'état complet).

## 1.6.0 (2026-11-22)
- Type d'agent : Général, Repas, Énergie, Agenda, Surveillance. Un agent spécialisé n'a que les outils de son type, quelles que soient les autres cases ; la page n'affiche que ses réglages. Icône et étiquette du type sur la carte de l'agent.
- Les agents existants passent en « Général » : rien ne change pour eux.

## 1.5.0 (2026-11-22)
- Outils dédiés au plugin repas (lecture seule, case « Outils repas » dans Plugins & outils) : `repas_jour`, `repas_semaine`, `repas_courses`, `repas_frigo`, `repas_recettes`, `repas_recette`, `repas_gouts`. Ils lisent directement le plugin repas (mêmes calculs que le panneau : couverts avec l'agenda, gamelles, calories, alertes du plan).
- Modèle sans outils : le résumé des repas d'aujourd'hui et de demain est ajouté au contexte.

## 1.4.0 (2026-11-22)
- Outils de lecture : `lire_plugin` (plugins cochés : repas, enerSol, solcast…), `lire_commande`, `lire_historique`, `chercher_commandes` (lecture totale).
- Agenda : `lire_agenda` et `ajouter_agenda` (un message → plusieurs lignes dans l'agenda via la commande « Ajouter »).
- Surveillance de Jeedom : Zigbee, Z-Wave, Bluetooth, IP (ping), serveurs (ping/TCP), démons, dépendances, piles, LQI, erreurs des logs ; commandes Santé + action « Bilan santé ».
- Date du jour et semaine paire/impaire envoyées au modèle.
- Relance automatique sans outils si le modèle ne les gère pas.
- « Inclure les logs » lit maintenant les erreurs de tous les logs sur 24 h (au lieu de http.error).
- Sous-type `select` géré pour les actions exposées ; limite d'appels d'outils réglable.
