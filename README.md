# Majord'IA (jeedom_OllamaAgent)

Le majordome IA de la maison pour Jeedom : Ollama en local et Claude avec l'abonnement Pro/Max. Identifiant technique du plugin : ollamaAgent.
## Organisation du code

- `core/class/ollamaAgent.class.php` : l'équipement Jeedom (constantes, type d'agent, commandes, cron) et la commande `ollamaAgentCmd`.
- `core/class/agent/` : une brique par fichier, branchée dans la classe par `use` :
  - `ollamaAgentRunner` : déroulement d'une demande (appel direct des autres plugins, file d'attente, choix du moteur, boucle, réponse, envoi) ;
  - `ollamaAgentEngineOllama` : appels à Ollama, modèles chargés, secours ;
  - `ollamaAgentTools` : outils de l'IA, actions (avec le verrou de sûreté), actions demandées par Claude ;
  - `ollamaAgentContext` : lecture de Jeedom pour l'IA, dossier donné à Claude ;
  - `ollamaAgentMemory`, `ollamaAgentAgenda`, `ollamaAgentOutputs`, `ollamaAgentVision`, `ollamaAgentHealth` ;
  - `ollamaAgentControl` : priorité de la vision, bouton Arrêter ; `ollamaAgentReliability` : l'agent se surveille ;
  - `ollamaAgentEnergy` : calculs énergie, briques voiture et machines ; `ollamaAgentEnergyRules` : variables, commandes info, règles écrites par l'utilisateur, propositions de l'IA ; `ollamaAgentEnergyLearn` : apprentissage de la maison et des habitudes ; `ollamaAgentSetup` : « Trouver mes commandes », règles types ; `ollamaAgentRealtime` : démon temps réel (écoute, regroupement, verrou) ; `ollamaAgentDevices` : cartes appareils → règles en phrases, mode Observe / Pilote ; `ollamaAgentAdvice` : dossier (historiques, habitudes, prévision) et conseil IA.
- `core/php/daemon.php` : démon temps réel (event::changes).
- `core/class/ollamaAgentLearn.php` : calculs d'apprentissage (modèle de la maison, habitudes), purs.
- `core/class/ollamaAgentRules.php` : moteur des règles « SI … ALORS … SINON … » (lecture et calcul purs, sans eval).
- `core/class/ollamaAgentClaude.php` (moteur Claude), `ollamaAgentData.php` (lecture, sûreté), `ollamaAgentMessaging.php`, `ollamaAgentRepas.php`.

Principe : les calculs se font en code, l'IA juge et explique ; chaque règle n'existe qu'à un seul endroit.

## Tests

`bash tests/run.sh` : vérifie la syntaxe puis teste le plugin hors Jeedom (faux cœur Jeedom dans `tests/jeedom_stub.php`) : sûreté, choix du moteur, majordome, actions demandées par Claude, énergie, règles, apprentissage, intrusion.
