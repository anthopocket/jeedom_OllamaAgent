# Majord'IA (id technique : ollamaAgent)

Agent IA local (Ollama) pour Jeedom. Un scénario envoie une question avec la commande **Demande**. La réponse arrive dans **Réponse** et **Statut** passe à `Prêt`.

## Majordome (chef d'orchestre)

Le **Majordome** ne refait pas le travail des autres agents : il fait le lien entre eux. Il reçoit à chaque demande ce que savent les autres agents : la dernière réponse de chacun, l'état utile (décision et prévision de l'agent Énergie, santé de Jeedom, dernier verdict de l'agent Vision, repas du jour) et leur journal des dernières 24 h. Son domaine à lui :

- **les questions qui touchent plusieurs sujets** (« je pars ce soir, qu'est-ce que je dois savoir ? ») et celles qu'aucun agent ne prend ;
- **le résumé de la journée** : rendez-vous posés à la création (onglet Sorties, envoi & programmation) : résumé du matin (7 h en semaine, 8 h 30 le week-end) et bilan du soir à 20 h 30, faits à partir de ce que les autres agents ont signalé. La liste de courses reste à l'agent Repas. Règle la **commande d'envoi** (WhatsApp) pour les recevoir ;
- **le confort de la maison** : lumières, volets, départ et retour (règles et commandes cochées, onglet Infos & Actions exposées, case « Contrôle des équipements »). Le chauffage, le chauffe-eau, les machines et la batterie restent à l'agent Énergie ;
- **les repas quand tu pars** : « je pars demain soir » → il te propose de retirer les repas que tu ne prendras pas, et les retire si tu le dis (0 couvert dans le plugin repas, donc plus dans les courses ; « remets le repas de demain » pour annuler). L'agent Repas sait le faire aussi ;
- l'agenda (un événement avec un effet que le plugin repas prend en compte) et ses notes.

Il ne parle que de ce qui figure dans les données (pas de chauffage s'il n'est pas réglé), n'invente pas de cause à une panne, ne revient pas sur les alertes passées, ne propose rien qu'on ne lui a pas demandé, et sur la messagerie il reste court (6 points au plus). Un rendez-vous programmé sans rien d'utile à dire n'envoie aucun message.

Pour une demande détaillée d'un seul domaine, il répond court et te propose d'écrire à l'agent concerné (`@repas …`). Pour une question visuelle, il passe par l'agent Vision.

**Sûreté de la maison** : aucun agent, majordome compris, ne peut agir sur l'alarme, les caméras, l'interphone (ouverture de porte), les modes, serrures, portail, garage, sirènes ni l'accès à distance (VPN, SSH). C'est vérifié dans le code à chaque action, même si la commande est cochée. Tu peux protéger d'autres éléments dans la configuration (« Autres éléments protégés »).

**Fiabilité** : une demande bloquée est abandonnée avec un message d'erreur ; toutes les heures, Majord'IA vérifie Claude (installé, jeton, expiration, erreurs) et Ollama (joignable) et te prévient une fois par jour s'il y a un souci.

## Événements, autonomie et questions

Onglet **Sorties, envoi & programmation** d'un agent Majordome ou Général :

- **Événements surveillés** : une ligne par événement, `commande ; condition ; consigne`. Exemple : `#[Sécurité][Alarme][État]# ; =1 ; Je pars : éteins les lumières allumées et baisse le chauffage`. Condition vide = tout changement ; sinon `=1`, `!=0`, `>20`, `<15`, `=Absent`.
- **Autonomie** (pour les événements et les demandes programmées) :
  - *Proposer* : il t'envoie « Je propose : … » ; tu réponds **oui**, **non** ou une heure (**18h**) sur WhatsApp, sans mot d'appel ;
  - *Agir et prévenir* : il agit puis t'envoie le compte rendu ;
  - *Observer* : il note seulement ce qu'il ferait.
  Quand tu lui écris toi-même, il agit directement.
- **Limites** : actions par heure (10), temps de repos entre deux réveils du même événement (10 min), durée de validité d'une question (120 min). Une même action n'est jamais refaite dans les 15 minutes.
- **Journal** : chaque décision est écrite dans le log `ollamaAgent_journal`.

La sûreté de la maison reste hors d'atteinte : une action sur l'alarme, les caméras, les portes… n'est ni faite, ni proposée.

## Claude + Ollama : qui fait quoi

Chaque agent a un **Moteur IA** (onglet de l'agent) :

- **Ollama (local)** : tout reste à la maison (par défaut).
- **Claude** : l'agent répond avec Claude, via ton abonnement Claude Pro/Max.
- **Auto** : Claude, sauf si la demande contient un mot sensible (liste dans la configuration du plugin).

**Claude ne fait que répondre.** Il ne lit rien et n'agit sur rien dans Jeedom (aucun outil) : avant chaque demande, l'agent lui donne les infos — états des commandes cochées, plugins autorisés, repas (jour, semaine, courses, frigo, goûts, recettes), agenda des 14 prochains jours, notes et mémoire. Les actions restent à tes scénarios et à l'agent. La santé de Jeedom (IP, serveurs) n'est jamais envoyée.

Restent **toujours sur Ollama**, quel que soit le choix : toute demande avec une image, les agents Vision et Surveillance. Les mots de passe, tokens et clés restent masqués (***) avant l'envoi.

### Mise en route

1. Configuration du plugin → **Dépendances → Relancer** : installe Claude Code dans le dossier du plugin (installateur officiel, sans Node.js).
2. Clique sur **Connecter mon abonnement Claude** : la page de connexion Claude s'ouvre. Connecte-toi avec ton compte Pro/Max et autorise l'accès, puis colle le code affiché dans la case apparue dans Jeedom et **Valider le code**. Le jeton est enregistré tout seul (valable environ un an). Détail en cas de souci : log `ollamaAgent_login`. Coller à la main un jeton obtenu avec `claude setup-token` sur ton PC reste possible.
3. Choisis le **Modèle** (`sonnet` conseillé, `haiku` moins cher, `opus`), puis **Tester Claude**.

Depuis le 15 juin 2026, l'usage de `claude -p` ne compte plus dans les limites de l'abonnement : il passe sur le crédit mensuel « Agent SDK » de l'abonnement (20 $ par mois pour Pro, décompté au tarif API). Le coût estimé de chaque réponse est écrit dans le log (debug).

**Secours Ollama** : si Claude ne répond pas (internet, crédit épuisé, panne), la demande repart sur le modèle Ollama de l'agent, sur la carte graphique : si la vision est en cours on la laisse finir, puis on la décharge, le modèle de secours répond, il est déchargé et la vision est rechargée ; une nouvelle alerte vision passe toujours devant. La commande info **Moteur utilisé** indique Claude, Ollama ou Ollama (secours).

Attention : avec Claude, tout ce que l'agent lui donne (commandes cochées, plugins, repas, agenda, notes, mémoire) part chez Anthropic.

## Garder la vision rapide

Une carte graphique de 16 Go ne peut pas garder tous les modèles chargés en même temps.

| Agent | Garder le modèle en mémoire | Calcul sur le processeur |
|---|---|---|
| Vision | **Toujours chargé** | non |
| Repas, Énergie, Agenda, Surveillance | **Décharger juste après la réponse** | au choix |

- **Toujours chargé :** le modèle reste sur la carte graphique. Si un autre agent l'en fait sortir, il est rechargé dès la fin de la demande de cet agent, puis vérifié toutes les 5 minutes.
- **Décharger juste après la réponse :** l'agent libère la carte dès qu'il a répondu.
- **Calcul sur le processeur :** l'agent ne touche jamais la carte graphique. C'est plus lent, mais la vision n'est jamais déchargée, même pendant que l'agent travaille.

### Agent prioritaire

Coche « Agent prioritaire » sur l'agent Vision. Quand il démarre :
1. les autres agents qui utilisent la carte graphique coupent leur demande en cours (statut « En pause (agent prioritaire) ») ;
2. la vision passe tout de suite ;
3. les agents interrompus relancent leur demande dès que la vision a fini ; ils n'ont rien à refaire.

Une demande envoyée à un autre agent pendant que la vision travaille attend sa fin (statut « En attente (agent prioritaire) »).

## Agent Énergie : le conseil de l'IA

1. **L'essentiel** : Solcast, batterie, réseau, conso, capacité, présence (« Trouver mes commandes »).
2. **Ce que l'IA doit suivre** : tes commandes importantes (elles doivent être **historisées**). L'agent résume 14 jours d'historique et repère tes habitudes.
3. **Conseil de l'IA** : chaque matin à l'heure choisie, l'IA envoie un SMS de 3 lignes au plus : ce qu'il faut faire ou éviter aujourd'hui, avec l'heure. Puis elle **réévalue en direct** (1 ou 2 phrases) quand la voiture est branchée, qu'une machine est prête, que quelqu'un rentre ou qu'un gros appareil démarre, à partir de la prévision calculée par l'agent. Aussi avec « Conseil du jour », un message à l'agent ou le bouton. **« Voir ce que l'agent envoie à l'IA »** montre le dossier. L'agent ne pilote rien : tu décides.

Pour que l'agent agisse lui-même plus tard : coche **Piloter les appareils** (ci-dessous).

## Pilotage énergie (option « Piloter les appareils »)

**Pour démarrer** : 1. *L'essentiel* → **Trouver mes commandes**, vérifie ; 2. *Mes appareils* → coche et remplis chaque carte (chauffage, chauffe-eau, voiture, machines, piscine) ; sauvegarde ; 3. *Ce que fait l'agent* → tes règles en phrases et **Que ferais-tu maintenant ?** ; 4. *Mode* → **Observe** quelques jours (le journal `ollamaAgent_journal` dit ce qu'il aurait fait), puis **Pilote**. Tout ce qui suit (variables, règles libres, apprentissage) est dans *Réglages avancés* : utile seulement pour aller plus loin.

**Tu es maître des règles.** Le plugin ne fait que **calculer** (variables et commandes info) ; **toutes les décisions sont des règles** que tu lis, testes et modifies dans l'agent : confort, chauffage, chauffe-eau, voiture, batterie, machines. Le code ne garde que deux verrous non négociables : la **sûreté** (alarme, caméras, portes, serrures, modes… jamais) et l'**anti-va-et-vient**.

### 1. Les calculs (variables)

Bouton **Variables et valeurs actuelles** : chaque variable avec sa valeur maintenant et la façon dont elle est calculée. Les principales sont aussi des **commandes info** (Surplus disponible, Batterie pleine vers, Point bas cette nuit, Achat prévu, Jour de travail, Présent, Température prévue à mon retour, Heure de préchauffage, Dernière décision…), pour tes scénarios.

| Famille | Variables |
|---|---|
| Maintenant | `surplus`, `achat`, `reseau`, `conso`, `soc`, `soc_mini`, `batterie_pleine`, `heure`, `jour`, `mois`, `ete`, `hiver` |
| Prévision (Solcast + batterie + ta consommation habituelle) | `prod_heure`, `prod_restante`, `prod_demain`, `pleine_a`, `soc_coucher`, `soc_nuit`, `achat_jour`, `achat_nuit`, `vente_jour` |
| Solcast tel quel | `prod_jour`, `prod_jour_min` (plus nuageux), `prod_jour_max` (dégagé), `prod_faite` (déjà produit), `prod_suivante` (Wh, heure suivante), `prod_demain_min`, `prod_demain_max`, `prod_apres_demain` |
| Toi | `present`, `jour_travail`, `retour_proche`, `depuis_depart`, `depuis_retour` |
| Maison (apprise) | `temp_maison`, `temp_ext`, `perte_heure`, `kwh_par_degre`, `temp_retour`, `minutes_prechauffage`, `heure_prechauffage` |
| Voiture | `voiture_branchee`, `voiture_charge`, `puissance_voiture`, `courant_surplus` ((surplus + puissance de la voiture) ÷ tension) |
| Machines hOn | `machine_prete`, `machine`, `machine_creneau`, `machine_meilleur`, `machine_limite`, `machine_achat`, `machine_kwh`, `machine_reportee` |

Mesures à régler : Solcast global, charge batterie, puissance réseau (+ achat / − vente), consommation maison, capacité de la batterie (15 kWh par défaut) ; présence et retour ; température, extérieur et puissance du chauffage ; statut et puissance de la borne ; machines (kWh, durée, compteur, heures limites, mois d'hiver, « soleil suffisant » en %).

### 2. Les règles

`SI condition ALORS actions SINON actions`, à chaque vrai changement des infos utilisées (chaque minute si la règle dépend de l'heure ou d'une durée, sinon toutes les 5 min), de haut en bas : si deux règles pilotent la même commande, **celle du dessus gagne**.

| | Exemples |
|---|---|
| Condition | `batterie_pleine ET surplus >= 600` · `NON present ET NON retour_proche` · `heure entre 11h et 15h` · `ete ET soc_nuit < 30` · `#[Maison][PAC][Mode]# = "Confort"` · `VRAI` |
| Consigne (envoyée si elle change) | `#[…][Chauffe-eau][température]# = 65` · `#[…][Borne][Courant borne]# = min(16, courant_surplus)` · `#[…][MultiPlus-II][Choisir Mode]# = Charger only` |
| Limite (vaut pour **toutes** les règles) | `#[…][Consigne]# au moins 19` · `au plus 22` |
| Commande (au changement de la condition) | `#[Piscine][Pompe][On]#` |
| Autres | `message "Batterie pleine à {pleine_a}"` · `journal "…"` · `lancer_machine` · `demander_machine` (oui / non = demain / une heure) · `machine_demain` · `rien` |

Par règle : **depuis N min** (la condition doit tenir), **pause** (minutes entre deux changements de la même commande ; vide = réglage de l'agent, 10 min ; 0 pour le courant de la voiture), **prévenir** (message quand elle agit). **Tester** : ce qu'elle ferait maintenant, valeurs lues et limites comprises, sans rien faire.

### 3. Les règles posées pour toi (modifiables, désactivables)

- **Confort garanti** (en haut) : `SI present OU retour_proche ALORS #consigne# au moins 19`. Le chauffage ne dépend jamais du solaire ni de la batterie : sans soleil, on chauffe quand même. Le solaire ne fait qu'ajouter (préchauffage).
- **Voiture** : le soir, maison calme → pleine charge et batterie au repos (*Charger only*) ; en journée, seulement le surplus (courant = `courant_surplus` à chaque passage) ; plus assez de soleil depuis 10 min → pause ; batterie remise en marche hors charge du soir.
- **Machines** : prévenir du créneau solaire ; lancer au soleil ; en hiver sans soleil → te demander ; sinon au moment le plus ensoleillé.
- Tes anciens réglages (chauffage, consignes et charges sur surplus, voiture, machines) sont repris en règles à la mise à jour ; sinon des exemples désactivés.

### Appareils marche / arrêt (ex. PAC par un relais Zigbee)

Une commande sans valeur liée à un état (On / Off d'un même équipement) est **tenue** : la règle la renvoie tant que l'appareil n'est pas dans l'état voulu (pas seulement au changement de la condition), au rythme de la « pause ». **On et Off d'un même appareil comptent pour un** : la règle du dessus gagne, celle du dessous ne peut pas faire l'inverse. Et **un appareil n'a qu'un seul agent maître** : si l'agent Énergie pilote la PAC, le Majordome ne peut pas écrire de règle dessus (refusé à la vérification).

Exemple « Arrêt PAC » (z2m), où *state = 1* veut dire **PAC arrêtée** : confort = `SI (present OU retour_proche) ET temp_maison < 19 ALORS #[Chauffage et Ventilation][Arrêt PAC][state off]#` (en haut) ; absence = `SI NON present ET NON retour_proche ALORS #[…][Arrêt PAC][state on]#`.

Apprentissage sans compteur historisé : « Chauffage en marche si » `#[…][Arrêt PAC][state]# ; =0` + puissance de chauffe (W) dans « Corriger à la main ».

### Majordome : départs, retours, alarme

Le **Majordome** a aussi des règles et des habitudes apprises (mêmes écrans) : variables de la maison (`present`, `depuis_depart`, `depuis_retour`, `retour_proche`, `jour_travail`, `heure`, `alarme`, `temp_maison`…), action `eteindre_lumieres` (toutes les lumières allumées, sauf « Lumières à ne pas éteindre »). Exemples posés (désactivés) : en partant → éteindre les lumières ; alarme armée → éteindre les lumières ; au retour le soir → lumière de l'entrée. L'alarme est seulement **lue** (« Alarme armée si »), jamais pilotée.

### État de la maison : Normal, Absent, Vacances

Une machine à états simple, la même pour tous les agents. L'IA ne décide rien : elle comprend seulement tes phrases.

| État | Quand | Fin (retour en Normal) |
|---|---|---|
| **Normal** | tous les jours | — |
| **Absent** | une soirée ou une nuit dehors (« je dors chez Charlotte ») | dès que tu es vu au travail, que tu rentres, ou à l'heure de retour (secours : lendemain midi) |
| **Vacances** | plusieurs jours, avec une date de retour (« vacances jusqu'à jeudi 18h ») | quand tu rentres (secours : 12 h après la date) |

**Changer d'état** :
- en le disant au Majordome ;
- en répondant à ses questions de position. Agent Majordome, partie « État de la maison » : quand tu quittes la **zone de la maison**, il demande « tu pars en vacances ? » ; dans une **zone de nuit dehors** après 19 h, il demande « tu dors là-bas ? ». Tu réponds `oui`, `oui jusqu'à jeudi 18h` ou `non`, sans mot d'appel. Rien ne change sans ton oui ;
- avec le bouton « Revenir en Normal ».

**Ce qui suit l'état** :
- **les repas** sont retirés jusqu'au retour (gamelles comprises), puis remis si tu rentres plus tôt ;
- **le chauffage et le chauffe-eau** : les **cartes** Chauffage et Chauffe-eau (Mes appareils) disent quoi (commandes marche, arrêt, consigne, hors-gel, températures normale et surplus, seuils de surplus). La **grille de la maison** (agent Énergie, onglet Agent IA) dit quand : une ligne par cas (Travail et Repos selon le jour, Absent, Vacances), avec des cases à cocher Chauffage (et sa consigne), Chauffe-eau et Surplus solaire. Chauffage coché : en marche quand tu es là, rentres bientôt ou à l'heure du préchauffage, hors-gel ou arrêt sinon. Chauffe-eau coché : à sa température normale, décoché : arrêté. Surplus coché : batterie pleine et surplus au-dessus du seuil → chauffage en marche, chauffe-eau à sa température « surplus ». En vacances, la ligne du jour du retour reprend quelques heures avant (3 h par défaut). La grille est le seul maître de ces deux appareils : les règles libres qui les touchaient sont désactivées à l'enregistrement ;
- **les variables des règles** : `absent_nuit`, `vacances`, `heures_avant_retour`.

La présence, la zone et les zones de travail sont celles réglées dans l'agent Énergie. Le Majordome a deux commandes info : « État de la maison » et « Retour prévu ».

### Temps réel

Le **démon** du plugin (page du plugin, partie Démon, gestion automatique) écoute les changements de Jeedom : dès qu'une info importante d'un agent Énergie ou Majordome change (les commandes de ses réglages et celles citées dans les conditions de ses règles actives), ses règles sont réévaluées sur un vrai changement (au moins 5 % pour un nombre : les petites variations de puissance sont ignorées), au plus toutes les 60 s (« Temps réel » dans les réglages avancés, 30 s minimum), et il les repasse chaque minute si une règle dépend de l'heure ou d'une durée, sinon toutes les 5 min. La liste des commandes écoutées est rechargée à la sauvegarde d'un agent. Il relève aussi la puissance des machines toutes les 10 s pendant leurs cycles. Le cron des 5 minutes ne prend le relais que si le démon est arrêté. Les « depuis N min » et les « pause » s'appliquent toujours.

### 4. L'IA t'aide, sans décider

« **Écrire avec l'IA** » (ou un message à l'agent) : ta phrase devient une règle, que tu vérifies, testes et gardes (ou oui / non par message). Elle connaît le principe du confort.

### 5. Apprentissage (chaque nuit, ou « Apprendre maintenant »)

- **La maison** : °C perdus par heure selon l'extérieur, kWh pour +1 °C, puissance du chauffage ; chaque chiffre corrigeable à la main. Exemple : `SI heure_prechauffage > 0 ET heure >= heure_prechauffage ALORS #consigne# = 20`.
- **Tes habitudes** : états choisis (lumières, volets, chauffe-eau, piscine…) et machines hOn ; gestes à la même heure, en partant, en rentrant. Seuils réglables (jours sur 14, % des jours, précision en minutes, délai après départ / retour). **Rien n'est appliqué** : Ajouter / Ignorer dans l'agent.

Décisions : log `ollamaAgent_journal` et commande *Dernière décision*. Pour le point de la journée, demande-le à l'agent.

## Veilles de la maison (agent Surveillance)

Onglet **Surveillance** d'un agent de type Surveillance, partie « Mes veilles » : **Ajouter une veille** autant de fois que tu veux. Chaque ligne : le type, un nom, la commande, et selon le type le **seuil** et la **durée** (réglables, valeurs proposées en gris). Le moteur est dans le plugin.

| Type | Ce que tu remplis | Ce que fait l'agent |
|---|---|---|
| Fuite d'eau | détecteur d'eau | alerte tout de suite, annonce si tu es là, toutes les 10 min, puis « retour à la normale » |
| Absent, alarme pas armée | durée (15 min) ; présence et alarme en haut | un seul message par départ, après la durée d'absence ; rien jusqu'à ton retour ; n'arme jamais l'alarme |
| Réfrigérateur trop chaud | sonde, seuil (8 °C), durée (30 min) | au-dessus pendant la durée → message + annonce si tu es là, rappel 1 h, retour à la normale |
| Congélateur trop chaud | sonde, seuil (-12 °C), durée (30 min) | idem |
| Valeur trop haute / trop basse | n'importe quelle commande, ton seuil, durée | au-dessus / en dessous pendant la durée → message, rappel 1 h, retour à la normale |
| Ouvert / allumé trop longtemps | porte, fenêtre, lumière, durée (30 min) | vaut 1 pendant la durée → message, rappel 1 h, retour à la normale |
| Sonde sans nouvelle | commande, durée (120 min) | plus de nouvelle valeur pendant la durée → message |
| Fin de cycle hOn | commande « Mode machine » ou « État machine » du plugin hOn, **une ligne par machine** | numérique : tournait (mode 2 à 6) puis a fini (7 ou 1) ; texte : passage à « Terminé » → « Lave-linge : cycle terminé (programme) », une fois par cycle |
| Démon de plugin arrêté | plugins à ignorer (facultatif) | contrôle toutes les heures ; démon arrêté (gestion auto activée) → message + analyse de la cause par l'IA (logs, clés masquées) ; message quand il repart |
| Équation Jeedom | ta condition, comme dans un scénario (`#[…]# == "Terminé"`, `&&`, `||`, `stateDuration()`…), durée, message | durée 0 : un message quand elle devient vraie ; sinon quand elle est vraie depuis la durée ; rien si déjà vraie au démarrage |

Les anciennes cartes sont reprises automatiquement dans la liste à l'ouverture de l'agent.

Le démon réagit en quelques secondes. **Message seulement** : l'agent ne pilote rien et ne touche jamais à l'alarme.

## Surveillance intrusion (agent Vision)

Dans l'agent **Vision**, partie « Surveillance intrusion (alarme armée) ». Principe : **radar → photos → analyse**. Les détections de Frigate ne sont plus utilisées, Frigate sert seulement à fournir les images.

1. **Activer**, puis **Alarme armée si** : les commandes qui valent 1 quand l'alarme est armée (ex. Risco *P1 Armé*, *P2 Armé*, partiels). Lecture seulement.
2. **Serveur Frigate** : l'adresse où prendre les images en direct, ex. `http://192.168.1.20:5000`. Vide = adresse lue dans l'équipement caméra du plugin Frigate.
3. **Détecteurs → caméras** : « Ajouter un détecteur », choisis le radar (commande info), puis le bouton **Caméra Frigate** pour choisir les caméras (équipements du plugin Frigate) qui voient sa zone. En plus ou à la place : des **captures Jeedom** (commande info dont la valeur est l'URL de l'image).
4. **Annonce sur l'enceinte** dès le déclenchement d'un détecteur (avec le message « analyse en cours »), **lumières** à allumer en cas d'intrusion ; **commande d'envoi** de l'agent = WhatsApp « Envoyer un média » (photos).
5. **Sonnette → caméras** : la commande de sonnerie (ex. *Sonnerie* de l'interphone) et ses caméras. Quand on sonne, alarme armée ou non : une photo et « qui c'est » (livreur, facteur, visiteur…) ; tu es là → annonce sur l'enceinte (« Sonnette : enceinte »), absent → photo et description sur WhatsApp (présence : « Sonnette : tu es là si », sinon celle de l'agent Énergie ou Majordome).
6. **Tester** (sur chaque détecteur ou sonnette) : photos, analyse et message WhatsApp tout de suite, sans lumières, annonce ni suivi.

Déroulement : alarme armée, le radar se déclenche → **3 photos à 1 s d'écart** sur chaque caméra choisie (`/api/<caméra>/latest.jpg`, avec le cadre), côte à côte → analyse par l'agent Vision → RAS : journal seulement ; DOUTE : photo + verdict ; INTRUSION : photo + verdict, lumières, annonce, puis **suivi** : photo en direct des mêmes caméras toutes les 15 s, analysée, jusqu'au désarmement (10 min au plus), avec « plus personne de visible » après 1 min. Une fois par minute au plus par détecteur.

Le prompt de l'agent Vision doit faire commencer la réponse par INTRUSION, RAS ou DOUTE (voir Agent Vision). Ce réglage remplace le scénario « Notif détection Frigate (toutes caméras) », à laisser désactivé.

## Agent Vision

À choisir comme type d'agent. Il n'a besoin d'aucun réglage de priorité, de mémoire ou de modèle : il est prioritaire, sans mémoire, et son modèle reste toujours chargé.

| Commande | Valeur |
|---|---|
| Verdict | `INTRUSION`, `RAS`, `DOUTE` ou `ERREUR` (mis à jour en dernier : **c'est le déclencheur à utiliser**) |
| Intrusion | 1 si INTRUSION |
| Fausse alarme | 1 **seulement** si RAS : c'est la seule valeur qui doit couper la sirène |
| Description | ce que l'IA a vu |
| Analyser (action) | analyse l'image de la « Source de l'image » |

**Source de l'image** : une URL de capture (Frigate : `http://IP:5000/api/<caméra>/latest.jpg`), un chemin de fichier, ou une commande info dont la valeur est une URL ou un chemin. Demande avec un chemin ou une URL en titre fonctionne aussi. L'image est réduite à 640 px de large (réglable).

Une réponse hors format, une image introuvable ou une panne d'Ollama ne donnent jamais « Fausse alarme = 1 » : l'alarme sonne comme avant.

## Sorties structurées (onglet « Sorties, envoi & programmation »)

Une ligne par champ, au format `nom;type;description`. À la sauvegarde, une commande info est créée pour chaque champ.

```
Lave-linge maintenant;binaire;1 s'il faut lancer le lave-linge maintenant
Créneau conseillé;texte;heure conseillée pour lancer les machines
Batterie ce soir;nombre;charge prévue de la batterie à 20 h, en %
Chauffage;liste(eco|confort|arret);mode de chauffage conseillé
```

**Comment c'est rempli :**
1. L'agent reçoit la liste des champs et répond normalement, avec ses outils.
2. Une deuxième demande courte, sans outils et au format JSON imposé, lit sa réponse et remplit les champs.
3. Un champ dont l'information manque, ou dont la valeur n'est pas dans la liste, garde sa valeur précédente.

Les champs sont mis à jour **avant** Réponse : déclenche ton scénario sur Réponse. La commande cachée « Sorties (JSON) » contient tous les champs remplis.

Avec une demande programmée (par exemple `09:00;*;Faut-il lancer les machines aujourd'hui ?`), tes scénarios reçoivent chaque matin des valeurs toutes prêtes.

## Envoi & programmation (onglet de l'agent)

- **Commande d'envoi** : une commande action « message », par exemple Telegram, Pushover ou une annonce Alexa. Le titre est le nom de l'agent (avec le verdict pour la vision) et le message est la réponse. L'image est jointe pour la vision (option `files`). Les RAS ne sont pas envoyés, sauf si tu coches l'option.
- **Demandes programmées** : une ligne par demande, au format `heure;jours;demande`. Jours : `*` = tous, `1-5` = lundi à vendredi, `6,7` = week-end. Exemple : `07:00;1-5;Fais le briefing du matin`.

## Messagerie (jeeWhatsapp, Telegram…)

**Avec jeeWhatsapp (recommandé) :**
1. Coche **Répondre aux messages reçus** et choisis l'**équipement jeeWhatsapp**. C'est tout pour les commandes : l'écoute, l'expéditeur et la réponse sont réglés automatiquement.
2. Réponse dans le **groupe canal** par défaut, ou en privé si tu coches l'option.
3. Dans l'équipement jeeWhatsapp, **désactive les interactions** ou donne-leur un **mot-clé** (ex. `/jeedom`). Sinon, Jeedom et les agents répondent tous les deux.
4. Ce qui reste à jeeWhatsapp : les messages qui commencent par son mot-clé, les réponses aux « Demander » de tes scénarios, les groupes additionnels et les médias sans texte.

**Avec un autre plugin, configuration du plugin :**
1. Coche **Répondre aux messages reçus**.
2. Choisis la commande info du **message reçu**, celle de l'**expéditeur**, et l'action **répondre**.
3. Remplis les **expéditeurs autorisés**. Si la liste est vide, personne n'a de réponse. Tu peux mettre un numéro, un identifiant LID ou un profil jeeWhatsapp. Un expéditeur refusé est écrit dans le log `ollamaAgent` : il suffit de le recopier.
4. Si ton plugin attend le destinataire dans le titre, mets `#expediteur#` dans « Titre de la réponse ».

**Sur chaque agent** (onglet « Sorties, envoi & programmation ») : coche **Répond sur la messagerie**. Tu peux aussi préciser ses sujets et ses mots d'appel.

**Quand les agents répondent :** seulement quand on les appelle, en début de message :
- `@agent combien de batterie ?` → l'IA choisit le bon agent ;
- `@repas …`, `@energy …` → un agent précis ;
- `/agents`, `/oublie` → toujours actifs.

Les autres messages du groupe sont ignorés. Le mot d'appel se change dans la configuration. L'option « Suite sans mot d'appel » permet d'enchaîner pendant quelques minutes sans le retaper, et « À tous les messages » rend le fonctionnement d'avant.

**Comment l'agent est choisi :**
- `@repas …` ou `agenda: …` → l'agent nommé (nom, type ou mot d'appel) ;
- sinon, l'IA choisit d'après les sujets de chaque agent. Une réponse courte juste après (« enregistre la », « et samedi aussi ») va au dernier agent qui t'a répondu ; si tu parles à deux agents en même temps, préfixe avec `@repas …` ;
- `/agents` donne la liste, et `/oublie` démarre une nouvelle conversation avec le dernier agent utilisé.

## Un agent par type

Le type se choisit dans le premier onglet. Crée un équipement par type : chacun a ses propres commandes Demande, Réponse et Statut, son modèle et son prompt système.

| Type | Outils | Réglages |
|---|---|---|
| **Repas** | `repas_jour`, `repas_semaine`, `repas_courses`, `repas_frigo`, `repas_recettes`, `repas_recette`, `repas_gouts` | aucun : il lit le plugin repas |
| **Énergie** | `lire_plugin`, `lire_commande`, `lire_historique`, `duree_etat` | cocher les plugins d'énergie (enerSol, Solcast, Victron…) |
| **Agenda** | `lire_agenda`, `ajouter_agenda` | commande « Ajouter » (vide = recherche automatique) |
| **Surveillance** | `etat_jeedom` + commandes Santé (une fois par jour à 3 h, ou à la demande) + action Bilan santé | serveurs, familles radio et délais dans la configuration du plugin |
| **Général** | selon les cases cochées (comme avant) | tout |

Les commandes cochées dans « Infos & Actions exposées » restent possibles pour tous les types : par exemple les températures pour l'agent Énergie, ou « Changer midi » pour l'agent Repas.

## Historique et statistiques

`lire_historique` répond aux questions sur une période : « quelle a été la conso hier ? », « à quelle heure la batterie était au plus bas ? », « production jour par jour cette semaine ». L'agent choisit la période (`heures`, ou `du` / `au` comme « hier », « début du mois ») et peut regrouper par heure, jour, semaine ou mois. Pour un index cumulé (kWh), le calcul `ecart` donne la consommation de chaque jour. La commande doit être historisée dans Jeedom.

`duree_etat` répond à « depuis quand la porte est ouverte ? » ou « quand le chauffage a-t-il tourné pour la dernière fois ? ».

Les secrets (mots de passe, tokens, clés d'API) sont masqués avant d'être envoyés au modèle ou écrits dans les logs.

## Aider l'agent à comprendre tes commandes

Écris une explication dans le champ **Commentaire** de l'équipement Jeedom (page de l'équipement, onglet Informations). L'agent la reçoit avec les commandes de cet équipement :
```
#14990 [Maison][2-Batterie - Charge][Conso Jour] = 3.2 kWh
  (À savoir sur [Maison][2-Batterie - Charge] : Charge de la batterie Pytes 15 kWh. Valeur négative = décharge.)
```
Le commentaire est utile pour indiquer ce que mesure l'équipement, le sens d'une valeur négative, une capacité, un compteur monté à l'envers… Pour une information générale, qui ne concerne pas un équipement précis, utilise plutôt les notes permanentes de l'agent.

## Mémoire (onglet de l'agent)

**Conversation :** l'agent garde les derniers échanges, 5 par défaut. Tu peux donc enchaîner :
« ajoute foot jeudi soir », puis « et samedi aussi ». Ce qu'il a fait est gardé avec sa réponse, par exemple `(Fait : Ajouté dans l'agenda : « Foot » — 2026-11-26 soir)`.

La conversation est oubliée dans ces cas :
- après 30 min sans échange (réglable ; 0 = jamais) ;
- avec la commande **Nouvelle conversation** ;
- en envoyant `/oublie` dans Demande.

**Notes permanentes :** ce que l'agent doit savoir tout le temps, une note par ligne. Exemples : « Foot tous les jeudis soir », « Armand au rugby le samedi matin ».
- Tu peux les écrire toi-même dans l'onglet Mémoire.
- L'agent peut aussi les ajouter quand tu lui dis « retiens que… », et les retirer quand tu lui dis « oublie que… ». Tu peux le lui interdire avec une case.
- Elles sont envoyées à chaque demande. Il y en a 40 au plus, et chaque agent a les siennes.

La conversation est enregistrée dans la base Jeedom, dans la table `ollamaAgent_message`. Elle survit aux redémarrages et elle est dans les sauvegardes. Les 200 derniers échanges de chaque agent sont gardés. Les notes sont dans la configuration du plugin.

Une seule demande tourne à la fois par agent. Si tu en envoies une deuxième pendant que la première tourne, elle attend la fin de la première puis la prend en compte.

## Plugins & outils (onglet de l'agent)

L'agent ne lit que ce que tu coches. Tout est en **lecture seule**, sauf l'agenda et les actions cochées dans « Infos & Actions exposées ».

| Outil | Quand il est proposé au modèle |
|---|---|
| `lire_plugin` | au moins un plugin coché (repas, enerSol, solcast, agenda…) ou « Lecture totale » |
| `chercher_commandes` | « Lecture totale » cochée |
| `lire_commande`, `duree_etat`, `lire_historique` | commandes des plugins cochés ou des infos exposées (plusieurs ID par appel) |
| `resume_pieces` | agent Général ou « Lecture totale » |
| `etat_jeedom` | Surveillance activée sur l'agent |
| `lire_agenda`, `ajouter_agenda` | « Lire et ajouter dans l'agenda » coché |
| `exec_cmd_<id>` | « Contrôle des équipements » + actions cochées |

La date du jour, avec la semaine ISO paire ou impaire, est toujours envoyée. Le modèle peut donc calculer « jeudi » ou « demain ».

**Modèle :** il faut un modèle qui gère les outils (qwen3, qwen2.5, llama3.1, mistral-small…). Si le modèle refuse les outils (ex. `qwen2.5vl`), l'agent relance la demande sans outils. Il envoie alors l'état des plugins cochés dans le contexte : la lecture marche encore, mais l'agenda et les actions ne marchent plus. Mets `num_ctx` à 8192 ou plus.

### Repas

Pour activer ces outils, coche « Outils repas ». Ils lisent directement le plugin repas, en lecture seule :

| Outil | Contenu |
|---|---|
| `repas_jour` | collations, midi et soir, couverts (agenda, enfant, invités), gamelles, ingrédients, préparation, calories et apports de la journée |
| `repas_semaine` | menu du vendredi soir au vendredi midi, calories, moyenne par jour, œufs, protéines riches, alertes du plan (semaine suivante avec `decalage = 1`) |
| `repas_courses` | liste de courses par rayon, articles restants |
| `repas_frigo` | frigo, congélateur, placard, DLC, ce qui est à finir |
| `repas_recettes`, `repas_recette` | recherche dans le carnet et détail d'une recette pour 1 portion au plan |
| `repas_gouts` | je n'aime pas / j'adore et la mémoire de l'IA du plugin repas |

Les règles du plan restent dans le plugin repas. Pour que l'agent change un plat, coche les actions du plugin repas (« Changer midi », « Choix du plat soir »…) dans « Infos & Actions exposées » et active « Contrôle des équipements ».

### Agenda par message

Exemple : `Demande` → « ajoute foot jeudi soir, Mamie vient dimanche midi et on mange au restau samedi soir ».

L'agent appelle `ajouter_agenda` une fois par évènement. Ensuite, la commande **Ajouter** du plugin agenda reçoit :
- titre = `Foot`, message = `2026-11-26 soir`
- titre = `Mamie`, message = `2026-11-29 midi +2`
- titre = `Restau`, message = `2026-11-28 soir dehors`

Effets possibles : `info`, `absent` (maison vide), `dehors` (repas dehors), `couverts` (+/−).
Tu peux choisir toi-même la commande « Ajouter ». Si le champ est vide, l'agent la cherche dans le plugin agenda.

## Surveillance de Jeedom

À activer dans l'onglet **Surveillance** de l'agent. Ensuite, clique sur Sauvegarder pour créer les commandes. Les commandes sont mises à jour une fois par jour (3 h), ou à la demande (action Rafraîchir santé).

| Commande | Contenu |
|---|---|
| Santé - Résumé | `Zigbee 1/35 HS · Z-Wave 0/12 HS · IP 0/20 HS · Serveurs 0/5 HS · Démons KO 0 · Piles faibles 2` |
| Santé - Hors ligne | liste des noms |
| Santé - Nouveaux hors ligne | ce qui vient de tomber depuis le contrôle précédent (vide sinon), à utiliser comme déclencheur de scénario |
| Santé - Revenus en ligne | ce qui est revenu |
| Santé - Problème | 0 / 1 |
| Santé - HS Zigbee / Z-Wave / Bluetooth / IP / autres / Serveurs, Démons KO, Piles faibles | nombres |
| Bilan santé (action) | envoie l'état complet (hors ligne, serveurs, démons, piles) à l'IA, la réponse arrive dans « Réponse » |
| Rafraîchir santé (action) | recalcule tout de suite |

**Comment c'est calculé :**
- **Zigbee / Z-Wave / Bluetooth** : famille reconnue par le type de plugin (réglable dans la configuration du plugin). Un équipement est HS si le délai d'alerte Jeedom est dépassé. Sans délai réglé, le délai par défaut de la famille s'applique (240 min pour Zigbee et Z-Wave, 60 min pour Bluetooth).
- **IP** : équipements dont la configuration contient une adresse (`ip`, `host`, `addr`…). Ils sont pingés en parallèle, 1 s maximum.
- **Serveurs** : liste `Nom;adresse;port` dans la configuration du plugin. Avec un port, c'est un test TCP. Sans port, c'est un ping.
- **Démons** : démons des plugins en gestion automatique qui ne sont pas « OK ». Les dépendances en erreur sont aussi signalées.
- **Piles** sous le seuil (20 % par défaut).
