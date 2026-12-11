#!/usr/bin/env python3
"""Connexion à l'abonnement Claude (Pro/Max) depuis la configuration du plugin ollamaAgent.

Lance `claude setup-token` (Claude Code installé par les dépendances) dans un pseudo-terminal :
  1. récupère le lien de connexion et l'écrit dans <dossier>/url.txt
  2. attend que l'utilisateur colle le code (fichier <dossier>/code.txt écrit par Jeedom)
  3. transmet le code, récupère le jeton sk-ant-oat01-… et l'écrit dans <dossier>/token.txt
Les erreurs vont dans <dossier>/error.txt. Tout s'arrête au bout de 15 min.

Usage : python3 claude_login.py <dossier_de_travail> <dossier_home_claude> <programme_claude>
"""

import fcntl
import os
import pty
import re
import select
import signal
import struct
import sys
import termios
import time

URL_RE = re.compile(r'\x1b\]8;[^;]*;(https://[^\x07\x1b]+)')
URL_PLAIN_RE = re.compile(r'(https://[A-Za-z0-9.\-]+/[^\s\x07\x1b]*oauth/authorize\?[^\s\x07\x1b]+)')
TOKEN_RE = re.compile(r'(sk-ant-oat01-[A-Za-z0-9_\-]{20,})')
ANSI_RE = re.compile(r'\x1b\[[0-9;?]*[A-Za-z]|\x1b\][^\x07]*\x07|\x1b\]8;;')
TIMEOUT_S = 900


def write(path, text):
    tmp = path + '.tmp'
    with open(tmp, 'w') as fh:
        fh.write(text)
    os.replace(tmp, path)


TOKEN_CHARS = re.compile(r'[A-Za-z0-9_\-]+')


def find_tokens(clean):
    """Jetons complets du texte affiché. Si le jeton est coupé en fin de ligne, on recolle
    la ligne suivante quand elle n'est faite que de caractères de jeton."""
    out = []
    lines = clean.replace('\r', '').split('\n')
    for i, line in enumerate(lines):
        pos = line.find('sk-ant-oat01-')
        if pos < 0:
            continue
        m = TOKEN_CHARS.match(line, pos)
        tok = m.group(0)
        complete = m.end() < len(line.rstrip()) or i + 1 < len(lines)
        if m.end() >= len(line.rstrip()):
            j = i + 1
            while j < len(lines):
                nxt = lines[j].strip()
                if nxt and TOKEN_CHARS.fullmatch(nxt):
                    tok += nxt
                    j += 1
                    continue
                break
            complete = j < len(lines)
        if complete and len(tok) >= 40:
            out.append(tok)
    return out


def main():
    work, home, cli = sys.argv[1], sys.argv[2], sys.argv[3]
    os.makedirs(work, exist_ok=True)
    os.makedirs(home, exist_ok=True)
    for f in ('url.txt', 'code.txt', 'token.txt', 'error.txt'):
        try:
            os.remove(os.path.join(work, f))
        except FileNotFoundError:
            pass
    if not os.path.isfile(cli):
        write(os.path.join(work, 'error.txt'), 'Claude Code introuvable : relance les dépendances du plugin')
        return
    write(os.path.join(work, 'pid'), str(os.getpid()))

    pid, fd = pty.fork()
    if pid == 0:
        # terminal très large : sinon le jeton est coupé sur deux lignes (80 colonnes par défaut)
        try:
            fcntl.ioctl(0, termios.TIOCSWINSZ, struct.pack('HHHH', 50, 1000, 0, 0))
        except OSError:
            pass
        env = dict(os.environ, HOME=home, TERM='xterm-256color', BROWSER='true', COLUMNS='4000', LINES='50',
                   DISABLE_AUTOUPDATER='1', PATH=home + '/.local/bin:/usr/local/bin:/usr/bin:/bin')
        env.pop('ANTHROPIC_API_KEY', None)
        env.pop('CLAUDE_CODE_OAUTH_TOKEN', None)
        os.execve(cli, [cli, 'setup-token'], env)

    raw = ''
    url = None
    code_sent = False
    token_seen = ''
    token_at = 0.0
    t0 = time.time()
    try:
        while time.time() - t0 < TIMEOUT_S:
            r, _, _ = select.select([fd], [], [], 0.5)
            if r:
                try:
                    data = os.read(fd, 65536)
                except OSError:
                    data = b''
                if not data:
                    if token_seen:
                        write(os.path.join(work, 'token.txt'), token_seen)
                        return
                    break
                raw += data.decode('utf-8', 'replace')
                if url is None:
                    m = URL_RE.search(raw) or URL_PLAIN_RE.search(ANSI_RE.sub('', raw))
                    if m:
                        url = m.group(1)
                        write(os.path.join(work, 'url.txt'), url)
                if code_sent:
                    # le jeton peut arriver en plusieurs morceaux : on ne le garde que lorsqu'il est
                    # suivi d'autre chose (fin de ligne, texte), et on prend le plus long vu
                    clean = ANSI_RE.sub('', raw)
                    for tok in find_tokens(clean):
                        if len(tok) > len(token_seen):
                            token_seen = tok
                    if token_seen and token_at == 0.0:
                        token_at = time.time()
                    low = ANSI_RE.sub('', raw[-3000:]).lower()
                    if not token_seen and ('invalid' in low or 'error' in low or 'failed' in low):
                        write(os.path.join(work, 'error.txt'), 'code refusé ou expiré : recommence la connexion')
                        return
            # on laisse encore 1,5 s à l'affichage pour être sûr d'avoir le jeton entier
            if token_seen and time.time() - token_at > 1.5:
                write(os.path.join(work, 'token.txt'), token_seen)
                return
            code_file = os.path.join(work, 'code.txt')
            if url and not code_sent and os.path.exists(code_file):
                with open(code_file) as fh:
                    code = ''.join(fh.read().split())
                os.remove(code_file)
                if code:
                    os.write(fd, code.encode())
                    time.sleep(0.3)
                    os.write(fd, b'\r')
                    code_sent = True
                    raw = ''
        write(os.path.join(work, 'error.txt'),
              'délai dépassé' if time.time() - t0 >= TIMEOUT_S else 'Claude Code s\'est arrêté')
    finally:
        try:
            os.kill(pid, signal.SIGKILL)
        except OSError:
            pass
        try:
            os.remove(os.path.join(work, 'pid'))
        except FileNotFoundError:
            pass


if __name__ == '__main__':
    main()
