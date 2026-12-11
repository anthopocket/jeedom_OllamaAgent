#!/bin/bash
# Installation de Claude Code (utilisé par les agents réglés sur Claude).
# Installé dans le dossier du plugin, pour l'utilisateur www-data : rien n'est mis dans le système.
PROGRESS_FILE=${1:-/tmp/jeedom/ollamaAgent/dependance}
mkdir -p "$(dirname "$PROGRESS_FILE")"
touch "$PROGRESS_FILE"
echo 0 > "$PROGRESS_FILE"

BASE="$(cd "$(dirname "$0")/.." && pwd)/data/claude"
HOME_DIR="$BASE/home"
echo "*** Installation de Claude Code dans $HOME_DIR ***"
mkdir -p "$HOME_DIR" "$BASE/work"
echo 10 > "$PROGRESS_FILE"

# curl pour l'installateur, python3 pour le bouton « Connecter mon abonnement Claude »
if ! command -v curl >/dev/null 2>&1 || ! command -v python3 >/dev/null 2>&1; then
    apt-get update && apt-get install -y curl python3
fi
echo 20 > "$PROGRESS_FILE"

# installateur officiel (programme autonome, sans Node.js)
# Il refuse d'être lancé en root : on l'exécute en www-data (l'utilisateur de Jeedom),
# avec le dossier du plugin comme « home ».
chown -R www-data:www-data "$BASE"
curl -fsSL https://claude.ai/install.sh -o "$BASE/install.sh"
RC=$?
if [ $RC -eq 0 ]; then
    chown www-data:www-data "$BASE/install.sh"
    cd "$BASE"
    sudo -u www-data env -i HOME="$HOME_DIR" PATH="/usr/local/bin:/usr/bin:/bin" LANG=C.UTF-8 \
        DISABLE_AUTOUPDATER=1 CLAUDE_INSTALL_ALLOW_SUDO=1 bash "$BASE/install.sh"
    RC=$?
fi
rm -f "$BASE/install.sh"
echo 80 > "$PROGRESS_FILE"

chown -R www-data:www-data "$BASE"
chmod -R u+rwX "$BASE"

if [ $RC -ne 0 ] || [ ! -x "$HOME_DIR/.local/bin/claude" ]; then
    echo "*** ERREUR : Claude Code n'a pas pu être installé ***"
    echo 100 > "$PROGRESS_FILE"
    rm -f "$PROGRESS_FILE"
    exit 1
fi
sudo -u www-data env -i HOME="$HOME_DIR" PATH="/usr/local/bin:/usr/bin:/bin" DISABLE_AUTOUPDATER=1 "$HOME_DIR/.local/bin/claude" --version
echo 100 > "$PROGRESS_FILE"
echo "*** Claude Code installé ***"
rm -f "$PROGRESS_FILE"
