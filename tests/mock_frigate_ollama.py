"""Faux Frigate + faux Ollama pour le test de bout en bout de l'intrusion (tests/run.sh).
Le verdict renvoyé par le « modèle » se règle dans le fichier donné en argument (INTRUSION, RAS ou DOUTE)."""
import http.server, json, io, sys, os
from PIL import Image

VERDICT_FILE = sys.argv[2]
LOG = sys.argv[3]

def jpeg():
    b = io.BytesIO()
    Image.new('RGB', (320, 240), (90, 120, 160)).save(b, 'JPEG', quality=80)
    return b.getvalue() + b'\0' * 2000

class H(http.server.BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'
    def send(self, code, body, ctype='application/json'):
        self.send_response(code); self.send_header('Content-Type', ctype); self.send_header('Content-Length', str(len(body))); self.end_headers(); self.wfile.write(body)
    def do_GET(self):
        open(LOG, 'a').write('GET ' + self.path + '\n')
        if self.path.startswith('/api/events?'):
            label = open(VERDICT_FILE).read().split(';')[1].strip() if ';' in open(VERDICT_FILE).read() else 'person'
            return self.send(200, json.dumps([{'id': '1765.abc', 'label': label, 'data': {'top_score': 0.87}}]).encode())
        if self.path.endswith('/clip.mp4'):
            return self.send(200, b'\0\0\0\x18ftypmp42' + b'\0' * 20000, 'video/mp4')
        if '.jpg' in self.path:
            return self.send(200, jpeg(), 'image/jpeg')
        if self.path == '/api/ps':
            return self.send(200, b'{"models":[]}')
        self.send(404, b'{}')
    def do_POST(self):
        body = json.loads(self.rfile.read(int(self.headers['Content-Length'])) or b'{}')
        open(LOG, 'a').write('POST ' + self.path + ' images=' + str(sum(len(m.get('images', [])) for m in body.get('messages', []))) + '\n')
        if self.path == '/api/chat':
            last = (body.get('messages') or [{}])[-1].get('content', '')
            sysmsg = (body.get('messages') or [{}])[0].get('content', '')
            if sysmsg.startswith('Tu reçois un message envoyé à la domotique'):
                low = last.lower()
                if 'précision' in low:
                    f = {'type': 'action', 'reformule': "ferme les volets de l'étage", 'clair': True, 'question': ''}
                elif 'volets' in low and not any(w in low for w in ('étage', 'etage', 'rdc', 'tous')):
                    f = {'type': 'action', 'reformule': 'ferme les volets', 'clair': False, 'question': 'Lesquels : étage, rez-de-chaussée ou tous ?'}
                elif 'consigne' in low:
                    f = {'type': 'action', 'reformule': 'allume le chauffage à 22h30', 'clair': True, 'question': ''}
                elif 'chaude' in low:
                    f = {'type': 'question', 'reformule': 'à quelle heure la maison sera chaude ?', 'clair': True, 'question': ''}
                else:
                    f = {'type': 'discussion', 'reformule': last, 'clair': True, 'question': ''}
                return self.send(200, json.dumps({'message': {'role': 'assistant', 'content': json.dumps(f, ensure_ascii=False)}, 'done': True}).encode())
            if last.startswith('Consigne :'):
                rule = {'nom': 'Été : batterie pour la nuit', 'si': 'ete ET soc_nuit < 30', 'alors': '#[Test][Chauffe-eau][Consigne]# = 50', 'sinon': '', 'duree': 0, 'explication': 'Baisse le chauffe-eau si la batterie risque de manquer la nuit.'}
                return self.send(200, json.dumps({'message': {'role': 'assistant', 'content': json.dumps(rule)}, 'done': True}).encode())
            try:
                v = open(VERDICT_FILE).read().split(';')[0].strip()
            except OSError:
                v = 'OK'
            text = {'INTRUSION': 'INTRUSION : un homme en capuche force la porte du garage.', 'RAS': 'RAS : un chat passe.', 'DOUTE': 'DOUTE : silhouette floue près du portail.', 'OUI': 'OUI — couché sur le canapé.', 'NON': 'NON', 'UTILE': 'SUR — le chien est couché sur le canapé.', 'PEUT': 'PEUT-ETRE — forme floue près de la porte.', 'NONZ': 'NON — un siège rose posé sur une étagère.', 'OUIZ': 'OUI — un visage d\'homme derrière l\'échelle.', 'RIEN': 'RIEN — pièce vide.'}.get(v, v)
            lines = [json.dumps({'message': {'role': 'assistant', 'content': text}, 'done': False}), json.dumps({'message': {'role': 'assistant', 'content': ''}, 'done': True})]
            return self.send(200, ('\n'.join(lines) + '\n').encode(), 'application/x-ndjson')
        self.send(200, b'{}')
    def log_message(self, *a): pass

http.server.ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), H).serve_forever()
