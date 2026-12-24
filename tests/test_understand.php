<?php
/* Compréhension des messages : fiche (question / action), question de précision, réponses retenues (faux Ollama) */
require_once getenv('JT_ROOT') . '/plugins/ollamaAgent/core/class/ollamaAgent.class.php';
$ok = 0; $ko = 0;
function check($label, $cond, $detail = '') { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $label\n"; } else { $ko++; echo "  ÉCHEC $label" . ($detail !== '' ? " → $detail" : '') . "\n"; } }
config::save('ollama_url', 'http://127.0.0.1:' . getenv('MOCK_PORT'), 'ollamaAgent');
$mj = new ollamaAgent(); $mj->setEqType_name('ollamaAgent')->setName('Majordome')->setIsEnable(1);
$mj->setConfiguration('agent_type', 'majordome'); $mj->setConfiguration('msg_enable', 1); $mj->setConfiguration('model', 'qwen'); $mj->save();
$agents = ['' . $mj->getId() => $mj];

$d = ollamaAgentMessaging::understand('Que l\'on soit a la consigne a 22h30', $agents);
check('« à la consigne à 22h30 » → action « allume le chauffage à 22h30 »', is_array($d) && $d['type'] === 'action' && $d['reformule'] === 'allume le chauffage à 22h30' && $d['clair'], json_encode($d, JSON_UNESCAPED_UNICODE));
$d = ollamaAgentMessaging::understand('@majordome a quel heure la maison sera chaude?', $agents);
check('« à quelle heure la maison sera chaude ? » → question (donc aucune action possible)', is_array($d) && $d['type'] === 'question' && ollamaAgent::isQuestion($d['reformule']));
$d = ollamaAgentMessaging::understand('ferme les volets', $agents);
check('« ferme les volets » → pas clair, question de précision', is_array($d) && !$d['clair'] && strpos($d['question'], 'Lesquels') === 0);

check('reformulation hors sujet écartée (« je pars en vacances » → « ferme les volets de l\'étage ? »)', !ollamaAgentMessaging::sameSubject('@majordome je pars en vacances', 'Ferme les volets de l\'étage ?'));
check('reformulation fidèle gardée (« à la consigne à 22h30 » → « allume le chauffage à 22h30 »)', ollamaAgentMessaging::sameSubject('Que l\'on soit a la consigne a 22h30', 'allume le chauffage à 22h30') && ollamaAgentMessaging::sameSubject('a quel heure la maison sera chaude?', 'à quelle heure la maison sera chaude ?'));
ollamaAgentMessaging::learnSave('ferme les volets', 'ferme les volets de l\'étage');
check('réponse retenue (phrase repliée sans accents ni ponctuation)', (ollamaAgentMessaging::learned()['ferme les volets'] ?? '') === 'ferme les volets de l\'étage');
ollamaAgentMessaging::learnSave('Ferme les volets !', 'ferme tous les volets');
check('même phrase précisée à nouveau : remplacée, pas en double', count(ollamaAgentMessaging::learned()) === 1 && ollamaAgentMessaging::learned()['ferme les volets'] === 'ferme tous les volets');
echo "Message complet : question de précision, puis réponse retenue\n";
config::remove('msg_learned', 'ollamaAgent');
$out = cmd::fake('whatsapp', 'Envoi', 'Message', 'action', 'message');
config::save('msg_reply_cmd', '#' . $out->getId() . '#', 'ollamaAgent'); config::save('msg_allowed', '*', 'ollamaAgent'); config::save('msg_trigger_mode', 'always', 'ollamaAgent');
ollamaAgentMessaging::handleIncoming('ferme les volets', '33600000000');
$last = end($out->executed);
check('pas clair : il pose la question au lieu de deviner', strpos((string)($last['message'] ?? ''), '❓ Lesquels') !== false, json_encode($last, JSON_UNESCAPED_UNICODE));
$n = count($out->executed);
try { ollamaAgentMessaging::handleIncoming('ceux de l\'étage', '33600000000'); } catch (Throwable $e) {}
check('ma réponse est retenue : « ferme les volets » = « ferme les volets de l\'étage »', (ollamaAgentMessaging::learned()['ferme les volets'] ?? '') === 'ferme les volets de l\'étage', json_encode(ollamaAgentMessaging::learned(), JSON_UNESCAPED_UNICODE));
$n = count($out->executed);
try { ollamaAgentMessaging::handleIncoming('ferme les volets', '33600000000'); } catch (Throwable $e) {}
check('la fois suivante : plus de question', strpos(json_encode(array_slice($out->executed, $n), JSON_UNESCAPED_UNICODE), 'Lesquels') === false);
echo "Un agent pose une question : la réponse lui revient et il la retient\n";
$mj->setNotes([]);
ollamaAgentMessaging::sendReply('Je ne sais pas quels volets sont à l\'étage. Lesquels sont à l\'étage ?', '33600000000', 'Majordome');
try { ollamaAgentMessaging::handleIncoming('Papa, Armand et Ami', '33600000000'); } catch (Throwable $e) {}
$notes = $mj->getNotes();
check('réponse retenue dans les notes du Majordome', count($notes) === 1 && strpos($notes[0], 'Lesquels sont à l\'étage') !== false && strpos($notes[0], 'Papa, Armand et Ami') !== false, json_encode($notes, JSON_UNESCAPED_UNICODE));
ollamaAgentMessaging::sendReply('Tu veux que je le fasse ?', '33600000000', 'Majordome');
try { ollamaAgentMessaging::handleIncoming('Ok', '33600000000'); } catch (Throwable $e) {}
check('« Ok » en réponse : il continue, mais rien n\'est noté', count($mj->getNotes()) === 1, json_encode($mj->getNotes(), JSON_UNESCAPED_UNICODE));
ollamaAgentMessaging::sendReply('C\'est fait.', '33600000000', 'Majordome');
try { ollamaAgentMessaging::handleIncoming('merci', '33600000000'); } catch (Throwable $e) {}
check('réponse sans question : rien d\'attendu, rien retenu', count($mj->getNotes()) === 1);
ollamaAgentMessaging::sendReply('Quelle pièce ?', '33600000000', 'Majordome');
try { ollamaAgentMessaging::handleIncoming('quelle heure est-il ?', '33600000000'); } catch (Throwable $e) {}
check('si tu réponds par une autre question : pas pris pour la réponse', count($mj->getNotes()) === 1);
config::save('ollama_url', 'http://127.0.0.1:9', 'ollamaAgent');
check('IA indisponible : pas de fiche, message pris tel quel', ollamaAgentMessaging::understand('ferme les volets', $agents) === null);
echo "$ok réussi(s), $ko échec(s)\n";
exit($ko ? 1 : 0);
